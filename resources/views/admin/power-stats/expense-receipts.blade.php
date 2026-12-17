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
        <form method="POST" enctype="multipart/form-data" action="{{ route('admin.utility-stats.expenses.attach', $parameters, false) }}" data-us-attach-receipts>
            @csrf
            @include('admin.power-stats.receipt-input', ['inputId' => 'receipt-'.$kind.'-'.$expense->id, 'required' => true])
            <button type="submit" class="btn btn-default btn-sm">Attach receipts</button>
        </form>
    </details>
@endif
