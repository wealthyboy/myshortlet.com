@extends('admin.layouts.app')
@section('content')
<style>
.utility-stats{padding:24px 28px 44px}.utility-stats .card{background:#fff;border:1px solid #e4e8ed;border-radius:10px;margin-bottom:20px;box-shadow:0 2px 8px rgba(0,0,0,.03)}.utility-stats .card-body{padding:24px!important}.utility-stats .us-flex{display:flex;flex-wrap:wrap;gap:12px;align-items:end}.utility-stats label{font-weight:600;display:block;margin:0}.utility-stats .form-control{height:40px;border-radius:5px;padding:8px 10px}.utility-stats .us-field{min-width:155px;flex:1}.utility-stats .us-field label{margin-bottom:5px}.utility-stats .btn{min-height:39px;padding:9px 16px;font-weight:600;border-radius:5px}.utility-stats .us-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.utility-stats .us-stat{padding:20px;border:1px solid #e4e8ed;border-radius:9px;background:#fff}.utility-stats .us-stat strong{font-size:25px;display:block;margin-top:8px}.utility-stats .us-table{overflow-x:auto}.utility-stats .table th,.utility-stats .table td{padding:11px 13px!important;vertical-align:middle}.utility-stats .table th{background:#f3f5f8}.utility-stats h4{font-weight:700;margin:0 0 17px}.utility-stats .us-drop{border:2px dashed #bfc8d4;border-radius:8px;padding:18px;background:#fafbfc}.utility-stats .us-muted{color:#677381}.utility-stats .us-actions{display:flex;flex-wrap:wrap;gap:9px}.utility-stats .us-misc-row{display:flex;gap:10px;align-items:end;margin-bottom:10px}.utility-stats .us-misc-row .us-field{flex:1}.utility-stats .us-misc-row .us-amount{max-width:220px}@media(max-width:850px){.utility-stats{padding:14px}.utility-stats .us-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.utility-stats .us-misc-row{flex-wrap:wrap}}@media(max-width:450px){.utility-stats .us-stats{grid-template-columns:1fr}}
</style>
<div class="container-fluid utility-stats">
<h3 style="font-weight:700;margin:0 0 5px">Create Service Charge Report</h3>
<div class="us-actions"><a class="btn btn-default" href="{{route('admin.service-charge.index')}}">← Back to Reports Index</a>@include('admin.service-charge.refresh')</div>
@include('admin.service-charge.status')
<div class="card"><div class="card-body"><form method="GET" action="{{route('admin.service-charge.create')}}" class="us-flex">
<div class="us-field"><label for="sc-start">Start date</label><input id="sc-start" class="form-control" type="date" name="start_date" required value="{{$start}}"></div>
<div class="us-field"><label for="sc-end">End date</label><input id="sc-end" class="form-control" type="date" name="end_date" required value="{{$end}}"></div>
<div class="us-field"><label for="sc-scope">Report type</label><select id="sc-scope" class="form-control" name="scope"><option value="all_apartments" {{$scope==='all_apartments'?'selected':''}}>All Apartments</option><option value="apartment" {{$scope==='apartment'?'selected':''}}>Individual Apartment</option></select></div>
<div class="us-field"><label for="sc-unit">Apartment (individual reports)</label><select id="sc-unit" class="form-control" name="unit"><option value="">Select apartment</option>@foreach(\App\Support\UtilityStats::UNITS as $key=>$label)<option value="{{$key}}" {{$unit===$key?'selected':''}}>{{\App\Support\UtilityStats::display($key)}}</option>@endforeach</select></div>
<button class="btn btn-primary" type="submit">Apply Filters</button>
<button class="btn btn-default" type="submit" formmethod="post" formaction="{{route('admin.service-charge.reports.store')}}" form="sc-generate">Generate Report</button></form>
<form id="sc-generate" method="POST" action="{{route('admin.service-charge.reports.store')}}">@csrf
<input type="hidden" name="start_date" value="{{$start}}"><input type="hidden" name="end_date" value="{{$end}}"><input type="hidden" name="scope" value="{{$scope}}"><input type="hidden" name="unit" value="{{$unit}}">
</form></div></div>
@if($scope === 'apartment')
    @include('admin.apartment-expenses.form')
@else
    <section class="card" id="apartment-expenses">
        <div class="card-body">
            <h4>Miscellaneous expenses</h4>
            <p class="us-muted">Choose an apartment to add or view its expenses for {{ $start }} to {{ $end }}.</p>
            <form method="GET" action="{{ route('admin.service-charge.create') }}#apartment-expenses" class="us-flex">
                <input type="hidden" name="start_date" value="{{ $start }}">
                <input type="hidden" name="end_date" value="{{ $end }}">
                <input type="hidden" name="scope" value="apartment">
                <div class="us-field">
                    <label for="sc-expense-unit">Apartment</label>
                    <select id="sc-expense-unit" class="form-control" name="unit" required>
                        <option value="">Select apartment</option>
                        @foreach(\App\Support\UtilityStats::UNITS as $key => $label)
                            <option value="{{ $key }}">{{ \App\Support\UtilityStats::display($key) }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-primary" type="submit">Open Miscellaneous Expenses</button>
            </form>
        </div>
    </section>
@endif
<div class="us-stats" style="margin-bottom:20px"><div class="us-stat">Transactions<strong>{{number_format($summary['count'])}}</strong></div><div class="us-stat">Total Billed<strong>₦{{number_format($summary['billed'],2)}}</strong></div><div class="us-stat">Payments Received<strong>₦{{number_format($summary['paid'],2)}}</strong></div><div class="us-stat">Balance<strong class="{{$summary['balance'] > 0 ? 'text-danger' : ($summary['balance'] < 0 ? 'text-success' : '')}}">₦{{number_format($summary['balance'],2)}}</strong></div></div>
<p class="us-muted">Balance includes all synced service charge charges and payments, regardless of the selected dates. Positive amounts are owed; negative amounts are credit. Billed, paid and detailed transactions cover the selected period.</p>
@if($scope === 'all_apartments')
<div class="card"><div class="card-body"><h4>By apartment</h4><div class="us-table"><table class="table table-striped"><thead><tr><th>Apartment / account</th><th>Transactions</th><th>Total Billed</th><th>Payments Received</th><th>Balance</th></tr></thead>
<tbody>@forelse($breakdown as $row)
<tr><td>{{\App\Support\UtilityStats::display($row->apartment_key)}}</td><td>{{$row->transaction_count}}</td><td>₦{{number_format($row->billed,2)}}</td><td>₦{{number_format($row->paid,2)}}</td><td>₦{{number_format($row->balance,2)}}</td></tr>
@empty<tr><td colspan="5">No transactions for the selected period.</td></tr>@endforelse</tbody></table></div></div></div>
@endif
<div class="card"><div class="card-body"><h4>Detailed transactions</h4><div class="us-table">@include('admin.service-charge.transaction-table')</div>{{$rows->links()}}</div></div>
</div>
@endsection
