@php
    $totals = $summary['totals'];
    $balance = $totals['balance'];
    $result = $balance > 0 ? 'Profit' : ($balance < 0 ? 'Loss' : 'Break-even');
    $class = \App\Support\UtilityStats::balanceClass($balance);
    $money = static fn ($amount) => ($amount < 0 ? '-' : '').'₦'.number_format(abs($amount), 2);
@endphp
<table class="table yearly-summary-table">
    <thead>
        <tr>
            <th scope="col">Month</th>
            <th scope="col">Transactions</th>
            <th scope="col">Tariff (₦/kWh)</th>
            <th scope="col">Revenue</th>
            <th scope="col">Eko Power</th>
            <th scope="col">Diesel</th>
            <th scope="col">Miscellaneous</th>
            <th scope="col">Total expenses</th>
            <th scope="col">Balance</th>
        </tr>
    </thead>
    <tbody>
        @foreach($summary['months'] as $month)
            @php
                $minimumTariff = $month['tariff_range']['min'] ?? null;
                $maximumTariff = $month['tariff_range']['max'] ?? null;
            @endphp
            <tr>
                <th scope="row">{{ $month['label'] ?? \Carbon\Carbon::createFromFormat('!Y-m', $month['month'])->format('F Y') }}</th>
                <td>{{ number_format($month['transactions']) }}</td>
                <td>
                    {{ \App\Support\UtilityStats::formatReading($minimumTariff) }}
                    @if($minimumTariff !== null && $maximumTariff !== $minimumTariff)
                        – {{ \App\Support\UtilityStats::formatReading($maximumTariff) }}
                    @endif
                </td>
                <td>{{ $money($month['revenue']) }}</td>
                <td>{{ $money($month['bill']) }}</td>
                <td>{{ $money($month['diesel']) }}</td>
                <td>{{ $money($month['misc']) }}</td>
                <td>{{ $money($month['expenses']) }}</td>
                <td class="{{ \App\Support\UtilityStats::balanceClass($month['balance']) }}">{{ $money($month['balance']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <th scope="row">{{ $summary['total_label'] ?? 'Year-to-date total' }}</th>
            <td>{{ number_format($totals['transactions']) }}</td>
            <td>—</td>
            <td>{{ $money($totals['revenue']) }}</td>
            <td>{{ $money($totals['bill']) }}</td>
            <td>{{ $money($totals['diesel']) }}</td>
            <td>{{ $money($totals['misc']) }}</td>
            <td>{{ $money($totals['expenses']) }}</td>
            <td class="{{ $class }}">{{ $money($balance) }}</td>
        </tr>
    </tfoot>
</table>
<h4 class="yearly-result {{ $class }}">Facility electricity result · {{ $result }} {{ $money(abs($balance)) }}</h4>
<p class="yearly-note">
    @if($summary['saved_owner_reports_only'] ?? false)
        Includes saved Owner’s Reports whose reporting periods fall within the selected dates.
    @elseif($summary['uses_owner_reports'] ?? false)
        Figures use saved Owner’s Reports for matching periods and active records for other dates.
    @endif
    Revenue includes vending and estimated billing. Total expenses include Eko Power, diesel and miscellaneous costs such as maintenance.
</p>
