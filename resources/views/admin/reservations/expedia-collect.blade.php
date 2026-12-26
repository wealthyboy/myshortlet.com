<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Expedia Collect · {{ $stay->invoice }}</title>
    <style>
        body { margin:0; padding:16px; background:#f8f5f4; color:#342c27; font:16px/1.5 Arial,sans-serif; }
        .card { background:white; border-radius:14px; box-shadow:0 14px 38px #342c2720; }
        .card-content { padding:clamp(18px,5vw,36px); }
        .table { width:100%; border-collapse:collapse; margin:16px 0; }
        th,td { padding:10px 0; border-bottom:1px solid #eee9e5; text-align:left; }
        th { font-weight:400; color:#665d57; }
        .text-right { text-align:right; }
        .text-center { text-align:center; }
        .text-muted { color:#665d57; font-size:14px; }
        .text-warning,.alert-danger { color:#884d00; }
        .text-success { color:#237b4b; }
        button { width:100%; border:0; border-radius:8px; padding:16px; background:#342c27; color:white; font-size:16px; font-weight:700; cursor:pointer; }
        button:disabled { opacity:.55; cursor:not-allowed; }
        a { color:#342c27; }
    </style>
</head>
<body>
<div class="card" style="max-width:600px;margin:24px auto">
    <div class="card-content">
        <p class="text-muted">AVENUE MONTAIGNE · EXPEDIA COLLECT</p>
        <h3 class="card-title">Booking summary</h3>
        <table class="table">
            <tr><th>Reservation</th><td class="text-right">{{ $stay->invoice }}</td></tr>
            <tr><th>Guest</th><td class="text-right">{{ optional($stay->guest_user)->fullname() ?: '—' }}</td></tr>
            @foreach($stay->reservations as $room)
                <tr><th>Apartment</th><td class="text-right">{{ optional($room->apartment)->name ?: '—' }}</td></tr>
            @endforeach
            <tr><th>Stay</th><td class="text-right">{{ \App\Support\AdminDate::range($stay->checkin, $stay->checkout) }}</td></tr>
            <tr><th>Booking total</th><td class="text-right">{{ $stay->currency_code }} {{ number_format($stay->total, 2) }}</td></tr>
        </table>
        @if($amountMinor)
        <div class="text-center" style="padding:18px;background:#f8f5f4;border-radius:10px;margin-bottom:18px">
            <div>{{ $payment ? 'Recorded charge' : 'Expedia payout' }}</div>
            <strong style="font-size:26px">{{ $stay->currency_code.' '.number_format($amountMinor / 100, 2) }}</strong>
        </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif
        @if(!$ready)
            <p class="text-warning">The Expedia payment ledger upgrade is required.</p>
        @elseif($payment && $payment->isExpediaCollect() && $payment->status === 'paid')
            <p class="text-success">Paystack verified {{ $payment->currency }} {{ number_format($payment->amount_minor / 100, 2) }}.</p>
        @elseif($payment && (!$payment->isExpediaCollect() || $payment->status !== 'pending'
            || !$payment->expires_at->isFuture() || (int) $payment->issued_by !== (int) auth()->id()))
            <p class="text-warning">A payment record already exists. Check with Finance before charging again.</p>
        @elseif(!$eligible)
            <p class="text-warning">This booking is not eligible for an Expedia card charge. Check its collection method and current reservation details.</p>
        @elseif(!$amountMinor)
            <p class="text-warning">No Expedia card amount is saved for this reservation.</p>
        @elseif(session('payment_status') === 'unconfirmed')
            <p class="text-warning">Payment submitted. Check the transaction in Paystack before collecting again.</p>
        @else
            <form id="expedia-checkout" method="post" action="{{ route('admin.reservations.expedia-checkout', $stay->id) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $stay->channex_last_revision_id }}">
                <input type="hidden" name="currency" value="{{ $stay->currency_code }}">
                <input type="hidden" name="expedia_reference" value="{{ $stay->invoice }}">
                <input type="hidden" name="amount_minor" value="{{ $amountMinor }}">
                <input type="hidden" name="confirmed" value="1">
                <label for="charge-amount">Amount to charge ({{ $stay->currency_code }})</label>
                <input id="charge-amount" name="payout" type="number" inputmode="decimal" required
                    min="0.01" step="0.01" max="{{ number_format($amountMinor / 100, 2, '.', '') }}"
                    value="{{ number_format($amountMinor / 100, 2, '.', '') }}"
                    style="display:block;width:100%;box-sizing:border-box;padding:12px;border:1px solid #c5bdb6;border-radius:8px;margin:6px 0 18px;font-size:20px">
                <button type="submit" class="btn btn-primary btn-block">Pay with Paystack</button>
                <p class="text-muted text-center">Expedia virtual card</p>
                <p id="payment-message" role="status" aria-live="polite"></p>
            </form>
            <script src="https://js.paystack.co/v2/inline.js"></script>
            <script>
                (function () {
                    const form = document.getElementById('expedia-checkout');
                    const button = form.querySelector('button');
                    const message = document.getElementById('payment-message');
                    const unlock = () => {
                        form.elements.payout.readOnly = false;
                        button.disabled = false;
                    };
                    form.addEventListener('submit', async function (event) {
                        if (!window.PaystackPop || !window.fetch) return;
                        event.preventDefault();
                        if (button.disabled) return;
                        button.disabled = true;
                        message.textContent = 'Opening Paystack…';
                        try {
                            const data = new FormData(form);
                            form.elements.payout.readOnly = true;
                            const response = await fetch(form.action, {
                                method: 'POST', body: data, headers: {Accept: 'application/json'}
                            });
                            if (!response.ok) {
                                const error = await response.json().catch(() => ({}));
                                unlock();
                                message.textContent = error.message || 'Could not start checkout. Check the payment status.';
                                return;
                            }
                            const checkout = await response.json();
                            form.elements.amount_minor.value = checkout.inline?.amount ?? Math.round(Number(data.get('payout')) * 100);
                            form.elements.payout.max = data.get('payout');
                            if (!checkout.access_code && !checkout.inline) {
                                window.location.assign(checkout.authorization_url);
                                return;
                            }
                            const popup = new PaystackPop();
                            const callbacks = {
                                onSuccess: () => window.location.assign(checkout.return_url),
                                onCancel: () => { unlock(); message.textContent = 'Checkout closed.'; },
                                onError: () => { unlock(); message.textContent = 'Check Paystack before retrying.'; }
                            };
                            if (checkout.inline) {
                                popup.newTransaction({...checkout.inline, ...callbacks});
                            } else {
                                popup.resumeTransaction(checkout.access_code, callbacks);
                            }
                            message.textContent = '';
                        } catch (error) {
                            unlock();
                            message.textContent = 'Could not start checkout. Refresh the reservation and check the payment status.';
                        }
                    });
                })();
            </script>
        @endif
        <a href="{{ route('admin.reservations.show', $stay->id) }}">Back to reservation</a>
    </div>
</div>
</body>
</html>
