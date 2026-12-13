@extends('admin.layouts.app')
@section('content')
<style>
.utility-stats{padding:24px 28px 44px}.utility-stats .card{background:#fff;border:1px solid #e4e8ed;border-radius:10px;margin-bottom:20px;box-shadow:0 2px 8px rgba(0,0,0,.03)}.utility-stats .card-body{padding:24px!important}.utility-stats .us-flex{display:flex;flex-wrap:wrap;gap:12px;align-items:end}.utility-stats label{font-weight:600;display:block;margin:0}.utility-stats .form-control{height:40px;border-radius:5px;padding:8px 10px}.utility-stats .us-field{min-width:155px;flex:1}.utility-stats .us-field label{margin-bottom:5px}.utility-stats .btn{min-height:39px;padding:9px 16px;font-weight:600;border-radius:5px}.utility-stats .us-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.utility-stats .us-stat{padding:20px;border:1px solid #e4e8ed;border-radius:9px;background:#fff}.utility-stats .us-stat strong{font-size:25px;display:block;margin-top:8px}.utility-stats .us-table{overflow-x:auto}.utility-stats .table th,.utility-stats .table td{padding:11px 13px!important;vertical-align:middle}.utility-stats .table th{background:#f3f5f8}.utility-stats h4{font-weight:700;margin:0 0 17px}.utility-stats .us-drop{border:2px dashed #bfc8d4;border-radius:8px;padding:18px;background:#fafbfc}.utility-stats .us-muted{color:#677381}.utility-stats .us-actions{display:flex;flex-wrap:wrap;gap:9px}.utility-stats .us-misc-row{display:flex;gap:10px;align-items:end;margin-bottom:10px}.utility-stats .us-misc-row .us-field{flex:1}.utility-stats .us-misc-row .us-amount{max-width:220px}@media(max-width:850px){.utility-stats{padding:14px}.utility-stats .us-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.utility-stats .us-misc-row{flex-wrap:wrap}}@media(max-width:450px){.utility-stats .us-stats{grid-template-columns:1fr}}
.utility-stats .us-receipt-input{position:absolute;width:1px;height:1px;padding:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
.utility-stats .us-drop{display:flex;align-items:center;gap:14px;margin:15px 0;cursor:pointer}
.utility-stats .us-drop:hover,.utility-stats .us-drop.is-dragging{border-color:#557aab;background:#edf5ff}
.utility-stats .us-receipt-input:focus-visible + .us-drop{outline:2px solid #32629b;outline-offset:3px}
.utility-stats .us-receipt-input:disabled + .us-drop{cursor:wait;opacity:.65}
.utility-stats .us-receipt-thumb{display:block;width:96px;height:96px;max-width:100%;object-fit:contain;background:#fff;border:1px solid #dce3ea;border-radius:6px}
.utility-stats .us-receipt-copy{min-width:0}
.utility-stats .us-receipt-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,150px));gap:10px;margin-bottom:12px}
.utility-stats .us-receipt-item{min-width:0;overflow-wrap:anywhere}
.utility-stats [id="electricity-by-meter"],.utility-stats [id="electricity-transactions"],.utility-stats [id="apartments-with-purchases"]{scroll-margin-top:20px}
</style>
<div class="container-fluid utility-stats">
@php($statisticsPage = request()->routeIs('admin.utility-stats.statistics'))
<h3 style="font-weight:700;margin:0 0 5px">{{ $statisticsPage ? 'Electricity Details' : 'Create Utility Report' }}</h3><p><a href="{{ route('admin.utility-stats.index', ['month' => $month]) }}" class="btn btn-default">← Electricity Stats</a></p><p class="us-muted">Electricity purchases and owner operating expenses. {{number_format($allCount)}} transactions stored across all dates.</p>
@if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{implode(' ', $errors->all())}}</div>@endif
@if($scope === 'owner')
<div class="card us-owner-summary"><div class="card-body">
<h4>{{ \Carbon\Carbon::parse($start)->format('F Y') }} — Owner's Utility Summary</h4>
<p class="us-muted">{{ \App\Support\AdminDate::range($start, $end) }} · All figures follow the selected date range.</p>
<div class="us-stats" style="margin:16px 0">
<div class="us-stat">Electricity vended<strong>₦{{number_format($summary->amount,2)}}</strong></div>
<div class="us-stat">Electricity bill (EKEDC &amp; Power)<strong data-us-bill-total>₦{{number_format($electricityBill,2)}}</strong></div>
<div class="us-stat">Diesel supplied<strong data-us-diesel-total>₦{{number_format($diesel,2)}}</strong></div>
<div class="us-stat">Servicing, maintenance &amp; miscellaneous<strong>₦{{number_format($misc,2)}}</strong></div>
</div>
<div class="us-table"><table class="table table-striped"><tbody>
<tr><th>Electricity bill</th><td class="text-right" data-us-bill-total>₦{{number_format($electricityBill,2)}}</td></tr>
<tr><th>Repair &amp; maintenance</th><td class="text-right">₦{{number_format($repairMaintenance,2)}}</td></tr>
<tr><th>Diesel supply</th><td class="text-right" data-us-diesel-total>₦{{number_format($diesel,2)}}</td></tr>
<tr><th>Generator servicing &amp; maintenance</th><td class="text-right">₦{{number_format($generatorMaintenance,2)}}</td></tr>
<tr><th>Other miscellaneous</th><td class="text-right">₦{{number_format($otherMisc,2)}}</td></tr>
<tr><th>Total power expenditure</th><td class="text-right"><strong data-us-diesel-expenditure>₦{{number_format($totalPowerExpenditure,2)}}</strong></td></tr>
<tr><th>Electricity vended</th><td class="text-right">₦{{number_format($summary->amount,2)}}</td></tr>
<tr><th>Balance (vended − expenditure)</th><td class="text-right"><strong data-us-diesel-balance style="color:{{$powerBalance < 0 ? '#c0392b' : '#1e824c'}}">{{$powerBalance < 0 ? '−' : ''}}₦{{number_format(abs($powerBalance),2)}} {{$powerBalance < 0 ? '(Negative)' : ($powerBalance > 0 ? '(Positive)' : '(Zero)')}}</strong></td></tr>
</tbody></table></div>
<p class="us-muted"><small>Electricity bill is entered separately. Diesel and miscellaneous amounts are counted once only. No entries in the selected period are treated as ₦0.00.</small></p>
</div></div>
@endif
<div class="card"><div class="card-body">
<h4>Report filters</h4>
<form id="us-filter" method="GET" action="{{route($statisticsPage ? 'admin.utility-stats.statistics' : 'admin.utility-stats.create')}}" class="us-flex">
<div class="us-field"><label>Month</label><input class="form-control" type="month" name="month" id="us-month" value="{{$month}}"></div>
<div class="us-field"><label>From</label><input class="form-control" type="date" name="start_date" id="us-from" value="{{$start}}" required></div>
<div class="us-field"><label>To</label><input class="form-control" type="date" name="end_date" id="us-to" value="{{$end}}" required></div>
<div class="us-field"><label>Report type</label><select class="form-control" name="scope" id="us-scope"><option value="owner" {{$scope==='owner'?'selected':''}}>Owner's Report</option><option value="all_apartments" {{$scope==='all_apartments'?'selected':''}}>All Apartments</option><option value="apartment" {{$scope==='apartment'?'selected':''}}>Individual Apartment</option></select></div>
<div class="us-field" id="us-unit-wrap" style="{{$scope==='apartment'?'':'display:none'}}"><label>Apartment</label><select class="form-control" name="unit" id="us-unit"><option value="">Select apartment</option>@foreach(\App\Support\UtilityStats::UNITS as $key=>$value)<option value="{{$key}}" {{\App\Support\UtilityStats::normalized($unit)===$key?'selected':''}}>{{$value[0]}} — {{$value[1]}}</option>@endforeach</select></div>
<button class="btn btn-primary" type="submit">Apply</button>
</form>
<div class="us-actions" style="margin-top:15px">
<a id="us-csv" class="btn btn-info" href="{{route('admin.utility-stats.csv',request()->query())}}">Export CSV</a>
<button id="us-pdf" class="btn btn-primary" type="button">Generate &amp; Save PDF</button>
<form action="{{route('admin.utility-stats.refresh')}}" method="POST" id="us-refresh">@csrf<button class="btn btn-warning" type="submit">Refresh All Transactions</button></form>
</div><p class="us-muted" style="margin:13px 0 0"><small>Last portal sync: {{$sync ? $sync->status.' — '.\App\Support\AdminDate::timestamp($sync->started_at).' — '.$sync->message : 'Not run'}}.</small></p>
</div></div>
@if($scope === 'apartment')
    @include('admin.apartment-expenses.form')
@endif
<div class="us-stats" style="margin-bottom:20px"><div class="us-stat">Transactions<strong>{{number_format($summary->transactions)}}</strong></div><div class="us-stat">Electricity amount (₦)<strong>₦{{number_format($summary->amount,2)}}</strong></div><div class="us-stat">Electricity cost (₦)<strong>₦{{number_format($summary->cost,2)}}</strong></div><div class="us-stat">kWh<strong>{{number_format($summary->kwh,2)}}</strong></div></div>
@if($scope === 'all_apartments')
<section class="card" id="apartments-with-purchases" aria-labelledby="apartments-with-purchases-heading">
    <div class="card-body">
        <h4 id="apartments-with-purchases-heading">Apartments that vended electricity</h4>
        <p class="us-muted">{{ \App\Support\AdminDate::range($start, $end) }} · {{ number_format($apartmentsVended->count()) }} {{ \Illuminate\Support\Str::plural('apartment', $apartmentsVended->count()) }}</p>
        <div class="us-table">
            <table class="table table-striped">
                <thead><tr><th>Apartment</th><th>Transactions</th><th>Amount (₦)</th><th>Cost (₦)</th><th>kWh</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse($apartmentsVended as $account => $totals)
                        <tr>
                            <th scope="row">{{ \App\Support\UtilityStats::display($account) }}</th>
                            <td>{{ number_format($totals['transactions']) }}</td>
                            <td>₦{{ number_format($totals['amount'], 2) }}</td>
                            <td>₦{{ number_format($totals['cost'], 2) }}</td>
                            <td>{{ number_format($totals['kwh'], 2) }}</td>
                            <td><a href="{{ route('admin.utility-stats.statistics', ['month' => $month, 'start_date' => $start, 'end_date' => $end, 'scope' => 'apartment', 'unit' => $account]) }}#electricity-transactions">View transactions</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No apartments had synced electricity purchases for this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endif
<div class="card" id="electricity-by-meter"><div class="card-body"><h4>Electricity by meter</h4><div class="us-table"><table class="table table-striped"><thead><tr><th>Apartment / Unit</th><th>Transactions</th><th>Amount (₦)</th><th>Cost (₦)</th><th>kWh</th></tr></thead><tbody>@forelse($byMeter as $r)<tr><td><b>{{\App\Support\UtilityStats::display($r->label)}}</b></td><td>{{$r->transactions}}</td><td>₦{{number_format($r->amount,2)}}</td><td>₦{{number_format($r->cost,2)}}</td><td>{{number_format($r->kwh,2)}}</td></tr>@empty<tr><td colspan="5">No transactions for the selected period.</td></tr>@endforelse</tbody></table></div></div></div>
@if($scope==='owner')
<div class="card"><div class="card-body"><h4>Electricity Bills (EKEDC &amp; Power) <small class="us-muted">Period total: <span data-us-bill-total>₦{{number_format($electricityBill,2)}}</span></small></h4>
<form id="us-electricity-bill-form" method="POST" action="{{route('admin.utility-stats.electricity-bill')}}">@csrf<input type="hidden" name="report_start_date" value="{{$start}}"><input type="hidden" name="report_end_date" value="{{$end}}"><div class="us-flex">
<div class="us-field"><label>Bill date *</label><input type="date" name="bill_date" class="form-control" required></div>
<div class="us-field"><label>Bill amount (₦) *</label><input type="number" name="amount" min="0" step="0.01" class="form-control" required></div>
<div class="us-field"><label>Description</label><input name="description" maxlength="255" class="form-control" placeholder="EKEDC electricity bill"></div>
<button class="btn btn-primary" type="submit">Save Electricity Bill</button></div><p id="us-bill-message" role="status" aria-live="polite"></p></form>
<div class="us-table" style="margin-top:16px"><table class="table table-striped"><thead><tr><th>Date</th><th>Description</th><th>Amount (₦)</th><th>Actions</th></tr></thead><tbody id="us-bill-rows">
@forelse($billRows as $bill)<tr data-us-bill-id="{{$bill->id}}"><td>{{ \App\Support\AdminDate::date($bill->bill_date) }}</td><td>{{$bill->description}}</td><td>₦{{number_format($bill->amount,2)}}</td><td><form class="us-delete-bill-form" method="POST" action="{{route('admin.utility-stats.electricity-bill.delete',$bill->id)}}" style="display:inline">@csrf @method('DELETE')<input type="hidden" name="report_start_date" value="{{$start}}"><input type="hidden" name="report_end_date" value="{{$end}}"><button type="submit" class="btn btn-sm btn-danger">Delete</button></form></td></tr>
@empty<tr><td colspan="3">No electricity bills for this period</td><td>₦0.00</td></tr>@endforelse
</tbody></table></div></div></div>
<div class="card"><div class="card-body"><h4>Diesel Purchases <small class="us-muted">Period total: <span data-us-diesel-total>₦{{number_format($diesel,2)}}</span></small></h4>
<form data-us-diesel-form action="{{route('admin.utility-stats.diesel')}}" method="POST" enctype="multipart/form-data">@csrf
<input type="hidden" name="report_start_date" value="{{$start}}"><input type="hidden" name="report_end_date" value="{{$end}}">
<div class="us-flex"><div class="us-field"><label>Purchase date *</label><input class="form-control" type="date" name="purchase_date" required></div><div class="us-field"><label>Litres</label><input class="form-control" type="number" min="0" step="0.01" name="litres" placeholder="Litres"></div><div class="us-field"><label>Total cost ₦ *</label><input class="form-control" type="number" min="0" step="0.01" name="total_cost" required></div><div class="us-field"><label>Supplier</label><input class="form-control" name="supplier" maxlength="255"></div><div class="us-field"><label>Notes</label><input class="form-control" name="notes" maxlength="2000"></div></div>
<input class="us-receipt-input" type="file" name="receipts[]" accept=".pdf,.jpg,.jpeg,.png" id="us-receipt" multiple aria-labelledby="us-receipt-title" aria-describedby="us-receipt-help">
<label for="us-receipt" class="us-drop">
    <span class="us-receipt-copy">
        <strong id="us-receipt-title">Upload receipts</strong><br>
        <small id="us-receipt-help" class="us-muted">Click to browse or drop PDF, JPG or PNG files here (up to 10 files, 10 MB total).</small>
    </span>
</label>
<div data-us-receipt-list class="us-receipt-list" aria-live="polite"></div>
<button type="button" data-us-receipt-clear hidden>Clear receipts</button>
<button class="btn btn-primary" type="submit">Save Diesel Purchase</button><p data-us-diesel-status class="mt-2 mb-0" role="status" aria-live="polite"></p></form>
<div class="us-table" style="margin-top:18px"><table class="table table-striped"><thead><tr><th>Date</th><th>Litres</th><th>Cost (₦)</th><th>Supplier</th><th>Receipts</th></tr></thead><tbody data-us-diesel-rows>@forelse($dieselRows as $d)<tr data-date="{{$d->purchase_date}}" data-id="{{$d->id}}"><td>{{ \App\Support\AdminDate::date($d->purchase_date) }}</td><td>{{$d->litres}}</td><td>₦{{number_format($d->total_cost,2)}}</td><td>{{$d->supplier}}</td><td>@forelse($d->receipts as $receipt)<div><a href="{{$receipt['url']}}">{{$receipt['name']}}</a></div>@empty — @endforelse</td></tr>@empty<tr data-us-diesel-empty><td colspan="2" class="text-muted">No diesel purchases for this period</td><td><strong>₦0.00</strong></td><td colspan="2" class="text-muted">—</td></tr>@endforelse</tbody></table></div>
</div></div>
<div class="card"><div class="card-body"><h4>Miscellaneous Expenses <small class="us-muted">Period total: ₦{{number_format($misc,2)}}</small></h4><form method="POST" action="{{route('admin.utility-stats.miscellaneous')}}">@csrf<div class="us-field" style="max-width:250px;margin-bottom:15px"><label>General date for all entries *</label><input type="date" class="form-control" name="expense_date" required></div><div id="us-misc-items"><div class="us-misc-row"><div class="us-field"><label>Miscellaneous 1</label><input class="form-control" name="items[0][description]" placeholder="Description" required maxlength="255"></div><div class="us-field"><label>Category</label><select class="form-control" name="items[0][category]"><option value="other">Other miscellaneous</option><option value="generator_maintenance">Generator servicing &amp; maintenance</option><option value="repair_maintenance">Repair &amp; maintenance</option></select></div><div class="us-field us-amount"><label>Amount ₦ *</label><input class="form-control" type="number" name="items[0][amount]" min="0.01" step="0.01" required></div></div></div><div class="us-actions"><button type="button" class="btn btn-default" id="us-add-misc">+ Add another expense</button><button type="submit" class="btn btn-primary">Save Miscellaneous</button></div></form>
<div class="us-table" style="margin-top:18px"><table class="table table-striped"><thead><tr><th>Date</th><th>Description</th><th>Category</th><th>Amount (₦)</th></tr></thead><tbody>@forelse($miscRows as $m)<tr><td>{{ \App\Support\AdminDate::date($m->expense_date) }}</td><td>{{$m->description}}</td><td>{{ucwords(str_replace("_"," ",$m->category))}}</td><td>₦{{number_format($m->amount,2)}}</td></tr>@empty<tr><td class="text-muted">—</td><td class="text-muted">No miscellaneous expenses for this period</td><td>—</td><td><strong>₦0.00</strong></td></tr>@endforelse</tbody></table></div>
</div></div>
<div class="card"><div class="card-body"><h4>Owner's expenditure summary</h4><p>Electricity bill: <b data-us-bill-total>₦{{number_format($electricityBill,2)}}</b> &nbsp; Diesel: <b data-us-diesel-total>₦{{number_format($diesel,2)}}</b> &nbsp; Miscellaneous: <b>₦{{number_format($misc,2)}}</b></p><h4>Total power expenditure: <span data-us-diesel-expenditure>₦{{number_format($totalPowerExpenditure,2)}}</span></h4></div></div>
@endif
<div class="card" id="electricity-transactions"><div class="card-body"><h4>Electricity Transactions</h4><div class="us-table"><table class="table table-striped table-hover" style="white-space:nowrap"><thead><tr><th>Account</th><th>Meter</th><th>Apartment / Unit</th><th>Amount (₦)</th><th>Cost (₦)</th><th>Date</th><th>Tariff</th><th>kWh</th><th>Payment Ref</th><th>Token</th><th>Details</th></tr></thead><tbody>@forelse($transactions as $r)<tr><td>{{$r->account}}</td><td>{{$r->meter_number}}</td><td><b>{{\App\Support\UtilityStats::display($r->external_label ?: $r->account)}}</b></td><td>₦{{number_format($r->amount,2)}}</td><td>₦{{number_format($r->cost,2)}}</td><td>{{ \App\Support\AdminDate::timestamp($r->token_date) }}</td><td>{{$r->tariff}}</td><td>{{$r->kwh}}</td><td>{{$r->payment_ref}}</td><td>{{$r->token}}</td><td><details><summary>View More</summary><pre style="max-width:450px;white-space:pre-wrap">{{json_encode(json_decode($r->raw_fields,true),JSON_PRETTY_PRINT)}}</pre></details></td></tr>@empty<tr><td colspan="11">No transactions for the selected date range.</td></tr>@endforelse</tbody></table></div><div style="margin-top:14px">{{ $transactions->fragment('electricity-transactions')->links() }}</div></div></div>
<div class="card" hidden style="display:none!important" aria-hidden="true"><div class="card-body"><h4>Internal Apartment Mapping</h4><div class="us-table"><table class="table table-striped"><thead><tr><th>Vendor account</th><th>Internal code</th><th>Apartment</th></tr></thead><tbody>@foreach(\App\Support\UtilityStats::UNITS as $account=>$info)<tr><td>{{$account}}</td><td>{{$info[0]}}</td><td>{{$info[1]}}</td></tr>@endforeach</tbody></table></div><p class="us-muted">Boutique and restaurant meters remain separate. Existing vendor account identifiers are preserved.</p></div></div>
</div>
<script>
(function(){
var month=document.getElementById('us-month'),from=document.getElementById('us-from'),to=document.getElementById('us-to'),scope=document.getElementById('us-scope'),unitWrap=document.getElementById('us-unit-wrap'),unit=document.getElementById('us-unit');
month.addEventListener('change',function(){if(!/^\d{4}-\d{2}$/.test(month.value))return;var a=month.value.split('-'),last=new Date(Number(a[0]),Number(a[1]),0).getDate();from.value=month.value+'-01';to.value=month.value+'-'+String(last).padStart(2,'0');});
function toggle(){unitWrap.style.display=scope.value==='apartment'?'':'none';unit.required=scope.value==='apartment';}scope.addEventListener('change',toggle);toggle();
function exportUrl(base){var p=new URLSearchParams(new FormData(document.getElementById('us-filter')));return base.split('?')[0]+'?'+p.toString();}
var csvLink=document.getElementById('us-csv');csvLink.addEventListener('click',function(){csvLink.href=exportUrl(csvLink.href);});
document.getElementById('us-pdf').addEventListener('click',function(){
 var f=document.getElementById('us-filter'),data=new FormData(f);
 var form=document.createElement('form');form.method='POST';form.action=@json(route('admin.utility-stats.reports.store'));
 var token=document.createElement('input');token.type='hidden';token.name='_token';token.value=@json(csrf_token());form.appendChild(token);
 data.forEach(function(value,key){var field=document.createElement('input');field.type='hidden';field.name=key;field.value=value;form.appendChild(field);});
 document.body.appendChild(form);form.submit();
});
document.getElementById('us-refresh').addEventListener('submit',function(){var b=this.querySelector('button');b.disabled=true;b.textContent='Refreshing…';});
var billForm=document.getElementById('us-electricity-bill-form');
if(billForm){billForm.addEventListener('submit',async function(e){
 e.preventDefault();if(!billForm.reportValidity())return;
 var button=billForm.querySelector('button[type="submit"]'),message=document.getElementById('us-bill-message');
 button.disabled=true;message.textContent='Saving electricity bill…';
 try{
  var response=await fetch(billForm.action,{method:'POST',body:new FormData(billForm),headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});
  var data=await response.json();
  if(!response.ok)throw new Error(data.message || (data.errors ? Object.values(data.errors).flat().join(' ') : 'Unable to save electricity bill.'));
  message.textContent=data.message || 'Electricity bill saved.';
  var format=function(v){return '₦'+Number(v||0).toLocaleString('en-NG',{minimumFractionDigits:2,maximumFractionDigits:2});};
  document.querySelectorAll('[data-us-bill-total]').forEach(function(el){el.textContent=format(data.totals.bill);});
  document.querySelectorAll('[data-us-diesel-expenditure]').forEach(function(el){el.textContent=format(data.totals.expenditure);});
  document.querySelectorAll('[data-us-diesel-balance]').forEach(function(el){var v=Number(data.totals.balance);el.textContent=(v<0?'−':'')+format(Math.abs(v))+' '+(v<0?'(Negative)':v>0?'(Positive)':'(Zero)');el.style.color=v<0?'#c0392b':'#1e824c';});
  var tbody=document.getElementById('us-bill-rows');if(tbody && data.in_period){
   var row=document.createElement('tr');row.dataset.usBillId=data.bill.id;[data.bill.display_date || data.bill.bill_date,data.bill.description||'',format(data.bill.amount)].forEach(function(value){var cell=document.createElement('td');cell.textContent=value;row.appendChild(cell);});var actionCell=document.createElement('td'),deleteForm=document.createElement('form'),deleteButton=document.createElement('button');deleteForm.method='POST';deleteForm.action=data.bill.delete_url;deleteForm.className='us-delete-bill-form';deleteForm.style.display='inline';[['name','_token','value',@json(csrf_token())],['name','_method','value','DELETE'],['name','report_start_date','value',@json($start)],['name','report_end_date','value',@json($end)]].forEach(function(spec){var input=document.createElement('input');input.type='hidden';input.name=spec[1];input.value=spec[3];deleteForm.appendChild(input);});deleteButton.type='submit';deleteButton.className='btn btn-sm btn-danger';deleteButton.textContent='Delete';deleteForm.appendChild(deleteButton);actionCell.appendChild(deleteForm);row.appendChild(actionCell);
   var empty=tbody.querySelector('tr td[colspan]');if(empty)empty.closest('tr').remove();tbody.prepend(row);
  }
  if(!data.in_period)message.textContent+=' The bill date is outside the selected report period.';
  billForm.reset();
 }catch(err){message.textContent=err.message||'Could not save electricity bill.';}
 finally{button.disabled=false;}
});}
var container=document.getElementById('us-misc-items'),add=document.getElementById('us-add-misc');if(add){add.addEventListener('click',function(){var i=container.children.length;if(i>=100)return;var row=document.createElement('div');row.className='us-misc-row';row.innerHTML='<div class="us-field"><label>Miscellaneous '+(i+1)+'</label><input class="form-control" name="items['+i+'][description]" placeholder="Description" required maxlength="255"></div><div class="us-field"><label>Category</label><select class="form-control" name="items['+i+'][category]"><option value="other">Other miscellaneous</option><option value="generator_maintenance">Generator servicing &amp; maintenance</option><option value="repair_maintenance">Repair &amp; maintenance</option></select></div><div class="us-field us-amount"><label>Amount ₦ *</label><input class="form-control" type="number" name="items['+i+'][amount]" min="0.01" step="0.01" required></div><button type="button" class="btn btn-default us-remove-misc">Remove</button>';container.appendChild(row);});container.addEventListener('click',function(e){if(!e.target.classList.contains('us-remove-misc'))return;e.target.closest('.us-misc-row').remove();Array.prototype.forEach.call(container.children,function(row,i){row.querySelector('label').textContent='Miscellaneous '+(i+1);row.querySelector('[name$="[description]"]').name='items['+i+'][description]';row.querySelector('[name$="[amount]"]').name='items['+i+'][amount]';row.querySelector('[name$="[category]"]').name='items['+i+'][category]';});});}
})();
</script>
<script defer src="{{ asset('js/admin/avm-diesel.js') }}?v=4"></script>
<script>
(function () {
  document.addEventListener('submit', async function (event) {
    var form = event.target;
    if (!form.matches || !form.matches('.us-delete-bill-form')) return;
    if (!window.confirm('Delete this electricity bill? This action cannot be undone.')) {
      event.preventDefault(); return;
    }
    event.preventDefault();
    var button = form.querySelector('button[type="submit"]');
    var message = document.getElementById('us-bill-message');
    button.disabled = true;
    if (message) message.textContent = 'Deleting electricity bill…';
    try {
      // Laravel method spoofing works with POST even when a proxy rejects DELETE requests.
      var response = await fetch(form.action, {
        method: 'POST', body: new FormData(form), credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      });
      var contentType = response.headers.get('content-type') || '';
      var data = contentType.includes('application/json') ? await response.json() : null;
      if (!response.ok || !data || !data.totals) {
        var detail = data && (data.message || (data.errors && Object.values(data.errors).flat().join(' ')));
        throw new Error(detail || ('Delete failed (HTTP ' + response.status + '). Check the Laravel route and server logs.'));
      }
      var row = form.closest('tr');
      var tbody = document.getElementById('us-bill-rows');
      if (row) row.remove();
      if (tbody && !tbody.querySelector('tr')) {
        var empty = document.createElement('tr');
        empty.innerHTML = '<td colspan="4">No electricity bills for this period</td>';
        tbody.appendChild(empty);
      }
      var money = function (value) { return '₦' + Number(value || 0).toLocaleString('en-NG', {minimumFractionDigits:2, maximumFractionDigits:2}); };
      document.querySelectorAll('[data-us-bill-total]').forEach(function (el) { el.textContent = money(data.totals.bill); });
      document.querySelectorAll('[data-us-diesel-expenditure]').forEach(function (el) { el.textContent = money(data.totals.expenditure); });
      document.querySelectorAll('[data-us-diesel-balance]').forEach(function (el) {
        var balance = Number(data.totals.balance);
        el.textContent = (balance < 0 ? '−' : '') + money(Math.abs(balance)) + ' ' + (balance < 0 ? '(Negative)' : balance > 0 ? '(Positive)' : '(Zero)');
        el.style.color = balance < 0 ? '#c0392b' : '#1e824c';
      });
      if (message) message.textContent = data.message || 'Electricity bill deleted.';
    } catch (error) {
      if (message) message.textContent = error.message || 'Unable to delete electricity bill.';
      button.disabled = false;
    }
  }, true);
})();
</script>
@endsection
