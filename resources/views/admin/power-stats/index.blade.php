@extends('admin.layouts.app')
@section('content')
<style>
.utility-stats{padding:24px 28px 44px}.utility-stats .card{background:#fff;border:1px solid #e4e8ed;border-radius:10px;margin-bottom:20px;box-shadow:0 2px 8px rgba(0,0,0,.03)}.utility-stats .card-body{padding:24px!important}.utility-stats .us-flex{display:flex;flex-wrap:wrap;gap:12px;align-items:end}.utility-stats label{font-weight:600;display:block;margin:0}.utility-stats .form-control{height:40px;border-radius:5px;padding:8px 10px}.utility-stats .us-field{min-width:155px;flex:1}.utility-stats .us-field label{margin-bottom:5px}.utility-stats .btn{min-height:39px;padding:9px 16px;font-weight:600;border-radius:5px}.utility-stats .us-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.utility-stats .us-stat{padding:20px;border:1px solid #e4e8ed;border-radius:9px;background:#fff}.utility-stats .us-stat strong{font-size:25px;display:block;margin-top:8px}.utility-stats .us-table{overflow-x:auto}.utility-stats .table th,.utility-stats .table td{padding:11px 13px!important;vertical-align:middle}.utility-stats .table th{background:#f3f5f8}.utility-stats h4{font-weight:700;margin:0 0 17px}.utility-stats .us-drop{border:2px dashed #bfc8d4;border-radius:8px;padding:18px;background:#fafbfc}.utility-stats .us-muted{color:#677381}.utility-stats .us-actions{display:flex;flex-wrap:wrap;gap:9px}@media(max-width:850px){.utility-stats{padding:14px}.utility-stats .us-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:450px){.utility-stats .us-stats{grid-template-columns:1fr}}
.utility-stats .us-receipt-input{position:absolute;width:1px;height:1px;padding:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
.utility-stats .us-drop{display:block;margin:14px 0;cursor:pointer}
.utility-stats .us-drop:hover,.utility-stats .us-drop.is-dragging{border-color:#557aab;background:#edf5ff}
.utility-stats .us-receipt-input:focus-visible + .us-drop{outline:2px solid #32629b;outline-offset:3px}
.utility-stats .us-receipt-list{display:flex;flex-wrap:wrap;gap:10px;list-style:none;padding:0;max-width:420px;overflow-wrap:anywhere}
.utility-stats .us-receipt-list li{max-width:140px}
.utility-stats .us-receipt-list .text-danger{max-width:none;flex-basis:100%}
.utility-stats .us-receipt-thumb{display:block;width:76px;height:76px;margin:0 0 4px;padding:0;overflow:hidden;border:1px solid #d6dce3;border-radius:8px;background:#f3f5f8;cursor:zoom-in}
.utility-stats .us-receipt-thumb img{display:block;width:100%;height:100%;object-fit:contain}
.utility-stats .us-receipt-thumb:focus-visible{outline:2px solid #32629b;outline-offset:2px}
.utility-stats .us-receipt-dialog h4{overflow-wrap:anywhere;min-width:0}
.utility-stats .us-receipt-image{display:block;max-width:100%;max-height:72vh;object-fit:contain;margin:10px auto}
.utility-stats .us-misc-date{max-width:250px;margin-bottom:16px}
.utility-stats .us-misc-item{padding:14px 0;border-top:1px solid #e4e8ed}
.utility-stats .us-misc-item .us-amount{max-width:220px}
.utility-stats .us-expense-table{margin-top:18px}
.utility-stats [data-us-delete] .btn{border-radius:999px}
.utility-stats .us-attach-existing{min-width:140px;margin-top:6px;overflow-wrap:anywhere}
.utility-stats .us-attach-existing .us-drop{padding:10px}
.utility-stats .us-edit-entry{min-width:175px;max-width:290px;margin:6px 0}
.utility-stats .us-edit-entry label{margin:6px 0}
.utility-stats .us-edit-report-actions{margin:10px 0 20px}
.utility-stats .us-preview-dialog{width:calc(100% - 28px);max-width:1050px;max-height:calc(100% - 28px);padding:clamp(14px, 3vw, 24px);border:1px solid #d6dce3;border-radius:12px;background:#fff;box-shadow:0 16px 48px rgba(20,29,42,.22)}
.utility-stats .us-preview-dialog::backdrop{background:rgba(20,29,42,.5)}
.utility-stats .us-preview-header{display:flex;align-items:center;justify-content:space-between;gap:12px}
.utility-stats .us-preview-header h4{margin:0}
.utility-stats .us-preview-dialog iframe{width:100%;height:min(62vh, 700px);border:1px solid #d6dce3;margin-bottom:12px}
.utility-stats [hidden]{display:none!important}
.utility-stats #electricity-transactions,.utility-stats #apartments-with-purchases{scroll-margin-top:20px}
</style>
<div class="container-fluid utility-stats" data-report-start="{{ $start }}" data-report-end="{{ $end }}" data-report-draft="{{ $isDraft ? '1' : '0' }}" @if($editReport) data-edit-report @endif>
@php($statisticsPage = request()->routeIs('admin.utility-stats.statistics'))
<h3 style="font-weight:700;margin:0 0 5px">{{ $editReport ? 'Edit Utility Report' : ($statisticsPage ? 'Electricity Details' : 'Create Utility Report') }}</h3><p><a href="{{ route('admin.utility-stats.index', ['month' => $month]) }}" class="btn btn-default">← Electricity Stats</a></p>
@if($editReport)
    <p><strong>{{ $editReport->title }}</strong> · {{ \App\Support\AdminDate::range($start, $end) }}</p>
    <p class="us-muted">Edit a saved entry below. Use Save &amp; Regenerate PDF to include any newly added entries and receipts.</p>
@else
    <p class="us-muted">Electricity purchases and owner operating expenses. {{number_format($allCount)}} transactions stored across all dates.</p>
@endif
@if($isDraft)
    <p>Only entries awaiting a report appear below.
        <a href="{{ route('admin.utility-stats.statistics', ['month' => $month, 'start_date' => $start, 'end_date' => $end, 'scope' => $scope, 'unit' => $unit]) }}">View expense history</a>
    </p>
@endif
@if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{implode(' ', $errors->all())}}</div>@endif
@if($editReport)
    <div class="us-actions us-edit-report-actions">
        <form method="POST" action="{{ route('admin.utility-stats.reports.update', $editReport->id) }}" data-us-once data-us-report-save>
            @csrf @method('PATCH')
            <input type="hidden" name="version" value="{{ $reportVersion }}">
            <button class="btn btn-primary" type="submit">Save &amp; Regenerate PDF</button>
        </form>
        <a class="btn btn-info" href="{{ route('admin.utility-stats.reports.download', $editReport->id) }}">Download PDF</a>
    </div>
@endif
@if($scope === 'apartment')
    @include('admin.apartment-expenses.form')
@endif
<div class="us-stats" style="margin-bottom:20px"><div class="us-stat">Transactions<strong>{{number_format($summary->transactions)}}</strong></div><div class="us-stat">Electricity amount (₦)<strong>₦{{number_format($summary->amount,2)}}</strong></div><div class="us-stat">Electricity cost (₦)<strong>₦{{number_format($summary->cost,2)}}</strong></div><div class="us-stat">kWh<strong>{{number_format($summary->kwh,2)}}</strong></div></div>
@if($scope === 'all_apartments')
<section class="card" id="apartments-with-purchases" aria-labelledby="apartments-with-purchases-heading">
    <div class="card-body">
        <h4 id="apartments-with-purchases-heading">Apartments that vended electricity</h4>
        <p class="us-muted">{{ \App\Support\AdminDate::range($start, $end) }} · {{ number_format($apartmentsVended->count()) }} {{ \Illuminate\Support\Str::plural('apartment', $apartmentsVended->count()) }}</p>
        @include('admin.power-stats.apartment-table')
    </div>
</section>
@endif
@if($scope === 'owner')
    @include('admin.power-stats.estimated-revenue')
    @include('admin.power-stats.owner-expenses')
@elseif($scope === 'apartment' || $scope === 'all_apartments')
    @include('admin.power-stats.estimated-revenue-summary')
@endif
@if($editReport)
    <section class="card" id="electricity-transactions"><div class="card-body">
        <h4>Electricity Transactions</h4>
        @include('admin.power-stats.transaction-table')
    </div></section>
@else
<section class="card" aria-labelledby="us-report-filters"><div class="card-body">
<h4 id="us-report-filters">Report filters</h4>
<form id="us-filter" method="GET" action="{{route($statisticsPage ? 'admin.utility-stats.statistics' : 'admin.utility-stats.create')}}" class="us-flex">
<div class="us-field"><label>Month</label><input class="form-control" type="month" name="month" id="us-month" value="{{$month}}"></div>
<div class="us-field"><label>From</label><input class="form-control" type="date" name="start_date" id="us-from" value="{{$start}}" required></div>
<div class="us-field"><label>To</label><input class="form-control" type="date" name="end_date" id="us-to" value="{{$end}}" required></div>
<div class="us-field"><label>Report type</label><select class="form-control" name="scope" id="us-scope"><option value="owner" {{$scope==='owner'?'selected':''}}>Owner's Report</option><option value="all_apartments" {{$scope==='all_apartments'?'selected':''}}>All Apartments</option><option value="apartment" {{$scope==='apartment'?'selected':''}}>Individual Apartment</option></select></div>
<div class="us-field" id="us-unit-wrap" @if($scope !== 'apartment') hidden @endif><label>Apartment</label><select class="form-control" name="unit" id="us-unit"><option value="">Select apartment</option>@foreach(\App\Support\UtilityStats::UNITS as $key=>$value)<option value="{{$key}}" {{\App\Support\UtilityStats::normalized($unit)===$key?'selected':''}}>{{$value[0]}} — {{$value[1]}}</option>@endforeach</select></div>
<button type="submit" class="btn btn-default">Apply Filters</button>

</form>
<div class="us-actions" style="margin-top:15px">
<button id="us-preview-report" class="btn btn-primary" type="button">Preview Report</button>
<form action="{{route('admin.utility-stats.refresh')}}" method="POST" id="us-refresh">@csrf<button class="btn btn-warning" type="submit">Refresh All Transactions</button></form>
</div><p class="us-muted" style="margin:13px 0 0"><small>Last portal sync: {{$sync ? $sync->status.' — '.\App\Support\AdminDate::timestamp($sync->started_at).' — '.$sync->message : 'Not run'}}.</small></p>
</div></section>
<dialog id="us-preview-dialog" class="us-preview-dialog" aria-labelledby="us-preview-title"
        data-preview-url="{{ route('admin.utility-stats.reports.preview') }}">
    <div class="us-preview-header">
        <h4 id="us-preview-title">Report Preview</h4>
        <form method="dialog"><button type="submit" class="btn btn-default" autofocus>Close</button></form>
    </div>
    <p id="us-preview-status" role="status"></p>
    <iframe id="us-preview-frame" title="Utility report PDF" hidden></iframe>
    <div class="us-actions">
        <a id="us-open-preview" class="btn btn-default" target="_blank" rel="noopener" hidden>Open PDF in a new tab</a>
        <form id="us-save-report" method="POST" action="{{ route('admin.utility-stats.reports.store') }}" hidden>
            @csrf
            <div data-us-preview-fields></div>
            <button type="submit" class="btn btn-primary">Generate &amp; Save PDF</button>
        </form>
    </div>
</dialog>
@endif
@if($scope === 'owner' || $editReport)
    <dialog id="us-receipt-dialog" class="us-preview-dialog us-receipt-dialog" aria-labelledby="us-receipt-title">
        <div class="us-preview-header">
            <h4 id="us-receipt-title">Receipt preview</h4>
            <form method="dialog"><button type="submit" class="btn btn-default" autofocus>Close</button></form>
        </div>
        <p id="us-receipt-status" role="status" hidden></p>
        <img id="us-receipt-image" class="us-receipt-image" alt="" hidden>
        <a id="us-open-receipt" class="btn btn-default" target="_blank" rel="noopener" hidden>Open full size</a>
    </dialog>
@endif
</div>
@unless($editReport)
<script defer src="{{ asset('js/admin/avm-utility-report.js') }}?v=202612150001"></script>
@endunless
@if($scope === 'owner' || ($editReport && $scope !== 'apartment'))
    <script defer src="{{ asset('js/admin/avm-grouped-numbers.js') }}?v=1"></script>
@endif
@if($scope === 'owner' || $editReport)
    <script defer src="{{ asset('js/admin/avm-utility-expenses.js') }}?v=4"></script>
@endif
@endsection
