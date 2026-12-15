@extends('admin.layouts.app')
@section('content')
@include('admin.power-stats.balance-colors')
<style>
.ur-index{padding:24px 28px 45px}.ur-index .ur-panel{background:white;border:1px solid #e4e8ed;border-radius:10px;padding:23px;margin-bottom:18px}.ur-index .ur-top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.ur-index .ur-muted{color:#657080}.ur-index .ur-filters{display:flex;flex-wrap:wrap;gap:10px;align-items:end}.ur-index .ur-filters>div{flex:1;min-width:145px}.ur-index label{display:block;font-weight:600;margin-bottom:5px}.ur-index .form-control{height:40px}.ur-index .table th,.ur-index .table td{padding:12px;vertical-align:middle}.ur-index .ur-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.ur-index .btn{font-weight:600}.ur-index .ur-scroll{width:100%;max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}.ur-index .ur-report-table{width:100%;min-width:1120px;border-collapse:collapse}.ur-index .ur-report-table thead th{font-size:12px!important;font-weight:800!important;letter-spacing:.025em;line-height:1.3;white-space:nowrap;color:#303b49;padding:11px 10px!important}.ur-index .ur-report-table tbody td{font-size:13px;padding:11px 10px!important}.ur-index .ur-report-table .ur-money{white-space:nowrap;font-variant-numeric:tabular-nums}.ur-index .ur-report-table .ur-period{white-space:nowrap}.ur-index .ur-report-table .ur-actions{flex-wrap:nowrap;white-space:nowrap}.ur-index .ur-report-table .ur-actions .btn{font-size:11px;padding:7px 10px}.ur-index .ur-scroll:focus-visible{outline:2px solid #2486ba;outline-offset:2px}@media(max-width:900px){.ur-index{padding:14px}.ur-index .ur-cards{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:520px){.ur-index .ur-cards{grid-template-columns:1fr}.ur-index .ur-panel{padding:14px}.ur-index .ur-report-table{min-width:1050px}.ur-index .ur-report-table thead th{font-size:11px!important}.ur-index .ur-report-table tbody td{font-size:12px}}
.ur-monthly-header{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}
.ur-monthly-picker{display:flex;align-items:end;gap:8px;flex-wrap:wrap}
.ur-monthly-picker label{margin:0 0 9px}
.ur-monthly-cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:20px}
.ur-monthly-card{display:flex;flex-direction:column;align-items:flex-start;border:1px solid #e2e6eb;border-radius:9px;padding:20px;min-width:0}
.ur-monthly-card h5{font-size:15px;font-weight:600;color:#4c5868;margin:0 0 9px}
.ur-monthly-card strong{font-size:clamp(22px,2vw,30px);line-height:1.2;overflow-wrap:anywhere;margin-bottom:14px}
.ur-monthly-card a{margin-top:auto;margin-bottom:0}
.ur-index .ur-report-table .ur-actions{flex-wrap:wrap;min-width:180px}
.ur-top > .ur-actions,.ur-yearly-picker{align-items:flex-end}
.ur-yearly-picker{display:flex;gap:8px;flex-wrap:wrap}
.ur-yearly-picker .form-control{min-width:135px}
@media(max-width:740px){.ur-monthly-cards{grid-template-columns:1fr}}
</style>
<div class="container-fluid ur-index">
 <div class="ur-top">
  <h3 style="font-weight:700;margin:0 0 12px">Electricity Stats</h3>
  <div class="ur-actions">
   <a href="{{ route('admin.utility-stats.create', ['month' => $month]) }}" class="btn btn-primary">+ Create Report</a>
   <form method="POST" action="{{ route('admin.utility-stats.yearly.store') }}" class="ur-yearly-picker" aria-label="Yearly report date range">
    @csrf
    <div>
     <label for="ur-yearly-from">From</label>
     <input id="ur-yearly-from" class="form-control" type="date" name="yearly_start_date" value="{{ old('yearly_start_date', $yearlyStart) }}" max="{{ $yearlyEnd }}" required>
    </div>
    <div>
     <label for="ur-yearly-to">To</label>
     <input id="ur-yearly-to" class="form-control" type="date" name="yearly_end_date" value="{{ old('yearly_end_date', $yearlyEnd) }}" max="{{ $yearlyEnd }}" required>
    </div>
    <button type="submit" class="btn btn-primary">Generate Yearly Report</button>
   </form>
   <form method="POST" action="{{ route('admin.utility-stats.refresh') }}">
    @csrf
    <button type="submit" class="btn btn-default">Refresh Transactions</button>
   </form>
  </div>
 </div>
 @if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
 @if($errors->any())<div class="alert alert-danger">{{$errors->first()}}</div>@endif
 <section class="ur-panel" aria-labelledby="electricity-month" style="margin-top:18px">
  <div class="ur-monthly-header">
   <div>
    <h4 id="electricity-month" style="font-weight:700;margin:0 0 7px">{{ \Carbon\Carbon::parse($start)->format('F Y') }}</h4>
    <p class="ur-muted" style="margin:0">{{ \App\Support\AdminDate::range($start, $end) }}</p>
   </div>
   <form method="GET" action="{{ route('admin.utility-stats.index') }}" class="ur-monthly-picker">
    <div>
     <label for="ur-summary-month">Month</label>
     <input id="ur-summary-month" class="form-control" type="month" name="month" value="{{ $month }}" required>
    </div>
    <button class="btn btn-primary" type="submit">View month</button>
   </form>
  </div>
  <div class="ur-monthly-cards">
   <article class="ur-monthly-card">
    <h5>Total electricity vended</h5>
    <strong>₦{{ number_format($monthly->amount, 2) }}</strong>
    <a href="{{ route('admin.utility-stats.details', ['metric' => 'vended', 'month' => $month]) }}" class="btn btn-default btn-sm" aria-label="View more details on total electricity vended">View more details</a>
   </article>
   <article class="ur-monthly-card">
    <h5>Total transactions</h5>
    <strong>{{ number_format($monthly->transactions) }}</strong>
    <a href="{{ route('admin.utility-stats.details', ['metric' => 'transactions', 'month' => $month]) }}" class="btn btn-default btn-sm" aria-label="View more details on electricity transactions">View more details</a>
   </article>
   <article class="ur-monthly-card">
    <h5>Apartments that vended electricity</h5>
    <strong>{{ number_format($apartmentCount) }}</strong>
    <a href="{{ route('admin.utility-stats.details', ['metric' => 'apartments', 'month' => $month]) }}" class="btn btn-default btn-sm" aria-label="View more details on apartments that vended electricity">View more details</a>
   </article>
  </div>
 </section>
 <div class="ur-panel">
  <form action="{{ route('admin.utility-stats.index') }}" method="GET" class="ur-filters">
   <input type="hidden" name="month" value="{{ $month }}">
   <div><label>Search</label><input class="form-control" name="q" value="{{request('q')}}" placeholder="Report or apartment"></div>
   <div><label>Report type</label><select class="form-control" name="scope"><option value="">All report types</option><option value="owner" {{request('scope')==='owner'?'selected':''}}>Owner's Report</option><option value="all_apartments" {{request('scope')==='all_apartments'?'selected':''}}>All Apartments</option><option value="apartment" {{request('scope')==='apartment'?'selected':''}}>Individual Apartment</option><option value="yearly" {{request('scope')==='yearly'?'selected':''}}>Yearly Electricity Report</option></select></div>
   <div><label>Period from</label><input class="form-control" type="date" name="start_date" value="{{request('start_date')}}"></div>
   <div><label>Period to</label><input class="form-control" type="date" name="end_date" value="{{request('end_date')}}"></div>
   <button type="submit" class="btn btn-primary">Apply Filters</button><a class="btn btn-default" href="{{ route('admin.utility-stats.index', ['month' => $month]) }}">Reset</a>
  </form>
 </div>
 <div class="ur-panel">
  <h4 style="font-weight:700;margin-top:0">Generated Reports</h4>
  <div class="ur-scroll" role="region" aria-label="Generated reports table, scroll horizontally to see all columns" tabindex="0"><table class="table table-striped ur-report-table">
   <thead><tr><th>Report</th><th>Reporting period</th><th>Transactions</th><th>Electricity revenue (₦)</th><th>Eko Power (₦)</th><th>Diesel (₦)</th><th>Expenses (₦)</th><th>Balance (₦)</th><th>Last generated</th><th>Actions</th></tr></thead>
   <tbody>
    @forelse($reports as $report)
     <tr><td>
       @if($report->scope === 'yearly')
         <strong><a href="{{ route('admin.utility-stats.yearly.show', $report->id) }}">{{ $report->title }}</a></strong>
         <div class="ur-muted">Facility summary</div>
       @else
         <strong>{{ $report->title }}</strong><div class="ur-muted">{{ str_replace('_', ' ', ucwords($report->scope, '_')) }}</div>
       @endif
     </td>
     <td class="ur-period">{{ \App\Support\AdminDate::range($report->start_date, $report->end_date) }}</td><td>{{number_format($report->transaction_count)}}</td>
     @php
        $yearlyTotals = $report->scope === 'yearly' ? json_decode($report->yearly_summary, true)['totals'] : null;
        $ekoPower = $report->bill_total ?? 0;
        $dieselCost = $report->diesel_total ?? 0;
        $expenses = round($ekoPower + $dieselCost + ($report->misc_total ?? 0), 2);
        $estimate = $yearlyTotals
            ? round($yearlyTotals['revenue'] - $report->electricity_vended, 2)
            : ($report->estimated_billing_total ?? $report->linked_estimated_billing_total ?? 0);
        $revenue = $yearlyTotals['revenue'] ?? round($report->electricity_vended + $estimate, 2);
        $balance = round($revenue - $expenses, 2);
     @endphp
     <td class="ur-money">
       ₦{{ number_format($revenue, 2) }}
       @if($estimate != 0)
         <div class="ur-muted">Includes ₦{{ number_format($estimate, 2) }} estimated</div>
       @endif
     </td>
     <td class="ur-money">₦{{ number_format($ekoPower, 2) }}</td>
     <td class="ur-money">₦{{ number_format($dieselCost, 2) }}</td>
     <td class="ur-money">₦{{number_format($expenses, 2)}}</td>
     <td class="ur-money {{ \App\Support\UtilityStats::balanceClass($balance) }}">₦{{number_format($balance, 2)}}</td>
     <td>{{ \App\Support\AdminDate::timestamp($report->updated_at ?? $report->created_at) }}</td>
     <td><div class="ur-actions">
      @if($report->scope !== 'yearly')
       @if($report->approved_at)
        <button type="button" class="btn btn-sm btn-default" disabled>Edit</button>
        <span class="utility-profit" title="Approved {{ \App\Support\AdminDate::timestamp($report->approved_at) }}">Approved</span>
       @else
       @php($version = hash('sha256', $report->file_path))
       <a class="btn btn-sm btn-default" href="{{ route('admin.utility-stats.reports.edit', $report->id) }}">Edit</a>
       <form method="POST" action="{{ route('admin.utility-stats.reports.update', $report->id) }}"
             onsubmit="const button = this.querySelector('button'); if (button.disabled) return false; button.disabled = true; button.textContent = 'Regenerating…';">
        @csrf @method('PATCH')
        <input type="hidden" name="version" value="{{ $version }}">
        <input type="hidden" name="from_report_list" value="1">
        <button type="submit" class="btn btn-sm btn-primary">Regenerate</button>
       </form>
       <form method="POST" action="{{ route('admin.utility-stats.reports.approve', $report->id) }}"
             onsubmit="return confirm('Approve this report and lock its PDF and totals?');">
        @csrf
        <input type="hidden" name="version" value="{{ $version }}">
        <button type="submit" class="btn btn-sm btn-success">Approve</button>
       </form>
       @endif
      @endif
      <a class="btn btn-sm btn-info" href="{{route('admin.utility-stats.reports.download',$report->id)}}">Download PDF</a>
      @unless($report->approved_at)
      <form method="POST" action="{{route('admin.utility-stats.reports.delete',$report->id)}}" data-confirm="Permanently delete this saved PDF? The source records and receipts will still be available in expense history." onsubmit="return confirm(this.dataset.confirm);">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-danger">Delete</button></form>
      @endunless
     </div></td></tr>
    @empty
     <tr><td colspan="10" class="text-center ur-muted" style="padding:30px">No reports found. Select <strong>Create Report</strong> to generate and save your first PDF.</td></tr>
    @endforelse
   </tbody>
  </table></div>
  {{$reports->links()}}
 </div>
</div>
@endsection
