<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Pay for your stay</title></head>
<body><main style="max-width:36rem;margin:3rem auto;padding:1rem;font:1rem/1.6 system-ui">
@if(($status ?? $payment->status) === 'paid')
<h1>Payment received</h1><p>Your payment has been recorded. Thank you.</p>
@elseif(isset($status))
<h1>Payment needs confirmation</h1><p>Please contact the property before trying again. Do not pay twice.</p>
@else
<h1>Pay for your stay</h1>
<p>Expedia · Hotel Collect. The guest pays the property directly. Only the cardholder should enter card details on Paystack.</p>
<p>{{ $payment->currency }} {{ number_format($payment->amount_minor / 100, 2) }}</p>
<p>Payment request expires {{ $payment->expires_at->format('j M Y H:i T') }}. Your OTA reservation is managed separately.</p>
<form method="post" action="{{ $action }}">@csrf<button type="submit">Pay with Paystack</button></form>
@endif
</main></body></html>
