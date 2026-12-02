<?php
namespace App\Http\Controllers;

use App\Models\OtaPaymentRequest;
use App\Models\UserReservation;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

class OtaPaymentController extends Controller
{
    private function payable(string $reference): OtaPaymentRequest
    {
        $payment = OtaPaymentRequest::where('reference', $reference)->firstOrFail();
        abort_unless($payment->status === 'pending' && $payment->expires_at->isFuture(), 410, 'This payment request is no longer available.');
        $stay = UserReservation::findOrFail($payment->user_reservation_id);
        $property = Property::findOrFail($stay->property_id);
        abort_unless(! $stay->is_cancelled && data_get($property->distribution_profile, 'hotel_collect_enabled', false), 410);
        return $payment;
    }

    public function show(string $reference)
    {
        $payment = OtaPaymentRequest::where('reference', $reference)->firstOrFail();
        if ($payment->status !== 'paid') $payment = $this->payable($reference);
        $action = URL::temporarySignedRoute('ota-payments.initialize', $payment->expires_at, ['reference' => $reference]);
        return response()->view('payments.ota', compact('payment', 'action'))->header('Cache-Control', 'no-store');
    }

    public function initialize(string $reference)
    {
        return DB::transaction(function () use ($reference) {
            OtaPaymentRequest::where('reference', $reference)->lockForUpdate()->firstOrFail();
            $payment = $this->payable($reference);
            $secret = (string) config('services.paystack.secret_key');
            abort_if($secret === '', 503, 'Payment processing is not configured.');
            if (! $payment->authorization_url) {
                $response = Http::withToken($secret)->timeout(15)->post('https://api.paystack.co/transaction/initialize', [
                    'reference' => $payment->reference, 'email' => $payment->email,
                    'amount' => $payment->amount_minor, 'currency' => $payment->currency,
                    'metadata' => ['ota_hotel_collect' => true],
                ]);
                abort_unless($response->successful() && $response->json('status') === true, 502, 'Payment initialization failed.');
                $url = $response->json('data.authorization_url');
                abort_unless(is_string($url) && parse_url($url, PHP_URL_SCHEME) === 'https'
                    && parse_url($url, PHP_URL_HOST) === 'checkout.paystack.com', 502);
                $payment->update(['authorization_url' => $url]);
            }
            return redirect()->away($payment->authorization_url);
        });
    }

    private function validSignature(Request $request): bool
    {
        $header = (string) $request->header('Paystack-Signature');
        if ($header !== '') {
            $secret = (string) config('services.paystack.webhook_signing_secret');
            if ($secret === '') return false;
            $timestamp = null;
            $signatures = [];
            foreach (explode(',', $header) as $part) {
                $pair = explode('=', trim($part), 2);
                if (count($pair) !== 2) continue;
                if ($pair[0] === 't') $timestamp = $pair[1];
                if ($pair[0] === 'v1') $signatures[] = explode(':', $pair[1], 2)[1] ?? '';
            }
            if (! ctype_digit((string) $timestamp) || abs(now()->timestamp - (int) $timestamp) > 300) return false;
            $expected = hash_hmac('sha512', $timestamp.'.'.$request->getContent(), $secret);
            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) return true;
            }
            return false;
        }
        $secret = (string) config('services.paystack.secret_key');
        return $secret !== '' && hash_equals(hash_hmac('sha512', $request->getContent(), $secret),
            (string) $request->header('x-paystack-signature'));
    }

    public function webhook(Request $request)
    {
        abort_unless($this->validSignature($request), 401);
        if ($request->input('event') !== 'charge.success' || $request->input('data.status') !== 'success') {
            return response()->json(['status' => 'ignored']);
        }
        return DB::transaction(function () use ($request) {
            $found = OtaPaymentRequest::where('reference', $request->input('data.reference'))->firstOrFail();
            // Match the importer's stay-then-payment lock order.
            $stay = UserReservation::lockForUpdate()->findOrFail($found->user_reservation_id);
            $payment = OtaPaymentRequest::whereKey($found->id)->lockForUpdate()->firstOrFail();
            abort_unless((string) $request->input('data.amount') === (string) $payment->amount_minor
                && $request->input('data.currency') === $payment->currency, 422, 'Payment amount or currency mismatch.');
            if (in_array($payment->status, ['paid', 'reconciliation_required'], true)) {
                return response()->json(['status' => $payment->status]);
            }
            $status = $payment->status === 'pending' && $payment->expires_at->isFuture() && ! $stay->is_cancelled
                ? 'paid' : 'reconciliation_required';
            $payment->update(['status' => $status, 'paid_at' => now()]);
            // Record payment separately; do not recreate the stay, check in the
            // guest, send inventory updates, or turn a late charge into a booking.
            if ($status === 'paid') {
                $snapshot = $stay->pricing_snapshot ?: [];
                $snapshot['hotel_collect'] = ['reference' => $payment->reference, 'paid_at' => now()->toIso8601String(),
                    'amount_minor' => $payment->amount_minor, 'currency' => $payment->currency];
                UserReservation::withoutEvents(function () use ($stay, $snapshot) {
                    $stay->pricing_snapshot = $snapshot;
                    $stay->save();
                });
            }
            return response()->json(['status' => $status]);
        });
    }
}
