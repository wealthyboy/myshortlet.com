<div class="us-table">
    <table class="table table-striped table-hover" style="white-space:nowrap">
        <thead>
            <tr><th>Account</th><th>Meter</th><th>Apartment / Unit</th><th>Amount (₦)</th><th>Cost (₦)</th><th>Date</th><th>Tariff</th><th>kWh</th><th>Payment Ref</th><th>Token</th></tr>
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
                    <td>{{ \App\Support\UtilityStats::formatReading($transaction->tariff) }}</td>
                    <td>{{ \App\Support\UtilityStats::formatReading($transaction->kwh) }}</td>
                    <td>{{ $transaction->payment_ref }}</td>
                    <td>{{ $transaction->token }}</td>
                </tr>
            @empty
                <tr><td colspan="10">No transactions for the selected date range.</td></tr>
            @endforelse
        </tbody>
        @if($summary->transactions > 0)
            <tfoot>
                <tr>
                    <th scope="row" colspan="3">Period totals</th>
                    <td><strong>₦{{ number_format($summary->amount, 2) }}</strong></td>
                    <td><strong>₦{{ number_format($summary->cost, 2) }}</strong></td>
                    <td colspan="2"></td>
                    <td><strong>{{ \App\Support\UtilityStats::formatReading($summary->kwh) }}</strong></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        @endif
    </table>
</div>
{{ $transactions->fragment('electricity-transactions')->links() }}
