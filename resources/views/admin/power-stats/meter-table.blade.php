<div class="us-table">
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Apartment / Unit</th>
                <th>Meter</th>
                @if($showPurchaseStats)<th>Transactions</th>@endif
                <th>Amount (₦)</th>
                @if($showPurchaseStats)<th>Cost (₦)</th>@endif
                <th>kWh</th>
            </tr>
        </thead>
        <tbody>
            @forelse($byMeter as $meter)
                <tr>
                    <th scope="row">{{ \App\Support\UtilityStats::display($meter->label) }}</th>
                    <td>{{ $meter->meter_number ?? '—' }}</td>
                    @if($showPurchaseStats)<td>{{ number_format($meter->transactions) }}</td>@endif
                    <td>₦{{ number_format($meter->amount ?? 0, 2) }}</td>
                    @if($showPurchaseStats)<td>₦{{ number_format($meter->cost ?? 0, 2) }}</td>@endif
                    <td>{{ number_format($meter->kwh ?? 0, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $showPurchaseStats ? 6 : 4 }}">No electricity was vended for this period.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
