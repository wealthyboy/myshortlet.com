<!DOCTYPE html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:9px}h1{color:#24527a}table{width:100%;border-collapse:collapse}td,th{border:1px solid #ccd6df;padding:4px}th{background:#4478ae;color:white}tr:nth-child(even){background:#edf3f9}.subtotal{font-weight:bold;background:#d9e7f5}</style></head><body>
<h1>AVM Power Report — {{$month}}</h1><p>Electricity vending transactions, grouped by meter. Diesel purchases: ₦{{number_format($diesel,2)}}.</p>
@php $grouped=$rows->groupBy(function($r){return $r->external_label ?: ($r->meter_number ?: 'Unmapped');});$grand=0;@endphp
@foreach($grouped as $name=>$items)
<h3>{{$name}} — {{$items->count()}} Item(s)</h3><table><thead><tr><th>Account</th><th>Meter No</th><th>Amount</th><th>Cost</th><th>Date</th><th>Tariff</th><th>kWh</th><th>Payment Ref</th><th>Token</th><th>Token Ref</th></tr></thead><tbody>
@foreach($items as $r)<tr><td>{{$r->account}}</td><td>{{$r->meter_number}}</td><td>{{number_format($r->amount,2)}}</td><td>{{number_format($r->cost,2)}}</td><td>{{$r->token_date}}</td><td>{{$r->tariff}}</td><td>{{$r->kwh}}</td><td>{{$r->payment_ref}}</td><td>{{$r->token}}</td><td>{{$r->token_reference}}</td></tr>@endforeach
<tr class="subtotal"><td colspan="2">Subtotal</td><td>{{number_format($items->sum('amount'),2)}}</td><td>{{number_format($items->sum('cost'),2)}}</td><td colspan="6"></td></tr></tbody></table>
@php $grand+=$items->sum('amount');@endphp
@endforeach
<h2>All meters total: ₦{{number_format($grand,2)}}</h2><p>Vending minus diesel purchase cost: ₦{{number_format($grand-$diesel,2)}} (not accounting profit).</p></body></html>
