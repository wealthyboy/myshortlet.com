<!DOCTYPE html><html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#1c2934} .summary-card{width:24%;display:inline-block;vertical-align:top;border:1px solid #d5dce3;padding:9px 5px;box-sizing:border-box;min-height:63px;margin-right:0.5%} .summary-label{font-size:9px;color:#59636e;margin-bottom:7px} .summary-value{font-size:14px;font-weight:bold;color:#18242d} .owner-summary th{background:#eef2f7;color:#172533;text-align:left} .owner-summary td:last-child{text-align:right} .owner-summary .subtotal td{background:#dce8f4;font-weight:bold} .negative{color:#b42318;font-weight:bold} .positive{color:#13804a;font-weight:bold} .report-section{page-break-inside:avoid}h1{color:#24527a}h2{font-size:14px}table{width:100%;border-collapse:collapse;margin:8px 0 16px}td,th{border:1px solid #ccd6df;padding:5px}th{background:#4478ae;color:white}tr:nth-child(even){background:#edf3f9}.subtotal{font-weight:bold;background:#d9e7f5}
.summary-card{width:22%}thead{display:table-header-group}td{overflow-wrap:break-word}h2{page-break-after:avoid}
</style></head><body>
@include('admin.power-stats.pdf-logo')
<h1>AVM Service Charge — {{$title}}</h1>
<p>Reporting period: {{ \App\Support\AdminDate::range($start, $end) }}. All amounts in NGN.</p>
<h2>Summary</h2>
<div class="report-section">
@foreach(['billed'=>'Total Billed','paid'=>'Payments Received','balance'=>'Balance'] as $key=>$label)
<div class="summary-card"><div class="summary-label">{{$label}}</div><div class="summary-value">₦{{number_format($summary[$key],2)}}</div></div>
@endforeach
<div class="summary-card"><div class="summary-label">Transactions</div><div class="summary-value">{{number_format($summary['count'])}}</div></div>
<p>Balance includes all synced charges and payments as at report generation, regardless of the reporting period. Positive amounts are owed; negative amounts are credit. Billed, paid and transaction details cover the selected period.</p>
</div>
@if($scope === 'all_apartments')
<h2>Apartment breakdown</h2><table><thead><tr><th>Apartment / account</th><th>Transactions</th><th>Total Billed</th><th>Payments Received</th><th>Balance</th></tr></thead>
<tbody>@forelse($groups as $key=>$items)<tr><td>{{\App\Support\UtilityStats::display($key)}}</td><td>{{$items->count()}}</td><td>₦{{number_format($items->sum('debit'),2)}}</td><td>₦{{number_format($items->sum('credit'),2)}}</td><td>₦{{number_format($balances[$key]->balance,2)}}</td></tr>
@empty<tr><td colspan="5">No transactions for the selected period.</td></tr>@endforelse</tbody></table>
@endif
<h2>Detailed transactions</h2>
@include('admin.service-charge.transaction-table')
@if($scope === 'apartment')
    @include('admin.apartment-expenses.pdf')
@endif
</body></html>
