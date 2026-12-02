<!DOCTYPE html><html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#1c2934}h1{color:#24527a}h2{font-size:14px}table{width:100%;border-collapse:collapse;margin:8px 0 16px}td,th{border:1px solid #ccd6df;padding:5px}th{background:#4478ae;color:white}tr:nth-child(even){background:#edf3f9}.subtotal{font-weight:bold;background:#d9e7f5}
</style></head><body>
<h1>AVM Utility Stats — {{ $scope === 'owner' ? "Owner's Report" : ($scope === 'all_apartments' ? 'All Apartments' : \App\Support\UtilityStats::display($unit)) }}</h1>
<p>Reporting period: {{ $start }} to {{ $end }}. All amounts in NGN.</p>
@if($scope === 'owner')
@php
$vended=$rows->sum('amount');$billTotal=$billRows->sum('amount');$dieselTotal=$dieselRows->sum('total_cost');$miscTotal=$miscRows->sum('amount');
$expenditure=$billTotal+$dieselTotal+$miscTotal;$balance=$vended-$expenditure;
@endphp
<h2>Owner's Expenditure Summary</h2><table><tbody>
<tr><td>Electricity vended</td><td>₦{{number_format($vended,2)}}</td></tr>
<tr><td>Electricity bill (EKEDC &amp; Power)</td><td>₦{{number_format($billTotal,2)}}</td></tr>
<tr><td>Diesel supplied</td><td>₦{{number_format($dieselTotal,2)}}</td></tr>
<tr><td>Repair &amp; maintenance</td><td>₦{{number_format($miscRows->where('category','repair_maintenance')->sum('amount'),2)}}</td></tr>
<tr><td>Generator servicing &amp; maintenance</td><td>₦{{number_format($miscRows->where('category','generator_maintenance')->sum('amount'),2)}}</td></tr>
<tr><td>Other miscellaneous</td><td>₦{{number_format($miscRows->where('category','other')->sum('amount'),2)}}</td></tr>
<tr class="subtotal"><td>Total power expenditure</td><td>₦{{number_format($expenditure,2)}}</td></tr>
<tr class="subtotal"><td>Balance</td><td>{{ $balance < 0 ? '-' : '' }}₦{{number_format(abs($balance),2)}} {{ $balance < 0 ? '(Negative)' : '' }}</td></tr>
</tbody></table>
@endif
@php $grouped=$rows->groupBy(function($r){return \App\Support\UtilityStats::display($r->external_label ?: $r->account ?: $r->meter_number);}); @endphp
@foreach($grouped as $name=>$items)
<h2>{{ $name }} — {{ $items->count() }} transactions</h2>
<table><thead><tr><th>Account</th><th>Meter</th><th>Amount (₦)</th><th>Cost (₦)</th><th>Date</th><th>Tariff</th><th>kWh</th><th>Payment ref</th><th>Token</th></tr></thead><tbody>
@foreach($items as $r)<tr><td>{{ $r->account }}</td><td>{{ $r->meter_number }}</td><td>₦{{ number_format($r->amount,2) }}</td><td>₦{{ number_format($r->cost,2) }}</td><td>{{ $r->token_date }}</td><td>{{ $r->tariff }}</td><td>{{ $r->kwh }}</td><td>{{ $r->payment_ref }}</td><td>{{ $r->token }}</td></tr>@endforeach
<tr class="subtotal"><td colspan="2">Subtotal</td><td>₦{{ number_format($items->sum('amount'),2) }}</td><td>₦{{ number_format($items->sum('cost'),2) }}</td><td colspan="5">{{ number_format($items->sum('kwh'),2) }} kWh</td></tr></tbody></table>
@endforeach
<h2>Electricity total: ₦{{ number_format($rows->sum('amount'),2) }} | Cost: ₦{{ number_format($rows->sum('cost'),2) }} | {{ number_format($rows->sum('kwh'),2) }} kWh</h2>
@if($scope === 'owner')
<h2>Electricity bills</h2><table><thead><tr><th>Date</th><th>Description</th><th>Amount (₦)</th></tr></thead><tbody>
@forelse($billRows as $b)<tr><td>{{$b->bill_date}}</td><td>{{$b->description}}</td><td>₦{{number_format($b->amount,2)}}</td></tr>@empty<tr><td colspan="2">No electricity bills</td><td>₦0.00</td></tr>@endforelse
</tbody></table><h2>Diesel purchases</h2><table><thead><tr><th>Date</th><th>Litres</th><th>Cost (₦)</th><th>Supplier</th><th>Notes</th><th>Receipt</th></tr></thead><tbody>
@foreach($dieselRows as $d)<tr><td>{{ $d->purchase_date }}</td><td>{{ $d->litres }}</td><td>₦{{ number_format($d->total_cost,2) }}</td><td>{{ $d->supplier }}</td><td>{{ $d->notes }}</td><td>{{ $d->receipt_name }}</td></tr>@endforeach
</tbody></table><p>Diesel total: ₦{{ number_format($dieselRows->sum('total_cost'),2) }}</p>
<h2>Miscellaneous expenses</h2><table><thead><tr><th>Date</th><th>Description</th><th>Amount (₦)</th></tr></thead><tbody>
@foreach($miscRows as $m)<tr><td>{{ $m->expense_date }}</td><td>{{ $m->description }}</td><td>₦{{ number_format($m->amount,2) }}</td></tr>@endforeach
</tbody></table><p>Miscellaneous total: ₦{{ number_format($miscRows->sum('amount'),2) }}</p>
<h2>Total power expenditure (electricity bill + diesel + miscellaneous): ₦{{ number_format($billRows->sum('amount')+$dieselRows->sum('total_cost')+$miscRows->sum('amount'),2) }}</h2>
@endif
</body></html>
