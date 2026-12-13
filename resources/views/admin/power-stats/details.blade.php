@extends('admin.layouts.app')
@section('content')
<style>
.electricity-detail{padding:24px 28px 44px}
.electricity-detail-header{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.electricity-detail-header h3{margin:0 0 6px;font-weight:700}
.electricity-detail-period{margin:0;color:#657080}
.electricity-detail .card{background:#fff;border:1px solid #e4e8ed;border-radius:10px}
.electricity-detail .card-body{padding:24px}
.electricity-detail .us-table{overflow-x:auto}
.electricity-detail .table th,.electricity-detail .table td{padding:12px;vertical-align:middle}
.electricity-detail .table thead th{background:#f3f5f8}
.electricity-detail-total{display:block;margin:0 0 14px;font-size:24px}
@media(max-width:640px){.electricity-detail{padding:16px}.electricity-detail .card-body{padding:16px}}
</style>
<div class="container-fluid electricity-detail">
    <div class="electricity-detail-header">
        <div>
            <h3>{{ $title }}@if($unit) · {{ \App\Support\UtilityStats::display($unit) }}@endif</h3>
            <p class="electricity-detail-period">{{ \App\Support\AdminDate::range($start, $end) }}</p>
        </div>
        <a href="{{ route('admin.utility-stats.index', ['month' => $month]) }}" class="btn btn-default">← Electricity Stats</a>
    </div>

    <section class="card" @if($metric === 'transactions') id="electricity-transactions" @endif>
        <div class="card-body">
            @if($metric === 'vended')
                <strong class="electricity-detail-total">₦{{ number_format($byMeter->sum('amount'), 2) }}</strong>
                @include('admin.power-stats.meter-table', ['showPurchaseStats' => false])
            @elseif($metric === 'apartments')
                <strong class="electricity-detail-total">{{ number_format($apartmentsVended->count()) }} {{ \Illuminate\Support\Str::plural('apartment', $apartmentsVended->count()) }}</strong>
                @include('admin.power-stats.apartment-table')
            @else
                <strong class="electricity-detail-total">{{ number_format($transactions->total()) }} {{ \Illuminate\Support\Str::plural('transaction', $transactions->total()) }}</strong>
                @include('admin.power-stats.transaction-table')
            @endif
        </div>
    </section>

    @if($metric === 'apartments')
        <section class="card" aria-labelledby="apartments-without-vending">
            <div class="card-body">
                <h4 id="apartments-without-vending">Apartments that did not vend electricity</h4>
                <p class="electricity-detail-period">{{ count($apartmentsWithoutVending) }} {{ \Illuminate\Support\Str::plural('apartment', count($apartmentsWithoutVending)) }} with no recorded purchases for this period</p>
                @if($apartmentsWithoutVending)
                    <div class="us-table">
                        <table class="table table-striped" aria-labelledby="apartments-without-vending">
                            <thead><tr><th scope="col">Apartment code</th><th scope="col">Apartment name</th></tr></thead>
                            <tbody>
                                @foreach($apartmentsWithoutVending as [$code, $name])
                                    <tr><th scope="row">{{ $code }}</th><td>{{ $name }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p>Every apartment recorded electricity purchases for this period.</p>
                @endif
            </div>
        </section>
    @endif
</div>
@endsection
