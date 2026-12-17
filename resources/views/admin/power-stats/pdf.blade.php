<!DOCTYPE html><html><head><meta charset="utf-8">
@include('admin.power-stats.balance-colors')
<style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#1c2934} .summary-card{width:24%;display:inline-block;vertical-align:top;border:1px solid #d5dce3;padding:9px 5px;box-sizing:border-box;min-height:63px;margin-right:0.5%} .summary-label{font-size:11px;color:#59636e;margin-bottom:7px} .summary-value{font-size:16px;font-weight:bold;color:#18242d} .owner-summary th{background:#eef2f7;color:#172533;text-align:left} .owner-summary td:last-child{text-align:right} .owner-summary .subtotal td{background:#dce8f4;font-weight:bold} .report-section{page-break-inside:avoid}h1{color:#24527a;font-size:22px}h2{font-size:17px}table{width:100%;border-collapse:collapse;margin:8px 0 16px}td,th{border:1px solid #ccd6df;padding:7px;font-size:10.5px}th{background:#4478ae;color:white}tr:nth-child(even){background:#edf3f9}.subtotal{font-weight:bold;background:#d9e7f5}
.summary-card{width:22%}thead{display:table-header-group}h2{page-break-after:avoid}.receipt-appendix{page-break-before:always}.receipt-group{margin-top:18px}.receipt-card{page-break-inside:avoid;margin:6px 0 10px;border:1px solid #ccd6df;padding:6px}.receipt-card img{display:block;margin:5px auto}.receipt-group{page-break-after:avoid}.receipt-meta{font-size:10px;color:#4a5969}.receipt-title{font-size:12px;font-weight:bold}
</style></head><body>
@php
    $endDate = \Carbon\Carbon::parse($end);
    $reportingPeriod = \App\Support\AdminDate::range($start, $end);
@endphp
@include('admin.power-stats.pdf-logo')
<h1>{{ $scope === 'owner' ? "Avenue Montaigne Power Stats - Owner Reports" : ($scope === 'all_apartments' ? 'All Apartments' : \App\Support\UtilityStats::display($unit)) }}</h1>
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
$electricityRevenue = $vended + $estimatedRevenue;
$balance = $electricityRevenue - $expenditure;
$categoryLabels = ['repair_maintenance' => 'Repair & maintenance', 'generator_maintenance' => 'Generator servicing & maintenance', 'other' => 'Other miscellaneous'];
@endphp
<h2>Summary for {{ $reportingPeriod }}</h2>
@if($scope === 'owner')
@php
$repairTotal = $miscRows->filter(fn($m) => ($m->category ?? 'other') === 'repair_maintenance')->sum('amount');
$generatorTotal = $miscRows->filter(fn($m) => ($m->category ?? 'other') === 'generator_maintenance')->sum('amount');
$otherTotal = $miscRows->filter(fn($m) => !in_array(($m->category ?? 'other'), ['repair_maintenance','generator_maintenance']))->sum('amount');
@endphp
<div class="report-section">
<div class="summary-card"><div class="summary-label">Electricity Revenue</div><div class="summary-value">₦{{ number_format($electricityRevenue,2) }}</div></div>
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
<tr><th>Electricity Revenue</th><td>₦{{ number_format($electricityRevenue,2) }}</td></tr>
<tr class="subtotal"><td>Balance (revenue − expenditure)</td><td class="{{ \App\Support\UtilityStats::balanceClass($balance) }}">{{ round($balance,2) < 0 ? '−' : '' }}₦{{ number_format(abs($balance),2) }}</td></tr>
</tbody></table>
<p>Electricity vended via myxtate: ₦{{ number_format($vended,2) }} | Total purchased: {{ \App\Support\UtilityStats::formatReading($kwhTotal) }} kWh | Transactions: {{ $rows->count() }}</p>
<p>Electricity bills, diesel and miscellaneous expenses are counted once. Missing entries within the selected date range appear as ₦0.00.</p>
</div>
@includeWhen(!empty($monthsWithoutVending), 'admin.power-stats.pdf-apartments-without-vending')
@else
<table class="owner-summary"><tbody>
<tr><th>Electricity Revenue</th><td>₦{{ number_format($electricityRevenue,2) }}</td></tr>
<tr><th>Electricity vended via myxtate</th><td>₦{{ number_format($vended,2) }}</td></tr>
<tr><th>Total electricity purchased</th><td>{{ \App\Support\UtilityStats::formatReading($kwhTotal) }} kWh</td></tr>
<tr><th>Transactions</th><td>{{ $rows->count() }}</td></tr>
</tbody></table>
<p>Apartment reports exclude electricity bills, diesel and other owner expenses.</p>
@endif
{{-- Estimated electricity billing by apartment / commercial unit, for this report period. --}}
<div class="report-section">
<h2>Estimated billing (Apartment(s) with faulty meter)</h2>
<table>
<thead><tr><th>Apartment / Unit</th><th>Estimated billing date</th><th>Description</th><th>Amount (₦)</th></tr></thead>
<tbody>
@forelse($estimatedBillRows as $estimate)
<tr>
<td>{{ \App\Support\UtilityStats::display($estimate->unit ?: 'Unassigned') }}</td>
<td>{{ \App\Support\AdminDate::date($estimate->bill_date) }}</td>
<td>{{ $estimate->description ?? '' }}</td>
<td>₦{{ number_format($estimate->amount, 2) }}</td>
</tr>
@empty
<tr><td colspan="4">No estimated electricity billing recorded for this period.</td></tr>
@endforelse
@if($estimatedBillRows->isNotEmpty())
<tr class="subtotal"><td colspan="3">Total estimated electricity billing</td><td>₦{{ number_format($estimatedBillRows->sum('amount'), 2) }}</td></tr>
@endif
</tbody>
</table>
</div>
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
@foreach($items as $r)<tr><td>{{ $r->account }}</td><td>{{ $r->meter_number }}</td><td>₦{{ number_format($r->amount,2) }}</td><td>₦{{ number_format($r->cost,2) }}</td><td>{{ \App\Support\AdminDate::timestamp($r->token_date) }}</td><td>{{ \App\Support\UtilityStats::formatReading($r->tariff) }}</td><td>{{ \App\Support\UtilityStats::formatReading($r->kwh) }}</td><td>{{ $r->payment_ref }}</td><td>{{ $r->token }}</td></tr>@endforeach
<tr class="subtotal"><td colspan="2">Subtotal</td><td>₦{{ number_format($items->sum('amount'),2) }}</td><td>₦{{ number_format($items->sum('cost'),2) }}</td><td colspan="5">{{ \App\Support\UtilityStats::formatReading($items->sum('kwh')) }} kWh</td></tr></tbody></table>
@endforeach
<h2>Facility Expense</h2>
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
@forelse($dieselRows as $d)
<tr>
    <td>{{ \App\Support\AdminDate::date($d->purchase_date) }}</td><td>{{ $d->litres }}</td><td>₦{{ number_format($d->total_cost,2) }}</td><td>{{ $d->supplier }}</td><td>{{ $d->notes }}</td>
    <td>
        @forelse(\App\Support\UtilityExpenseReceipts::forExpense($d) as $receipt)
            <div>{{ $receipt['name'] }}</div>
        @empty
            {{ $d->receipt_name ?? '—' }}
        @endforelse
    </td>
</tr>
@empty
<tr><td colspan="2">No diesel purchases for this period</td><td>₦0.00</td><td colspan="3">—</td></tr>
@endforelse
</tbody></table><p>Diesel total: ₦{{ number_format($dieselRows->sum('total_cost'),2) }}</p>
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
<h2>Total power expenditure (electricity bill + diesel + miscellaneous): ₦{{ number_format($billRows->sum('amount')+$dieselRows->sum('total_cost')+$miscRows->sum('amount'),2) }}</h2>
@endif

{{-- Receipt images are embedded from private local storage so PDF rendering does not depend on authenticated URLs. --}}
@php
    $receiptGroups = [
        ['heading' => 'Electricity Bills', 'kind' => 'electricity-bill', 'rows' => $billRows, 'date' => 'bill_date'],
        ['heading' => 'Diesel Purchases', 'kind' => 'diesel', 'rows' => $dieselRows, 'date' => 'purchase_date'],
        ['heading' => 'Miscellaneous Expenses', 'kind' => 'miscellaneous', 'rows' => $miscRows, 'date' => 'expense_date'],
        ['heading' => 'Estimated Electricity Bills', 'kind' => 'estimated-electricity-bill', 'rows' => $estimatedBillRows, 'date' => 'bill_date'],
    ];
    $receiptImages = [];
    $receiptNonImages = [];
    $receiptDisk = \Illuminate\Support\Facades\Storage::disk('local');
    foreach ($receiptGroups as $group) {
        $groupImages = [];
        $groupNonImages = [];
        foreach ($group['rows'] as $entry) {
            $receiptLinks = \App\Support\UtilityExpenseReceipts::links($group['kind'], $entry);
            foreach (\App\Support\UtilityExpenseReceipts::forExpense($entry) as $index => $attachment) {
                $path = $attachment['path'] ?? null;
                if (!$path || !$receiptDisk->exists($path)) {
                    continue;
                }
                $label = $attachment['name'] ?? basename($path);
                $date = \App\Support\AdminDate::date($entry->{$group['date']});
                $description = $entry->description ?? $entry->supplier ?? $entry->notes ?? '';
                $isPdf = $receiptLinks[$index]['preview_type'] === 'pdf';
                $bytes = $isPdf ? null : $receiptDisk->get($path);
                $dimensions = $bytes ? @getimagesizefromstring($bytes) : false;
                if (!$dimensions || !in_array($dimensions['mime'], ['image/jpeg', 'image/png'], true)) {
                    $groupNonImages[] = [
                        'name' => $label,
                        'date' => $date,
                        'url' => $isPdf ? $receiptLinks[$index]['preview_url'] : null,
                        'appended' => isset($appendedPdfReceipts[$path]),
                    ];
                    continue;
                }
                [$width, $height] = $dimensions;
                $scale = min(1, 780 / $width, 450 / $height);
                $groupImages[] = [
                    'name' => $label,
                    'date' => $date,
                    'description' => $description,
                    'amount' => $group['kind'] === 'diesel' ? $entry->total_cost : $entry->amount,
                    'src' => 'data:'.$dimensions['mime'].';base64,'.base64_encode($bytes),
                    'width' => max(1, (int) round($width * $scale)),
                    'height' => max(1, (int) round($height * $scale)),
                ];
            }
        }
        $receiptImages[] = ['heading' => $group['heading'], 'items' => $groupImages];
        $receiptNonImages[] = ['heading' => $group['heading'], 'items' => $groupNonImages];
    }
    $hasReceiptAttachments = collect($receiptImages)->contains(fn($g) => count($g['items']) > 0) || collect($receiptNonImages)->contains(fn($g) => count($g['items']) > 0);
@endphp
@if($hasReceiptAttachments)
<div class="receipt-appendix">
    <h1>Supporting Receipts &amp; Images</h1>
    <p>Reporting period: {{ $reportingPeriod }}</p>
    @foreach($receiptImages as $group)
        @if(count($group['items']))
            <div class="receipt-group"><h2>{{ $group['heading'] }}</h2></div>
            @foreach($group['items'] as $item)
                <div class="receipt-card">
                    <div class="receipt-title">{{ $item['name'] }}</div>
                    <div class="receipt-meta">{{ $item['date'] }} @if($item['description']) | {{ $item['description'] }} @endif | ₦{{ number_format((float)$item['amount'], 2) }}</div>
                    <img src="{{ $item['src'] }}" alt="{{ $item['name'] }}" width="{{ $item['width'] }}" height="{{ $item['height'] }}">
                </div>
            @endforeach
        @endif
    @endforeach
    @foreach($receiptNonImages as $group)
        @if(count($group['items']))
            <h2>{{ $group['heading'] }} - Document receipts</h2>
            <table><thead><tr><th>Date</th><th>File</th><th>Pages</th></tr></thead><tbody>
            @foreach($group['items'] as $item)
                <tr>
                    <td>{{ $item['date'] }}</td>
                    <td>
                        @if($item['url'])
                            <a href="{{ $item['url'] }}">{{ $item['name'] }}</a>
                        @else
                            {{ $item['name'] }}
                        @endif
                    </td>
                    <td>{{ $item['appended'] ? 'Appended to this report' : ($item['url'] ? 'Open original PDF' : 'See original attachment') }}</td>
                </tr>
            @endforeach
            </tbody></table>
        @endif
    @endforeach
</div>
@endif
</body></html>
