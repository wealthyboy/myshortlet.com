<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $bill->title }} #{{ $bill->reference }}</title>
<style>
@page{margin:10px 10px 42px}
body{font-family:DejaVu Sans,sans-serif;font-size:13px;color:#333;background-color:rgb(248,245,244);line-height:1.5}
.invoice-box{background-color:rgb(248,245,244);padding:40px}
table{width:100%;border-collapse:collapse}
.header{margin-bottom:30px}.header td{vertical-align:top}.invoice-meta h4{margin:0;font-size:14px}.invoice-date{display:block;margin-top:3px}.period{font-size:11px;margin-top:4px}
.logo-block{background-color:#342c27;width:95px;height:67px;text-align:center}.logo-block img{height:60px;width:auto}
.client-company{margin-bottom:20px}.client-company td{vertical-align:top;overflow-wrap:break-word}
.items th,.items td{border:1px solid #ddd;padding:8px;vertical-align:middle;word-wrap:break-word}.items thead{background-color:#342c27;color:#fff;display:table-header-group}.items tr{page-break-inside:avoid}.items .amount{text-align:center;white-space:nowrap}.item-period{font-size:11px}.summary-wrap{margin-top:25px;page-break-inside:avoid}.summary-wrap>tbody>tr>td{vertical-align:top}.summary-table td{padding:4px 0}.summary-table tr:last-child td{border-top:1px solid #000;font-weight:bold;font-size:14px}.footer{position:fixed;bottom:-30px;left:0;right:0;text-align:center;font-size:11px;border-top:1px solid #ccc;padding:8px 0;background-color:rgb(248,245,244)}
</style>
</head>
<body>
@php($logo=public_path('images/logo/avm_new.png'))
@php($symbol=$bill->currency==='NGN' ? '₦' : '$')
<div class="invoice-box">
<table class="header"><tr>
<td><div class="logo-block">@if(is_readable($logo))<img src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" alt="Avenue Montaigne">@endif</div></td>
<td align="right" class="invoice-meta"><h4>{{ $bill->title }} #{{ $bill->reference }}</h4><span class="invoice-date">Date: {{ $bill->created_at->format('jS F Y') }}</span><div class="period">Period: {{ $bill->starts_on->format('d M Y') }} – {{ $bill->ends_on->format('d M Y') }}</div></td>
</tr></table>
<table class="client-company"><tr>
<td width="50%"><strong>Resident</strong><br>{{ $bill->recipient_name }}<br>{{ $bill->apartment_label }}@if($bill->deliveryEmail())<br>{{ $bill->deliveryEmail() }}@endif</td>
<td width="50%" align="right"><strong>Avenue Montaigne Limited</strong><br>37 Cooper Road, Ikoyi, Lagos<br>info@avenuemontaigne.ng<br>+234 701 897 1322</td>
</tr></table>
<table class="items"><thead><tr><th>Description</th><th width="25%">Amount</th></tr></thead><tbody>
@foreach($bill->items as $item)<tr><td>{{ $item['description'] }}@if($bill->charge_type==='service_charge')<br><span class="item-period">{{ \Carbon\Carbon::parse($item['starts_on'] ?? $bill->starts_on)->format('d M Y') }} – {{ \Carbon\Carbon::parse($item['ends_on'] ?? $bill->ends_on)->format('d M Y') }}</span>@endif</td><td class="amount">{{ $symbol }}{{ number_format($item['amount_minor']/100,2) }}</td></tr>@endforeach
</tbody></table>
<table class="summary-wrap"><tr>
<td width="55%"><strong>Payment Details</strong><br>{!! nl2br(e(\App\Models\Invoice::defaultPaymentInfo($bill->currency))) !!}</td>
<td width="45%"><table class="summary-table"><tr><td><strong>Subtotal:</strong></td><td align="right">{{ $symbol }}{{ number_format($bill->total_minor/100,2) }}</td></tr><tr><td><strong>Total:</strong></td><td align="right">{{ $symbol }}{{ number_format($bill->total_minor/100,2) }}</td></tr></table></td>
</tr></table>
</div>
<div class="footer"><strong>&copy; {{ $bill->created_at->format('Y') }} Avenue Montaigne Limited. All Rights Reserved.</strong></div>
</body></html>
