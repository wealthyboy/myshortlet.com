<?php

namespace App\Services\ChannexPro;

use App\Models\OtaPaymentRequest;
use App\Models\UserReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExpediaCollectPayments
{
    public function verifiedPayout(UserReservation $stay): ?int
    {
        $record = config('services.paystack.expedia_payouts', [])[$stay->invoice] ?? null;
        if (!is_array($record) || ($record['currency'] ?? null) !== $stay->currency_code
            || ($record['check_in'] ?? null) !== optional($stay->checkin)->format('Y-m-d')
            || ($record['check_out'] ?? null) !== optional($stay->checkout)->format('Y-m-d')
            || !is_int($record['amount_minor'] ?? null) || $record['amount_minor'] < 1
            || $record['amount_minor'] > (int) round($stay->total * 100)) {
            return null;
        }
        return $record['amount_minor'];
    }

    public function eligible(UserReservation $stay): bool
    {
        $method = data_get($stay->pricing_snapshot, 'channexpro.payment_collect');
        // Older imports did not retain payment_collect. Staff must confirm those in Partner Central.
        return $stay->coming_from === 'ota' && strcasecmp(trim((string) $stay->ota_name), 'Expedia') === 0
            && $stay->status === 'confirmed' && ! $stay->is_cancelled && ! $stay->trashed()
            && in_array($method, ['ota', null], true)
            && filled($stay->channex_last_revision_id)
            && preg_match('/^EXP-[0-9]+$/i', (string) $stay->invoice)
            && ! data_get($stay->pricing_snapshot, 'hotel_collect.reference');
    }

    public function matches(UserReservation $stay, OtaPaymentRequest $payment): bool
    {
        return $this->eligible($stay) && $payment->isExpediaCollect()
            && $payment->booking_revision === $stay->channex_last_revision_id
            && $payment->ota_reference === $stay->invoice
            && $payment->currency === $stay->currency_code
            && $payment->amount_minor > 0 && $payment->amount_minor <= (int) round($stay->total * 100);
    }

    public function enabled(UserReservation $stay): bool
    {
        return config('services.paystack.expedia_vcc_enabled') === true
            && filled(config('services.paystack.secret_key'))
            && in_array($stay->currency_code, config('services.paystack.expedia_vcc_currencies'), true);
    }

    public function prepare(UserReservation $stay, array $data, int $staffId, string $staffEmail): OtaPaymentRequest
    {
        return DB::transaction(function () use ($stay, $data, $staffId, $staffEmail) {
            $locked = UserReservation::lockForUpdate()->findOrFail($stay->id);
            abort_unless($this->eligible($locked) && $this->enabled($locked), 403);
            abort_unless(data_get($locked->pricing_snapshot, 'channexpro.payment_collect') === 'ota'
                || in_array($data['confirmed'] ?? null, [true, 1, '1', 'yes', 'on', 'true'], true), 422);
            abort_unless($data['revision'] === $locked->channex_last_revision_id
                && $data['currency'] === $locked->currency_code
                && $data['expedia_reference'] === $locked->invoice, 409, 'Check the current reservation in Partner Central.');
            $existing = $locked->otaPayment()->lockForUpdate()->first();
            $saved = $existing ? $existing->amount_minor : $this->verifiedPayout($locked);
            // A missing payout must be supplied from Partner Central, never inferred from the booking total.
            $manual = filled($data['payout'] ?? null);
            $amount = $manual ? (int) round((float) $data['payout'] * 100) : (int) ($data['amount_minor'] ?? 0);
            abort_unless($saved ? $amount === $saved : $manual, 409, 'Reload the summary and check the Expedia payout.');
            abort_unless($amount > 0 && $amount <= (int) round($locked->total * 100), 422, 'Invalid Expedia payout.');
            if ($existing) {
                abort_unless($this->matches($locked, $existing) && $existing->status === 'pending'
                    && $existing->expires_at->isFuture() && $existing->amount_minor === $amount
                    && (int) $existing->issued_by === $staffId, 409, 'Check the existing transaction before collecting again.');
                return $existing;
            }
            return $locked->otaPayment()->create([
                'collection_type' => 'expedia', 'issued_by' => $staffId,
                'booking_revision' => $locked->channex_last_revision_id, 'ota_reference' => $locked->invoice,
                'reference' => (string) Str::uuid(), 'amount_minor' => $amount,
                'currency' => $locked->currency_code, 'email' => $staffEmail,
                'status' => 'pending', 'expires_at' => now()->addHours(24),
            ]);
        });
    }
}
