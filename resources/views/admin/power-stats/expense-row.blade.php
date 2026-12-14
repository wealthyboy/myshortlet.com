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
        @if($receipts)
            <ul class="us-receipt-list">
                @foreach($receipts as $receipt)
                    <li>
                        @if($receipt['preview_type'] === 'pdf')
                            <a href="{{ $receipt['preview_url'] }}" target="_blank" rel="noopener">{{ $receipt['name'] }}</a>
                            <a href="{{ $receipt['url'] }}" class="btn btn-default btn-sm" aria-label="Download {{ $receipt['name'] }}">Download PDF</a>
                        @else
                            @if($receipt['preview_type'] === 'image')
                                <a href="{{ $receipt['preview_url'] }}" class="us-receipt-thumb"
                                   data-us-preview-image="{{ $receipt['name'] }}" aria-label="Preview {{ $receipt['name'] }}">
                                    <img src="{{ $receipt['preview_url'] }}" alt="" loading="lazy" decoding="async" width="76" height="76">
                                </a>
                            @endif
                            <a href="{{ $receipt['url'] }}">{{ $receipt['name'] }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <span class="us-muted">—</span>
        @endif
        @if(!($readOnly ?? false) && count($receipts) < \App\Support\UtilityExpenseReceipts::MAX_FILES)
            <details class="us-attach-existing">
                <summary>Add receipts</summary>
                <form method="POST" enctype="multipart/form-data" action="{{ route('admin.utility-stats.expenses.attach', $parameters) }}" data-us-once>
                    @csrf
                    @include('admin.power-stats.receipt-input', ['inputId' => 'receipt-'.$kind.'-'.$expense->id, 'required' => true])
                    <button type="submit" class="btn btn-default btn-sm">Attach receipts</button>
                </form>
            </details>
        @endif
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
