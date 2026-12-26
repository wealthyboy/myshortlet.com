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
        $enabled = (bool) data_get($property->distribution_profile, 'hotel_collect_enabled', false);
        $email = $booking['guest']['email'] ?? null;
        $eligible = $enabled && ($booking['payment_collect'] ?? null) === 'property'
            && strcasecmp($booking['ota_name'], 'Expedia') === 0 && ! $stay->checked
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
        $profile = $stay->property->distribution_profile ?? [];
        return $stay->coming_from === 'ota' && $stay->status === 'confirmed' && ! $stay->is_cancelled
            && ! $stay->checked && strcasecmp((string) $stay->ota_name, 'Expedia') === 0
            && data_get($stay->pricing_snapshot, 'channexpro.payment_collect') === 'property'
            && data_get($profile, 'hotel_collect_enabled', false)
            && $payment->currency === $stay->currency_code
            && in_array($payment->currency, config('services.paystack.hotel_collect_currencies'), true)
            && $payment->amount_minor === (int) round((float) $stay->total * 100)
            && $payment->email === optional($stay->guest_user)->email;
    }

    public function forAdmin(UserReservation $stay): ?OtaPaymentRequest
    {
        if (data_get($stay->pricing_snapshot, 'channexpro.payment_collect') !== 'property'
            || strcasecmp((string) $stay->ota_name, 'Expedia') !== 0) {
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
