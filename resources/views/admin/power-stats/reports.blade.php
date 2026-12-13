@extends('admin.layouts.app')
@section('content')
<style>
.ur-index{padding:24px 28px 45px}.ur-index .ur-panel{background:white;border:1px solid #e4e8ed;border-radius:10px;padding:23px;margin-bottom:18px}.ur-index .ur-top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.ur-index .ur-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:18px 0}.ur-index .ur-card{background:#fff;border:1px solid #e4e8ed;border-radius:9px;padding:18px}.ur-index .ur-card strong{font-size:25px;display:block;margin-top:7px}.ur-index .ur-muted{color:#657080}.ur-index .ur-filters{display:flex;flex-wrap:wrap;gap:10px;align-items:end}.ur-index .ur-filters>div{flex:1;min-width:145px}.ur-index label{display:block;font-weight:600;margin-bottom:5px}.ur-index .form-control{height:40px}.ur-index .table th,.ur-index .table td{padding:12px;vertical-align:middle}.ur-index .ur-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.ur-index .btn{font-weight:600}.ur-index .ur-scroll{width:100%;max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}.ur-index .ur-report-table{width:100%;min-width:1120px;border-collapse:collapse}.ur-index .ur-report-table thead th{font-size:12px!important;font-weight:800!important;letter-spacing:.025em;line-height:1.3;white-space:nowrap;color:#303b49;padding:11px 10px!important}.ur-index .ur-report-table tbody td{font-size:13px;padding:11px 10px!important}.ur-index .ur-report-table .ur-money{white-space:nowrap;font-variant-numeric:tabular-nums}.ur-index .ur-report-table .ur-period{white-space:nowrap}.ur-index .ur-report-table .ur-actions{flex-wrap:nowrap;white-space:nowrap}.ur-index .ur-report-table .ur-actions .btn{font-size:11px;padding:7px 10px}.ur-index .ur-scroll:focus-visible{outline:2px solid #2486ba;outline-offset:2px}@media(max-width:900px){.ur-index{padding:14px}.ur-index .ur-cards{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:520px){.ur-index .ur-cards{grid-template-columns:1fr}.ur-index .ur-panel{padding:14px}.ur-index .ur-report-table{min-width:1050px}.ur-index .ur-report-table thead th{font-size:11px!important}.ur-index .ur-report-table tbody td{font-size:12px}}
.ur-monthly-header{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}.ur-monthly-picker{display:flex;align-items:end;gap:8px;flex-wrap:wrap}.ur-monthly-picker label{margin:0 0 9px}.ur-monthly-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-top:20px}.ur-monthly-card{border:1px solid #e2e6eb;border-radius:9px;padding:20px;min-width:0}.ur-monthly-card span{display:block;color:#626c78;margin-bottom:9px}.ur-monthly-card strong{display:block;font-size:clamp(17px,1.8vw,26px);overflow-wrap:anywhere}.ur-monthly-footer{display:flex;gap:22px;flex-wrap:wrap;margin-top:17px}@media(max-width:900px){.ur-monthly-cards{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:520px){.ur-monthly-cards{grid-template-columns:1fr}}
</style>
<div class="container-fluid ur-index">
 <div class="ur-top">
  <div><h3 style="font-weight:700;margin:0 0 5px">Electricity Report</h3><p class="ur-muted">Saved electricity reports, statistics and downloads</p></div>
  <div class="ur-actions">
   <a href="{{route('admin.utility-stats.create')}}" class="btn btn-primary">+ Create Report</a>
   <a href="{{route('admin.utility-stats.create')}}" class="btn btn-default">Refresh Transactions</a>
  </div>
 </div>
 @if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
 @if($errors->any())<div class="alert alert-danger">{{$errors->first()}}</div>@endif
 <div class="ur-cards">
  <div class="ur-card"><span class="ur-muted">Saved reports</span><strong>{{number_format($stats->total ?? 0)}}</strong></div>
  <div class="ur-card"><span class="ur-muted">Owner's reports</span><strong>{{number_format($stats->owners ?? 0)}}</strong></div>
  <div class="ur-card"><span class="ur-muted">Individual apartments</span><strong>{{number_format($stats->apartments ?? 0)}}</strong></div>
  <div class="ur-card"><span class="ur-muted">All-apartment reports</span><strong>{{number_format($stats->all_apartments ?? 0)}}</strong></div>
 </div>
 <div class="ur-panel ur-monthly-summary">
  <div class="ur-monthly-header">
   <div><h4 style="font-weight:700;margin:0 0 7px">{{ \Carbon\Carbon::parse($start)->format('F Y') }} — Owner's Utility Summary</h4><p class="ur-muted" style="margin:0">{{ \App\Support\AdminDate::range($start, $end) }} · All figures follow the selected month.</p></div>
   <form method="GET" action="{{ route('admin.utility-stats.index') }}" class="ur-monthly-picker"><label for="ur-summary-month">Month</label><input id="ur-summary-month" class="form-control" type="month" name="month" value="{{ $month }}"><button class="btn btn-primary" type="submit">View Details</button></form>
  </div>
  <div class="ur-monthly-cards">
   <div class="ur-monthly-card"><span>Electricity vended</span><strong>₦{{ number_format($monthlyElectricity,2) }}</strong></div>
   <div class="ur-monthly-card"><span>Electricity bill (EKEDC &amp; Power)</span><strong>₦{{ number_format($monthlyBill,2) }}</strong></div>
   <div class="ur-monthly-card"><span>Diesel supplied</span><strong>₦{{ number_format($monthlyDiesel,2) }}</strong></div>
   <div class="ur-monthly-card"><span>Servicing, maintenance &amp; miscellaneous</span><strong>₦{{ number_format($monthlyMisc,2) }}</strong></div>
  </div>
  <div class="ur-monthly-footer"><span>Total expenses: <strong>₦{{ number_format($monthlyExpenses,2) }}</strong></span><span>Balance: <strong class="{{ $monthlyBalance >= 0 ? 'text-success' : 'text-danger' }}">₦{{ number_format($monthlyBalance,2) }}</strong></span></div>
 </div>
 <div class="ur-panel">
  <form action="{{route('admin.utility-stats.index')}}" method="GET" class="ur-filters">
   <div><label>Search</label><input class="form-control" name="q" value="{{request('q')}}" placeholder="Report or apartment"></div>
   <div><label>Report type</label><select class="form-control" name="scope"><option value="">All report types</option><option value="owner" {{request('scope')==='owner'?'selected':''}}>Owner's Report</option><option value="all_apartments" {{request('scope')==='all_apartments'?'selected':''}}>All Apartments</option><option value="apartment" {{request('scope')==='apartment'?'selected':''}}>Individual Apartment</option></select></div>
   <div><label>Period from</label><input class="form-control" type="date" name="start_date" value="{{request('start_date')}}"></div>
   <div><label>Period to</label><input class="form-control" type="date" name="end_date" value="{{request('end_date')}}"></div>
   <button type="submit" class="btn btn-primary">Apply Filters</button><a class="btn btn-default" href="{{route('admin.utility-stats.index')}}">Reset</a>
  </form>
 </div>
 <div class="ur-panel">
  <h4 style="font-weight:700;margin-top:0">Generated Reports</h4>
  <div class="ur-scroll" role="region" aria-label="Generated reports table, scroll horizontally to see all columns" tabindex="0"><table class="table table-striped ur-report-table">
   <thead><tr><th>Report</th><th>Reporting period</th><th>Transactions</th><th>Electricity vended</th><th>Expenses (₦)</th><th>Balance (₦)</th><th>Generated</th><th>Actions</th></tr></thead>
   <tbody>
    @forelse($reports as $report)
     <tr><td><strong>{{$report->title}}</strong><div class="ur-muted">{{str_replace('_',' ',ucwords($report->scope,'_'))}}</div></td>
     <td class="ur-period">{{ \App\Support\AdminDate::range($report->start_date, $report->end_date) }}</td><td>{{number_format($report->transaction_count)}}</td>
     <td class="ur-money">₦{{number_format($report->electricity_vended,2)}}</td>
     @php
        $expenses = round(($report->diesel_total ?? 0) + ($report->misc_total ?? 0) + ($report->bill_total ?? 0), 2);
        $balance = round($report->electricity_vended - $expenses, 2);
     @endphp
     <td class="ur-money">₦{{number_format($expenses, 2)}}</td>
     <td class="ur-money {{$balance > 0 ? 'text-success' : ($balance < 0 ? 'text-danger' : '')}}">₦{{number_format($balance, 2)}}</td>
     <td>{{ \App\Support\AdminDate::timestamp($report->created_at) }}</td>
     <td><div class="ur-actions">
      <a class="btn btn-sm btn-info" href="{{route('admin.utility-stats.reports.download',$report->id)}}">Download PDF</a>
      <form method="POST" action="{{route('admin.utility-stats.reports.delete',$report->id)}}" data-confirm="{{ $report->scope === 'owner' ? 'Permanently delete this saved report and all diesel purchases, receipts, and owner miscellaneous expenses in its date range? Future reports for these dates will no longer include them.' : ($report->scope === 'apartment' ? 'Permanently delete this report and all miscellaneous expenses for this apartment in its date range? Future reports for these dates will no longer include them.' : 'Permanently delete this saved report? Source records will remain.') }}" onsubmit="return confirm(this.dataset.confirm);">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-danger">Delete</button></form>
     </div></td></tr>
    @empty
     <tr><td colspan="8" class="text-center ur-muted" style="padding:30px">No reports found. Select <strong>Create Report</strong> to generate and save your first PDF.</td></tr>
    @endforelse
   </tbody>
  </table></div>
  {{$reports->links()}}
 </div>
</div>
@endsection
