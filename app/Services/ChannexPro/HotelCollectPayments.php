<?php
namespace App\Services\ChannexPro;

use App\Models\OtaPaymentRequest;
use App\Models\Property;
use App\Models\UserReservation;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HotelCollectPayments
{
    public function enabled(Property $property): bool
    {
        return (bool) data_get($property->distribution_profile, 'hotel_collect_enabled', true);
    }

    public function needsConfirmation(UserReservation $stay): bool
    {
        return $stay->coming_from === 'ota' && $stay->status === 'confirmed' && ! $stay->is_cancelled
            && ! $stay->checked && filled($stay->invoice) && filled($stay->channex_last_revision_id)
            && data_get($stay->pricing_snapshot, 'channexpro.payment_collect') === null
            && ! data_get($stay->pricing_snapshot, 'hotel_collect.reference')
            && ! data_get($stay->pricing_snapshot, 'expedia_collect.reference')
            && $stay->property && $this->enabled($stay->property)
            && config('services.paystack.secret_key') && Schema::hasTable('ota_payment_requests')
            && ! $stay->otaPayment;
    }

    public function confirm(UserReservation $stay, string $reference, string $revision, int $staffId): string
    {
        return DB::transaction(function () use ($stay, $reference, $revision, $staffId) {
            $locked = UserReservation::lockForUpdate()->findOrFail($stay->id);
            abort_unless($this->needsConfirmation($locked) && $locked->invoice === $reference
                && $locked->channex_last_revision_id === $revision, 409, 'Recheck the current booking and payment status.');
            $snapshot = $locked->pricing_snapshot;
            $snapshot['channexpro']['payment_collect'] = 'property';
            $snapshot['hotel_collect_confirmation'] = ['staff_id' => $staffId, 'revision' => $revision, 'at' => now()->toIso8601String()];
            UserReservation::withoutEvents(function () use ($locked, $snapshot) {
                $locked->update(['pricing_snapshot' => $snapshot]);
            });
            $this->sync($locked->property, $locked, [
                'payment_collect' => 'property', 'ota_name' => $locked->ota_name, 'status' => 'confirmed',
                'amount' => $locked->total, 'currency' => $locked->currency_code,
                'guest' => ['email' => optional($locked->guest_user)->email],
            ]);
            $payment = $locked->otaPayment()->first();
            abort_unless($payment && $this->matches($payment, $locked), 422, 'Check the guest email, amount and currency.');
            return $this->link($payment);
        });
    }

    public function sync(Property $property, UserReservation $stay, array $booking): void
    {
        if ($stay->wasRecentlyCreated && ($booking['payment_collect'] ?? null) !== 'property') return;
        if (! Schema::hasTable('ota_payment_requests')) return;
        $existing = OtaPaymentRequest::where('user_reservation_id', $stay->id)->lockForUpdate()->first();
        if ($existing && $existing->isExpediaCollect()) {
            if ($existing->status === 'pending' && ! app(ExpediaCollectPayments::class)->matches($stay, $existing)) {
                $existing->update(['status' => 'void']);
            }
            return;
        }
        $enabled = $this->enabled($property);
        $email = $booking['guest']['email'] ?? null;
        $eligible = $enabled && ($booking['payment_collect'] ?? null) === 'property'
            && ! $stay->checked
            && $booking['status'] !== 'cancelled' && filter_var($email, FILTER_VALIDATE_EMAIL)
            && ! Str::endsWith(strtolower((string) $email), '.invalid')
            && in_array($booking['currency'], config('services.paystack.hotel_collect_currencies'), true)
            && (float) $booking['amount'] > 0 && (float) $booking['amount'] <= 9999999999.99
            && abs(round((float) $booking['amount'], 2) - (float) $booking['amount']) < 0.000001;
        $minor = (int) round((float) $booking['amount'] * 100);
        if ($existing) {
            // Freeze a request once exposed to a guest. Revisions require manual
            // reconciliation instead of silently changing the amount to charge.
            if (in_array($existing->status, ['pending', 'expired'], true) && (! $eligible || $existing->amount_minor !== $minor
                || $existing->currency !== $booking['currency'] || $existing->email !== $email)) {
                $existing->update(['status' => 'void']);
            }
            return;
        }
        if (! $eligible) return;
        OtaPaymentRequest::create(['user_reservation_id' => $stay->id, 'reference' => (string) Str::uuid(),
            'amount_minor' => $minor, 'currency' => $booking['currency'], 'email' => $email,
            'status' => 'pending', 'expires_at' => now()->addHours(24)]);
    }

    public function link(OtaPaymentRequest $payment): string
    {
        return URL::temporarySignedRoute('ota-payments.show', $payment->expires_at, ['reference' => $payment->reference]);
    }

    public function matches(OtaPaymentRequest $payment, UserReservation $stay): bool
    {
        if ($payment->isExpediaCollect()) return false;
        return $stay->coming_from === 'ota' && $stay->status === 'confirmed' && ! $stay->is_cancelled
            && ! $stay->checked
            && data_get($stay->pricing_snapshot, 'channexpro.payment_collect') === 'property'
            && $stay->property && $this->enabled($stay->property)
            && $payment->currency === $stay->currency_code
            && in_array($payment->currency, config('services.paystack.hotel_collect_currencies'), true)
            && $payment->amount_minor === (int) round((float) $stay->total * 100)
            && $payment->email === optional($stay->guest_user)->email;
    }

    public function forAdmin(UserReservation $stay): ?OtaPaymentRequest
    {
        if (data_get($stay->pricing_snapshot, 'channexpro.payment_collect') !== 'property') {
            return null;
        }
        if (! $stay->relationLoaded('otaPayment') && ! Schema::hasTable('ota_payment_requests')) return null;
        $payment = $stay->otaPayment;
        if ($payment && $payment->isExpediaCollect()) return null;
        if ($payment && in_array($payment->status, ['pending', 'expired'], true) && (! $this->matches($payment, $stay)
            || ! config('services.paystack.secret_key'))) {
            return null;
        }
        return $payment;
    }

    public function renew(UserReservation $stay): string
    {
        return DB::transaction(function () use ($stay) {
            $locked = UserReservation::lockForUpdate()->findOrFail($stay->id);
            $payment = $locked->otaPayment()->lockForUpdate()->firstOrFail();
            abort_unless(in_array($payment->status, ['expired', 'pending'], true)
                && ! $payment->expires_at->isFuture() && ! $payment->authorization_url
                && $this->matches($payment, $locked) && config('services.paystack.secret_key'), 409);
            // Only renew an unused link. An initialized Paystack transaction may still settle.
            $payment->update(['expires_at' => now()->addHours(24), 'status' => 'pending']);
            return $this->link($payment);
        });
    }
}
