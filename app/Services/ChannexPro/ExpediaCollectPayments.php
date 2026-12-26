<?php

namespace App\Services\ChannexPro;

use App\Models\OtaPaymentRequest;
use App\Models\UserReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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

    public function prepare(UserReservation $stay, array $data, int $staffId, string $staffEmail): OtaPaymentRequest
    {
        return DB::transaction(function () use ($stay, $data, $staffId, $staffEmail) {
            $locked = UserReservation::lockForUpdate()->findOrFail($stay->id);
            abort_unless($this->eligible($locked), 403);
            abort_unless(data_get($locked->pricing_snapshot, 'channexpro.payment_collect') === 'ota'
                || in_array($data['confirmed'] ?? null, [true, 1, '1', 'yes', 'on', 'true'], true), 422);
            abort_unless($data['revision'] === $locked->channex_last_revision_id
                && $data['currency'] === $locked->currency_code
                && $data['expedia_reference'] === $locked->invoice, 409, 'Check the current reservation in Partner Central.');
            $existing = $locked->otaPayment()->lockForUpdate()->first();
            $saved = $existing ? $existing->amount_minor : $this->verifiedPayout($locked);
            // The displayed ceiling must still match the server record.
            $displayed = (int) ($data['amount_minor'] ?? 0);
            abort_unless($saved && $displayed === $saved, 409, 'Reload the summary and check the Expedia payout.');
            $amount = filled($data['payout'] ?? null) ? (int) round((float) $data['payout'] * 100) : $displayed;
            abort_unless($amount <= $saved, 409, 'The charge cannot exceed the Expedia payout.');
            abort_unless($amount > 0 && $amount <= (int) round($locked->total * 100), 422, 'Invalid Expedia payout.');
            if ($existing) {
                abort_unless($this->matches($locked, $existing) && $existing->status === 'pending'
                    && $existing->expires_at->isFuture()
                    && (int) $existing->issued_by === $staffId, 409, 'Check the existing transaction before collecting again.');
                if ($amount < $existing->amount_minor) {
                    $this->lowerUnpaidCharge($locked, $existing, $amount);
                }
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

    private function lowerUnpaidCharge(UserReservation $stay, OtaPaymentRequest $payment, int $amount): void
    {
        $secret = config('services.paystack.secret_key');
        abort_unless(filled($secret), 409, 'AVM needs its Paystack secret key to check the earlier payment before changing the amount.');
        $result = Http::withToken($secret)->withoutRedirecting()->timeout(10)
            ->get('https://api.paystack.co/transaction/verify/'.rawurlencode($payment->reference));
        $notStarted = $result->status() === 404 && $result->json('status') === false
            && strcasecmp(rtrim((string) $result->json('message'), '.'), 'Transaction reference not found') === 0
            && ! $payment->authorization_url;
        if ($notStarted) {
            // Reuse the same reference so an older open popup cannot create a second charge.
            $payment->update(['amount_minor' => $amount]);
            return;
        }
        $status = $result->json('data.status');
        abort_unless($result->successful() && $result->json('status') === true
            && $result->json('data.reference') === $payment->reference
            && (string) $result->json('data.amount') === (string) $payment->amount_minor
            && $result->json('data.currency') === $payment->currency
            && in_array($status, ['failed', 'abandoned'], true), 409,
            'The earlier payment may still be active or paid. Check Paystack before retrying.');
        $snapshot = $stay->pricing_snapshot;
        $snapshot['expedia_attempts'][] = ['reference' => $payment->reference, 'amount_minor' => $payment->amount_minor,
            'currency' => $payment->currency, 'status' => $status, 'checked_at' => now()->toIso8601String()];
        UserReservation::withoutEvents(function () use ($stay, $snapshot) {
            $stay->update(['pricing_snapshot' => $snapshot]);
        });
        $payment->update(['reference' => (string) Str::uuid(), 'amount_minor' => $amount, 'authorization_url' => null]);
    }
}
