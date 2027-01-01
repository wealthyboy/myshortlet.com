<!DOCTYPE html><html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#352d28;line-height:1.5}h1{font-size:23px}table{width:100%;border-collapse:collapse;margin-top:25px}th{background:#352d28;color:white;text-align:left;padding:10px}td{padding:10px;border-bottom:1px solid #ddd;word-wrap:break-word}.amount{text-align:right;white-space:nowrap}.description{width:72%}.total{font-size:16px;text-align:right;margin-top:25px}.logo{width:400px;margin-bottom:25px}
</style></head><body>
@php($logo=public_path('images/logo/avm-bills-logo.png'))
@if(is_readable($logo))<img class="logo" src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" alt="Avenue Montaigne">@endif
<h1>{{ $bill->title }}</h1><p><strong>Period:</strong> {{ $bill->starts_on->format('d M Y') }} – {{ $bill->ends_on->format('d M Y') }}<br><strong>Reference:</strong> {{ $bill->reference }}<br><strong>Issued:</strong> {{ $bill->created_at->format('d M Y') }}</p>
<p><strong>Bill to:</strong> {{ $bill->recipient_name }}<br><strong>Apartment:</strong> {{ $bill->apartment_name }}</p>
<table><thead><tr><th>Description</th><th class="amount">Amount ({{ $bill->currency }})</th></tr></thead><tbody>@foreach($bill->items as $item)<tr><td class="description">{{ $item['description'] }}</td><td class="amount">{{ number_format($item['amount_minor']/100,2) }}</td></tr>@endforeach</tbody></table>
<p class="total"><strong>Total: {{ $bill->currency }} {{ number_format($bill->total_minor/100,2) }}</strong></p>
</body></html>
