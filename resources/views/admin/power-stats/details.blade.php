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
.electricity-detail .unit-history-button{margin:0;white-space:nowrap}
.electricity-detail .unit-history-dialog{width:calc(100% - 32px);max-width:700px;max-height:calc(100% - 32px);padding:clamp(16px, 4vw, 24px);background:#fff;color:#283443;border:1px solid #e4e8ed;border-radius:12px;box-shadow:0 16px 48px rgba(20, 29, 42, .22)}
.unit-history-dialog::backdrop{background:rgba(20, 29, 42, .5)}
.unit-history-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.unit-history-heading h4{margin:0;font-weight:700}
.unit-history-heading .btn{margin:0}
.unit-history-dialog .table{margin-bottom:0;white-space:nowrap}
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
                @include('admin.power-stats.apartment-table', ['showHistoryModal' => true])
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
                            <thead><tr><th scope="col">Apartment code</th><th scope="col">Apartment name</th><th scope="col">Actions</th></tr></thead>
                            <tbody>
                                @foreach($apartmentsWithoutVending as $account => [$code, $name])
                                    <tr>
                                        <th scope="row">{{ $code }}</th>
                                        <td>{{ $name }}</td>
                                        <td>@include('admin.power-stats.unit-history-button', ['account' => $account, 'label' => $code.' — '.$name])</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p>Every apartment recorded electricity purchases for this period.</p>
                @endif
            </div>
        </section>

        <section class="card" aria-labelledby="commercial-electricity">
            <div class="card-body">
                <h4 id="commercial-electricity">Commercial units</h4>
                <div class="us-table">
                    <table class="table table-striped" aria-labelledby="commercial-electricity">
                        <thead><tr><th scope="col">Unit</th><th scope="col">Purchases this period</th><th scope="col">Actions</th></tr></thead>
                        <tbody>
                            @foreach(\App\Support\UtilityStats::COMMERCIAL_UNITS as $account => $label)
                                <tr>
                                    <th scope="row">{{ $label }}</th>
                                    <td>{{ number_format($commercialVending[$account]['transactions'] ?? 0) }}</td>
                                    <td>@include('admin.power-stats.unit-history-button', ['account' => $account, 'label' => $label])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <dialog id="unit-history-dialog" class="unit-history-dialog" aria-labelledby="unit-history-title">
            <div class="unit-history-heading">
                <h4 id="unit-history-title"></h4>
                <form method="dialog">
                    <button type="submit" class="btn btn-default btn-sm" autofocus>Close</button>
                </form>
            </div>
            <p id="unit-history-status" role="status" hidden></p>
            <div id="unit-history-content"></div>
        </dialog>
        <script>
            (() => {
                const dialog = document.getElementById('unit-history-dialog');
                const title = document.getElementById('unit-history-title');
                const status = document.getElementById('unit-history-status');
                const content = document.getElementById('unit-history-content');
                let activeRequest;

                function showStatus(message) {
                    status.textContent = message;
                    status.hidden = !message;
                }

                for (const button of document.querySelectorAll('[data-unit-history]')) {
                    button.addEventListener('click', async () => {
                        activeRequest?.abort();
                        const request = new AbortController();
                        activeRequest = request;
                        title.textContent = button.dataset.unitLabel + ' · Electricity transactions';
                        content.replaceChildren();
                        dialog.showModal();
                        showStatus('Loading electricity transactions…');

                        try {
                            const response = await fetch(button.dataset.unitHistory, {
                                headers: {Accept: 'application/json'},
                                signal: request.signal,
                                redirect: 'error',
                            });
                            if (!response.ok) throw new Error('Unable to load electricity transactions');
                            const {html} = await response.json();
                            if (!dialog.open || request.signal.aborted) return;
                            showStatus('');
                            content.innerHTML = html;
                        } catch {
                            if (dialog.open && !request.signal.aborted) {
                                showStatus('Could not load transactions. Close this window and try again.');
                            }
                        }
                    });
                }
                dialog.addEventListener('close', () => {
                    if (!dialog.open) activeRequest?.abort();
                });
            })();
        </script>
    @endif
</div>
@endsection
