<p>Dear {{ $bill->recipient_name }},</p>
<p>Please find attached your {{ strtolower($bill->title) }} for {{ $bill->apartment_name }}, covering {{ $bill->starts_on->format('d M Y') }} to {{ $bill->ends_on->format('d M Y') }}.</p>
<p>Reference: {{ $bill->reference }}<br>Total: {{ $bill->currency }} {{ number_format($bill->total_minor/100,2) }}</p>
<p>Kind regards,<br>Avenue Montaigne</p>
