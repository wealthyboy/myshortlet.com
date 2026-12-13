<button type="button" class="btn btn-default btn-sm unit-history-button" aria-haspopup="dialog"
        data-unit-history="{{ route('admin.utility-stats.unit-history', ['unit' => $account, 'end_date' => $end]) }}"
        data-unit-label="{{ $label }}" aria-label="View transactions for {{ $label }}">View transactions</button>
