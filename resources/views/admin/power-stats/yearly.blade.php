@extends('admin.layouts.app')

@section('content')
<style>
.yearly-report { padding: 24px clamp(14px, 3vw, 32px); }
.yearly-report .card { padding: clamp(14px, 3vw, 24px); border-radius: 10px; }
.yearly-report header { display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 14px; }
.yearly-report header h3 { margin: 12px 0 6px; font-weight: 700; }
.yearly-report .yearly-scroll { overflow-x: auto; }
.yearly-report table { min-width: 580px; }
.yearly-report th, .yearly-report td { text-align: right; white-space: nowrap; }
.yearly-report th:first-child { text-align: left; }
.yearly-report tfoot { background: #eef3f8; }
.yearly-report .yearly-result { margin: 16px 0 10px; font-weight: 700; }
.yearly-report .yearly-positive { color: #137047; }
.yearly-report .yearly-negative { color: #a6251f; }
</style>
<div class="container-fluid yearly-report">
    <section class="card" aria-labelledby="yearly-heading">
        <header>
            <div>
                <a href="{{ route('admin.utility-stats.index') }}">← Electricity Stats</a>
                <h3 id="yearly-heading">{{ $report->title }}</h3>
                <p>Avenue Montaigne · {{ \App\Support\AdminDate::range($summary['start'], $summary['end']) }}</p>
            </div>
            <a class="btn btn-info" href="{{ route('admin.utility-stats.reports.download', $report->id) }}">Download PDF</a>
        </header>
        <div class="yearly-scroll" role="region" aria-label="Monthly electricity results" tabindex="0">
            @include('admin.power-stats.yearly-table')
        </div>
    </section>
</div>
@endsection
