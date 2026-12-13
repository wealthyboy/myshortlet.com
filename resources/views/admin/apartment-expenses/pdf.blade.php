<h2>Apartment miscellaneous expenses</h2>
<table>
    <thead><tr><th width="18%">Date</th><th>Description</th><th width="20%">Amount (₦)</th></tr></thead>
    <tbody>
        @forelse($apartmentExpenses as $expense)
            <tr><td>{{ \App\Support\AdminDate::date($expense->expense_date) }}</td><td style="overflow-wrap:break-word">{{ $expense->description }}</td><td style="text-align:right">₦{{ number_format($expense->amount, 2) }}</td></tr>
        @empty
            <tr><td colspan="3">No miscellaneous expenses for this apartment in the selected period.</td></tr>
        @endforelse
        <tr class="subtotal"><td colspan="2">Total miscellaneous expenses</td><td style="text-align:right">₦{{ number_format($apartmentExpenses->sum('amount'), 2) }}</td></tr>
    </tbody>
</table>
