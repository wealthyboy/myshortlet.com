<!DOCTYPE html><html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#1c2934} .summary-card{width:24%;display:inline-block;vertical-align:top;border:1px solid #d5dce3;padding:9px 5px;box-sizing:border-box;min-height:63px;margin-right:0.5%} .summary-label{font-size:11px;color:#59636e;margin-bottom:7px} .summary-value{font-size:16px;font-weight:bold;color:#18242d} .owner-summary th{background:#eef2f7;color:#172533;text-align:left} .owner-summary td:last-child{text-align:right} .owner-summary .subtotal td{background:#dce8f4;font-weight:bold} .negative{color:#b42318;font-weight:bold} .positive{color:#13804a;font-weight:bold} .report-section{page-break-inside:avoid}h1{color:#24527a;font-size:22px}h2{font-size:17px}table{width:100%;border-collapse:collapse;margin:8px 0 16px}td,th{border:1px solid #ccd6df;padding:7px;font-size:10.5px}th{background:#4478ae;color:white}tr:nth-child(even){background:#edf3f9}.subtotal{font-weight:bold;background:#d9e7f5}
.summary-card{width:22%}thead{display:table-header-group}h2{page-break-after:avoid}
</style></head><body>
@php
    $endDate = \Carbon\Carbon::parse($end);
    $reportingPeriod = \App\Support\AdminDate::range($start, $end);
@endphp
@include('admin.power-stats.pdf-logo')
<h1>AVM Utility Stats — {{ $scope === 'owner' ? "Owner's Report" : ($scope === 'all_apartments' ? 'All Apartments' : \App\Support\UtilityStats::display($unit)) }}</h1>
<p>Reporting period: {{ $reportingPeriod }}. All amounts in NGN. {{ $scope === 'owner' ? 'Owner expenses included.' : ($scope === 'apartment' ? 'Electricity and Service Charge.' : 'Electricity-only report; diesel and miscellaneous expenses excluded.') }}</p>
@php
$vended = $rows->sum('amount');
$unitCost = $rows->sum('cost');
$kwhTotal = $rows->sum('kwh');
$billTotal = $billRows->sum('amount');
$dieselTotal = $dieselRows->sum('total_cost');
$miscTotal = $miscRows->sum('amount');
$expenditure = $billTotal + $dieselTotal + $miscTotal;
$estimatedRevenue = $estimatedBillRows->sum('amount');
$balance = $vended - $expenditure;
$categoryLabels = ['repair_maintenance' => 'Repair & maintenance', 'generator_maintenance' => 'Generator servicing & maintenance', 'other' => 'Other miscellaneous'];
@endphp
<h2>Summary for {{ $reportingPeriod }}</h2>
<div class="report-section"><h2>Estimated Electricity Billing — Revenue</h2>
<p><strong>Estimated billing for period: ₦{{ number_format($estimatedRevenue, 2) }}</strong>. This is projected revenue allocated to apartments, not confirmed received revenue; it is excluded from actual vended revenue and actual profit/loss.</p>
<table><thead><tr><th>Date</th><th>Apartment</th><th>Description</th><th>Estimated revenue (₦)</th></tr></thead><tbody>
@forelse($estimatedBillRows as $estimate)
<tr><td>{{ \App\Support\AdminDate::date($estimate->bill_date) }}</td><td>{{ (\App\Support\UtilityStats::COMMERCIAL_UNITS[$estimate->unit ?? ''] ?? \App\Support\UtilityStats::display($estimate->unit ?? '')) }}</td><td>{{ $estimate->description ?: 'Estimated electricity billing' }}</td><td>₦{{ number_format($estimate->amount, 2) }}</td></tr>
@empty
<tr><td colspan="3">No estimated electricity billing for this period</td><td>₦0.00</td></tr>
@endforelse
<tr class="subtotal"><td colspan="3">Total estimated electricity revenue</td><td>₦{{ number_format($estimatedRevenue, 2) }}</td></tr>
</tbody></table></div>
@if($scope === 'owner')
@php
$repairTotal = $miscRows->filter(fn($m) => ($m->category ?? 'other') === 'repair_maintenance')->sum('amount');
$generatorTotal = $miscRows->filter(fn($m) => ($m->category ?? 'other') === 'generator_maintenance')->sum('amount');
$otherTotal = $miscRows->filter(fn($m) => !in_array(($m->category ?? 'other'), ['repair_maintenance','generator_maintenance']))->sum('amount');
@endphp
<div class="report-section">
<div class="summary-card"><div class="summary-label">Electricity vended</div><div class="summary-value">₦{{ number_format($vended,2) }}</div></div>
<div class="summary-card"><div class="summary-label">Electricity bill (EKEDC &amp; Power)</div><div class="summary-value">₦{{ number_format($billTotal,2) }}</div></div>
<div class="summary-card"><div class="summary-label">Diesel supplied</div><div class="summary-value">₦{{ number_format($dieselTotal,2) }}</div></div>
<div class="summary-card"><div class="summary-label">Servicing, maintenance &amp; miscellaneous</div><div class="summary-value">₦{{ number_format($miscTotal,2) }}</div></div>
<table class="owner-summary"><tbody>
<tr><th>Electricity bill</th><td>₦{{ number_format($billTotal,2) }}</td></tr>
<tr><th>Repair &amp; maintenance</th><td>₦{{ number_format($repairTotal,2) }}</td></tr>
<tr><th>Diesel supply</th><td>₦{{ number_format($dieselTotal,2) }}</td></tr>
<tr><th>Generator servicing &amp; maintenance</th><td>₦{{ number_format($generatorTotal,2) }}</td></tr>
<tr><th>Other miscellaneous</th><td>₦{{ number_format($otherTotal,2) }}</td></tr>
<tr class="subtotal"><td>Total power expenditure</td><td>₦{{ number_format($expenditure,2) }}</td></tr>
<tr><th>Electricity vended</th><td>₦{{ number_format($vended,2) }}</td></tr>
<tr class="subtotal"><td>Balance (vended − expenditure)</td><td class="{{ round($balance,2) < 0 ? 'negative' : (round($balance,2) > 0 ? 'positive' : '') }}">{{ round($balance,2) < 0 ? '−' : '' }}₦{{ number_format(abs($balance),2) }}</td></tr>
</tbody></table>
<p>Electricity cost of units: ₦{{ number_format($unitCost,2) }} | Total purchased: {{ number_format($kwhTotal,2) }} kWh | Transactions: {{ $rows->count() }}</p>
<p>Electricity bills, diesel and miscellaneous expenses are counted once. Missing entries within the selected date range appear as ₦0.00.</p>
</div>
@else
<table class="owner-summary"><tbody>
<tr><th>Electricity vended</th><td>₦{{ number_format($vended,2) }}</td></tr>
<tr><th>Electricity cost of units</th><td>₦{{ number_format($unitCost,2) }}</td></tr>
<tr><th>Total electricity purchased</th><td>{{ number_format($kwhTotal,2) }} kWh</td></tr>
<tr><th>Transactions</th><td>{{ $rows->count() }}</td></tr>
</tbody></table>
<p>Apartment reports exclude electricity bills, diesel and other owner expenses.</p>
@endif
@if($scope === 'owner')
<h2>Miscellaneous expense breakdown</h2>
<table><thead><tr><th>Date</th><th>Description</th><th>Category</th><th>Amount (₦)</th></tr></thead><tbody>
@forelse($miscRows as $m)
<tr><td>{{ \App\Support\AdminDate::date($m->expense_date) }}</td><td>{{ $m->description ?: 'No description' }}</td><td>{{ $categoryLabels[$m->category ?? 'other'] ?? 'Other miscellaneous' }}</td><td>₦{{ number_format($m->amount,2) }}</td></tr>
@empty
<tr><td>—</td><td>No miscellaneous expenses for this period</td><td>—</td><td>₦0.00</td></tr>
@endforelse
<tr class="subtotal"><td colspan="3">Total miscellaneous expenses</td><td>₦{{ number_format($miscTotal,2) }}</td></tr>
</tbody></table>
@endif
@if($scope === 'apartment')
<h2>Electricity Transactions</h2>
@if($rows->isEmpty())
<p>No synced electricity transactions were found for this apartment for {{ $reportingPeriod }}.</p>
@endif
@php $grouped = $rows->isEmpty() ? collect() : collect([\App\Support\UtilityStats::display($unit) => $rows]); @endphp
@else
@php $grouped=$rows->groupBy(function($r){return \App\Support\UtilityStats::display($r->external_label ?: $r->account ?: $r->meter_number);}); @endphp
@endif
@foreach($grouped as $name=>$items)
@if($scope !== 'apartment')
<h2>{{ $name }} — {{ $items->count() }} transactions</h2>
@endif
<table><thead><tr><th>Account</th><th>Meter</th><th>Amount (₦)</th><th>Cost (₦)</th><th>Date</th><th>Tariff</th><th>kWh</th><th>Payment ref</th><th>Token</th></tr></thead><tbody>
@foreach($items as $r)<tr><td>{{ $r->account }}</td><td>{{ $r->meter_number }}</td><td>₦{{ number_format($r->amount,2) }}</td><td>₦{{ number_format($r->cost,2) }}</td><td>{{ \App\Support\AdminDate::timestamp($r->token_date) }}</td><td>{{ $r->tariff }}</td><td>{{ $r->kwh }}</td><td>{{ $r->payment_ref }}</td><td>{{ $r->token }}</td></tr>@endforeach
<tr class="subtotal"><td colspan="2">Subtotal</td><td>₦{{ number_format($items->sum('amount'),2) }}</td><td>₦{{ number_format($items->sum('cost'),2) }}</td><td colspan="5">{{ number_format($items->sum('kwh'),2) }} kWh</td></tr></tbody></table>
@endforeach
<h2>Electricity total: ₦{{ number_format($rows->sum('amount'),2) }} | Cost: ₦{{ number_format($rows->sum('cost'),2) }} | {{ number_format($rows->sum('kwh'),2) }} kWh</h2>
@if($scope === 'apartment')
<div style="page-break-inside: avoid;">
<h2>Service Charge</h2>
@php
    // Annual service charge schedule supplied by AVM management.
    $commonAreaAnnual = 3000000;
    $shortletMonthly = 345000;
    $commonAreaQuarterly = 750000;
    $annualExpected = $commonAreaAnnual + ($shortletMonthly * 12);
    $monthlyEquivalent = ($commonAreaAnnual / 12) + $shortletMonthly;
    $yearToDateCredits = $serviceCharge->year_to_date_credits ?? null;
    $overallBalance = $yearToDateCredits !== null ? round($annualExpected - (float) $yearToDateCredits, 2) : null;
@endphp
<table class="owner-summary"><tbody>
<tr><th>Total service charge expected (annual)</th><td>₦{{ number_format($annualExpected, 2) }}</td></tr>
<tr><th>Common area (annual)</th><td>₦{{ number_format($commonAreaAnnual, 2) }}</td></tr>
<tr><th>Common area (quarterly payment)</th><td>₦{{ number_format($commonAreaQuarterly, 2) }}</td></tr>
<tr><th>Shortlet operations (monthly)</th><td>₦{{ number_format($shortletMonthly, 2) }}</td></tr>
<tr class="subtotal"><td>Monthly service charge equivalent (common area + operations)</td><td>₦{{ number_format($monthlyEquivalent, 2) }}</td></tr>
@if(!empty($serviceCharge))
<tr><th>Outstanding service charge balance (synced API)</th><td>₦{{ number_format(abs($serviceCharge->net ?? $serviceCharge->balance ?? 0), 2) }}</td></tr>
@endif
@if($overallBalance !== null)
<tr><th>Service charge credits (year to date)</th><td>₦{{ number_format($yearToDateCredits, 2) }}</td></tr>
<tr class="subtotal"><td>Overall service charge balance</td><td>{{ $overallBalance < 0 ? '-' : '' }}₦{{ number_format(abs($overallBalance), 2) }}</td></tr>
@endif
</tbody></table>
@if($overallBalance !== null)
<p>The overall balance deducts credits recorded from 1 January {{ $endDate->year }} through {{ \App\Support\AdminDate::date($endDate) }} from the expected annual service charge.</p>
@endif
<p>Common area is payable quarterly (₦750,000 per quarter); the monthly equivalent of ₦250,000 is for comparison, not an additional monthly payment. Shortlet operations are ₦345,000 per month.</p>
<p>The outstanding balance is sourced from synced service charge records and may include previous periods. Monthly payments received cannot be inferred from the outstanding balance alone.</p>
</div>
@include('admin.apartment-expenses.pdf')
@endif
@if($scope === 'owner')
<h2>Electricity bills</h2><table><thead><tr><th>Date</th><th>Description</th><th>Amount (₦)</th></tr></thead><tbody>
@forelse($billRows as $b)<tr><td>{{ \App\Support\AdminDate::date($b->bill_date) }}</td><td>{{$b->description}}</td><td>₦{{number_format($b->amount,2)}}</td></tr>@empty<tr><td colspan="2">No electricity bills</td><td>₦0.00</td></tr>@endforelse
</tbody></table><h2>Diesel purchases</h2><table><thead><tr><th>Date</th><th>Litres</th><th>Cost (₦)</th><th>Supplier</th><th>Notes</th><th>Receipt</th></tr></thead><tbody>
@forelse($dieselRows as $d)<tr><td>{{ \App\Support\AdminDate::date($d->purchase_date) }}</td><td>{{ $d->litres }}</td><td>₦{{ number_format($d->total_cost,2) }}</td><td>{{ $d->supplier }}</td><td>{{ $d->notes }}</td><td>{{ $d->receipt_name }}</td></tr>@empty<tr><td colspan="2">No diesel purchases for this period</td><td>₦0.00</td><td colspan="3">—</td></tr>@endforelse
</tbody></table><p>Diesel total: ₦{{ number_format($dieselRows->sum('total_cost'),2) }}</p>
<h2>Total power expenditure (electricity bill + diesel + miscellaneous): ₦{{ number_format($billRows->sum('amount')+$dieselRows->sum('total_cost')+$miscRows->sum('amount'),2) }}</h2>
@endif
</body></html>
