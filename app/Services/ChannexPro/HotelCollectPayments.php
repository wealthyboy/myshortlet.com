<?php
namespace App\Services\ChannexPro;

use App\Models\OtaPaymentRequest;
use App\Models\Property;
use App\Models\UserReservation;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;

class HotelCollectPayments
{
    public function sync(Property $property, UserReservation $stay, array $booking): void
    {
        $existing = OtaPaymentRequest::where('user_reservation_id', $stay->id)->lockForUpdate()->first();
        $enabled = (bool) data_get($property->distribution_profile, 'hotel_collect_enabled', false);
        $email = $booking['guest']['email'] ?? null;
        $eligible = $enabled && ($booking['payment_collect'] ?? null) === 'property'
            && $booking['status'] !== 'cancelled' && filter_var($email, FILTER_VALIDATE_EMAIL)
            && ! Str::endsWith(strtolower((string) $email), '.invalid')
            && in_array($booking['currency'], ['NGN', 'USD', 'GHS', 'ZAR', 'KES'], true)
            && (float) $booking['amount'] > 0;
        $minor = (int) round((float) $booking['amount'] * 100);
        if ($existing) {
            // Freeze a request once exposed to a guest. Revisions require manual
            // reconciliation instead of silently changing the amount to charge.
            if ($existing->status === 'pending' && (! $eligible || $existing->amount_minor !== $minor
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
}
