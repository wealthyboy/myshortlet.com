<div class="us-table">
    <table class="table table-striped">
        <thead><tr><th>Apartment</th><th>Transactions</th><th>Amount (₦)</th><th>Cost (₦)</th><th>kWh</th><th>Actions</th></tr></thead>
        <tbody>
            @forelse($apartmentsVended as $account => $totals)
                <tr>
                    <th scope="row">{{ \App\Support\UtilityStats::display($account) }}</th>
                    <td>{{ number_format($totals['transactions']) }}</td>
                    <td>₦{{ number_format($totals['amount'], 2) }}</td>
                    <td>₦{{ number_format($totals['cost'], 2) }}</td>
                    <td>{{ number_format($totals['kwh'], 2) }}</td>
                    <td>
                        @if(!empty($showHistoryModal))
                            @include('admin.power-stats.unit-history-button', ['account' => $account, 'label' => \App\Support\UtilityStats::display($account)])
                        @else
                            <a href="{{ route('admin.utility-stats.details', ['metric' => 'transactions', 'month' => $month, 'start_date' => $start, 'end_date' => $end, 'unit' => $account]) }}">View transactions</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">No apartments had synced electricity purchases for this period.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
