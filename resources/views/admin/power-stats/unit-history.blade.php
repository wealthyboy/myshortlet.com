@if($transactions->isEmpty())
    <p>No electricity purchases recorded through {{ \App\Support\AdminDate::date($end) }}.</p>
@else
    <p class="electricity-detail-period">Up to {{ $limit }} most recent purchases through {{ \App\Support\AdminDate::date($end) }}.</p>
    <div class="us-table" role="region" aria-label="Recent electricity purchases" tabindex="0">
        <table class="table table-striped">
            <thead><tr><th scope="col">Purchase date</th><th scope="col">Meter</th><th scope="col">Amount paid</th><th scope="col">kWh</th></tr></thead>
            <tbody>
                @foreach($transactions as $transaction)
                    <tr>
                        <td>{{ \App\Support\AdminDate::timestamp($transaction->token_date) }}</td>
                        <td>{{ $transaction->meter_number ?: '—' }}</td>
                        <td>₦{{ number_format($transaction->amount ?? 0, 2) }}</td>
                        <td>{{ \App\Support\UtilityStats::formatReading($transaction->kwh) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
