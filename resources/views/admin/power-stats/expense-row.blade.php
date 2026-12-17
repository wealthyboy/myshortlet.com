@php
    $date = $expense->bill_date ?? $expense->purchase_date ?? $expense->expense_date;
    $receipts = \App\Support\UtilityExpenseReceipts::links($kind, $expense);
    $parameters = ['kind' => $kind, 'id' => $expense->id];
@endphp
<tr data-date="{{ $date }}" data-id="{{ $expense->id }}">
    <td>{{ \App\Support\AdminDate::date($date) }}</td>
    @if($kind === 'diesel')
        <td>{{ $expense->litres ?? '' }}</td>
        <td>₦{{ number_format($expense->total_cost, 2) }}</td>
        <td>{{ $expense->supplier ?? '' }}</td>
    @else
        @if($kind === 'estimated-electricity-bill')
            <td>{{ (\App\Support\UtilityStats::COMMERCIAL_UNITS[$expense->unit ?? ''] ?? \App\Support\UtilityStats::display($expense->unit ?? '')) }}</td>
        @endif
        <td>{{ $expense->description ?? '' }}</td>
        @if($kind === 'miscellaneous')
            <td>{{ ucwords(str_replace('_', ' ', $expense->category)) }}</td>
        @endif
        <td>₦{{ number_format($expense->amount, 2) }}</td>
    @endif
    <td>
        <div data-us-receipt-entry>
            <div data-us-saved-receipts>
                @include('admin.power-stats.expense-receipts')
            </div>
            <p data-us-receipt-upload-status role="status" tabindex="-1" hidden></p>
        </div>
    </td>
    <td>
        @if(!empty($editReport))
            @include('admin.power-stats.edit-entry')
        @endif
        @unless($readOnly ?? false)
        <form method="POST" action="{{ route('admin.utility-stats.expenses.delete', $parameters) }}" data-us-delete>
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
        </form>
        @endunless
    </td>
</tr>
