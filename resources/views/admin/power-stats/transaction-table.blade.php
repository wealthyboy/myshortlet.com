<div class="us-table">
    <table class="table table-striped table-hover" style="white-space:nowrap">
        <thead>
            <tr><th>Account</th><th>Meter</th><th>Apartment / Unit</th><th>Amount (₦)</th><th>Cost (₦)</th><th>Date</th><th>Tariff</th><th>kWh</th><th>Payment Ref</th><th>Token</th><th>Details</th></tr>
        </thead>
        <tbody>
            @forelse($transactions as $transaction)
                <tr>
                    <td>{{ $transaction->account }}</td>
                    <td>{{ $transaction->meter_number }}</td>
                    <td><b>{{ \App\Support\UtilityStats::display($transaction->external_label ?: $transaction->account) }}</b></td>
                    <td>₦{{ number_format($transaction->amount ?? 0, 2) }}</td>
                    <td>₦{{ number_format($transaction->cost ?? 0, 2) }}</td>
                    <td>{{ \App\Support\AdminDate::timestamp($transaction->token_date) }}</td>
                    <td>{{ $transaction->tariff }}</td>
                    <td>{{ $transaction->kwh }}</td>
                    <td>{{ $transaction->payment_ref }}</td>
                    <td>{{ $transaction->token }}</td>
                    <td>
                        <details>
                            <summary>View more</summary>
                            <pre style="max-width:450px;white-space:pre-wrap">{{ json_encode(json_decode($transaction->raw_fields ?? '', true), JSON_PRETTY_PRINT) }}</pre>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="11">No transactions for the selected date range.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $transactions->fragment('electricity-transactions')->links() }}
