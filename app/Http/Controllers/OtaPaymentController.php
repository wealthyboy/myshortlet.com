<?php
namespace App\Http\Controllers;

use App\Models\OtaPaymentRequest;
use App\Models\UserReservation;
use App\Services\ChannexPro\HotelCollectPayments;
use App\Services\ChannexPro\ExpediaCollectPayments;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

class OtaPaymentController extends Controller
{
    private function payable(string $reference, ?int $staffId = null): OtaPaymentRequest
    {
        $payment = OtaPaymentRequest::where('reference', $reference)->firstOrFail();
        abort_unless($payment->status === 'pending' && $payment->expires_at->isFuture(), 410, 'This payment request is no longer available.');
        $stay = UserReservation::findOrFail($payment->user_reservation_id);
        if ($payment->isExpediaCollect()) {
            $expedia = app(ExpediaCollectPayments::class);
            abort_unless($staffId && $staffId === (int) $payment->issued_by
                && $expedia->matches($stay, $payment), 403);
        } else {
            abort_unless($staffId === null && app(HotelCollectPayments::class)->matches($payment, $stay), 410);
        }
        return $payment;
    }

    public function show(string $reference)
    {
        $payment = OtaPaymentRequest::where('reference', $reference)->firstOrFail();
        abort_if($payment->isExpediaCollect(), 403);
        if ($payment->status !== 'paid') $payment = $this->payable($reference);
        $action = URL::temporarySignedRoute('ota-payments.initialize', $payment->expires_at, ['reference' => $reference]);
        return response()->view('payments.ota', compact('payment', 'action'))->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function initialize(string $reference)
    {
        return $this->start($reference, null);
    }

    public function initializeExpedia(string $reference, int $staffId, bool $popup = false)
    {
        return $this->start($reference, $staffId, $popup);
    }

    private function start(string $reference, ?int $staffId, bool $popup = false)
    {
        return DB::transaction(function () use ($reference, $staffId, $popup) {
            $found = OtaPaymentRequest::where('reference', $reference)->firstOrFail();
            UserReservation::lockForUpdate()->findOrFail($found->user_reservation_id);
            OtaPaymentRequest::whereKey($found->id)->lockForUpdate()->firstOrFail();
            $payment = $this->payable($reference, $staffId);
            $secret = (string) config('services.paystack.secret_key');
            $accessCode = null;
            $callback = URL::temporarySignedRoute('ota-payments.return', $payment->expires_at, ['reference' => $reference]);
            if ($popup && $payment->isExpediaCollect() && $secret === '' && ! $payment->authorization_url) {
                // Match AVM's invoice checkout. The reference and amount are already frozen in the ledger.
                $key = config('services.paystack.public_key');
                abort_unless(filled($key), 503, 'The Paystack public key is missing.');
                return response()->json([
                    'inline' => [
                        'key' => $key, 'email' => $payment->email, 'amount' => $payment->amount_minor,
                        'currency' => $payment->currency, 'reference' => $payment->reference,
                        'channels' => ['card'],
                        'metadata' => ['expedia_collect' => true, 'reservation' => $payment->ota_reference],
                    ],
                    'return_url' => $callback.'&reference='.$reference,
                ])->header('Cache-Control', 'no-store');
            }
            abort_if($secret === '' && ! $payment->authorization_url, 503, 'Payment processing is not configured.');
            if (! $payment->authorization_url) {
                $response = Http::withToken($secret)->withoutRedirecting()->timeout(15)->post('https://api.paystack.co/transaction/initialize', [
                    'reference' => $payment->reference, 'email' => $payment->email,
                    'amount' => $payment->amount_minor, 'currency' => $payment->currency,
                    'metadata' => $payment->isExpediaCollect()
                        ? ['expedia_collect' => true, 'reservation' => $payment->ota_reference]
                        : ['ota_hotel_collect' => true],
                    'channels' => ['card'],
                    'callback_url' => $callback,
                ]);
                abort_unless($response->successful() && $response->json('status') === true
                    && $response->json('data.reference') === $reference, 502, 'Payment initialization failed.');
                $url = $response->json('data.authorization_url');
                abort_unless(is_string($url) && Str::startsWith($url, 'https://checkout.paystack.com/'), 502);
                $payment->update(['authorization_url' => $url]);
                $accessCode = $response->json('data.access_code');
            }
            if ($popup && $payment->isExpediaCollect()) {
                return response()->json([
                    'access_code' => $accessCode,
                    'authorization_url' => $payment->authorization_url,
                    'return_url' => $callback.'&reference='.$reference,
                ])->header('Cache-Control', 'no-store');
            }
            return redirect()->away($payment->authorization_url)->header('Referrer-Policy', 'no-referrer');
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
        $reference = $request->input('data.reference');
        abort_unless(is_string($reference) && Str::isUuid($reference), 422);
        $found = OtaPaymentRequest::where('reference', $reference)->firstOrFail();
        abort_unless($found->isExpediaCollect() === ($request->input('data.metadata.expedia_collect') === true), 422);
        abort_unless((string) $request->input('data.amount') === (string) $found->amount_minor
            && $request->input('data.currency') === $found->currency, 422);
        return response()->json(['status' => $this->verify($found)]);
    }

    public function returned(Request $request, string $reference)
    {
        // Paystack appends reference/trxref to the signed callback URL.
        abort_unless($request->query('reference') === $reference, 403);
        $signed = Request::create($request->url(), 'GET', $request->only(['expires', 'signature']));
        abort_unless(URL::hasValidSignature($signed), 403);
        $payment = OtaPaymentRequest::where('reference', $reference)->firstOrFail();
        if ($payment->isExpediaCollect()) {
            abort_unless($request->user() && $request->user()->users_permission
                && (int) $request->user()->id === (int) $payment->issued_by, 403);
        }
        if ($payment->isExpediaCollect() && ! filled(config('services.paystack.secret_key')) && $payment->status === 'pending') {
            // The browser callback is not proof of payment. Leave it pending for reconciliation.
            return redirect()->route('admin.reservations.expedia-collect', $payment->user_reservation_id)
                ->with('payment_status', 'unconfirmed');
        }
        $status = $this->verify($payment);
        if ($payment->isExpediaCollect()) {
            return redirect()->route('admin.reservations.expedia-collect', $payment->user_reservation_id)
                ->with('payment_status', $status);
        }
        return response()->view('payments.ota', compact('payment', 'status'))->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function verify(OtaPaymentRequest $found): string
    {
        if (in_array($found->status, ['paid', 'reconciliation_required'], true)) {
            return $found->status;
        }
        $secret = (string) config('services.paystack.secret_key');
        abort_if($secret === '', 503);
        $response = Http::withToken($secret)->withoutRedirecting()->timeout(15)
            ->get('https://api.paystack.co/transaction/verify/'.rawurlencode($found->reference));
        abort_unless($response->successful() && $response->json('status') === true, 502);
        if ($response->json('data.status') !== 'success') {
            return 'unconfirmed';
        }
        abort_unless($response->json('data.reference') === $found->reference
            && (string) $response->json('data.amount') === (string) $found->amount_minor
            && $response->json('data.currency') === $found->currency, 422);
        return DB::transaction(function () use ($found) {
            // Match the importer's stay-then-payment lock order.
            $stay = UserReservation::withTrashed()->lockForUpdate()->findOrFail($found->user_reservation_id);
            $payment = OtaPaymentRequest::whereKey($found->id)->lockForUpdate()->firstOrFail();
            abort_unless($payment->reference === $found->reference && $payment->amount_minor === $found->amount_minor
                && $payment->currency === $found->currency, 409);
            if (in_array($payment->status, ['paid', 'reconciliation_required'], true)) {
                return $payment->status;
            }
            $matches = $payment->isExpediaCollect()
                ? app(ExpediaCollectPayments::class)->matches($stay, $payment)
                : app(HotelCollectPayments::class)->matches($payment, $stay);
            $status = $payment->status === 'pending' && $payment->expires_at->isFuture() && ! $stay->trashed()
                && $matches
                ? 'paid' : 'reconciliation_required';
            $payment->update(['status' => $status, 'paid_at' => now()]);
            // Record payment separately; do not recreate the stay, check in the
            // guest, send inventory updates, or turn a late charge into a booking.
            if ($status === 'paid') {
                $snapshot = $stay->pricing_snapshot ?: [];
                $key = $payment->isExpediaCollect() ? 'expedia_collect' : 'hotel_collect';
                $snapshot[$key] = ['reference' => $payment->reference, 'paid_at' => now()->toIso8601String(),
                    'amount_minor' => $payment->amount_minor, 'currency' => $payment->currency];
                UserReservation::withoutEvents(function () use ($stay, $snapshot) {
                    $stay->pricing_snapshot = $snapshot;
                    $stay->save();
                });
            }
            return $status;
        });
    }
}
