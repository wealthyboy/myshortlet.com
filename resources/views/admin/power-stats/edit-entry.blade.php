@php
    $entryDate = $kind === 'diesel' ? 'purchase_date' : (isset($expense->bill_date) ? 'bill_date' : 'expense_date');
    $amountField = $kind === 'diesel' ? 'total_cost' : 'amount';
    $minimum = in_array($kind, ['miscellaneous', 'apartment-expense'], true) ? '0.01' : '0';
    $retryEntry = $errors->any() && old('kind') === $kind && (string) old('entry_id') === (string) $expense->id;
    $entryValue = fn ($field) => $retryEntry ? old($field, $expense->{$field} ?? '') : ($expense->{$field} ?? '');
@endphp
<details class="us-edit-entry" @if($retryEntry) open @endif>
    <summary>Edit entry</summary>
    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.utility-stats.reports.update', $editReport->id) }}" data-us-once data-us-report-save>
        @csrf @method('PATCH')
        <input type="hidden" name="version" value="{{ $reportVersion }}">
        <input type="hidden" name="kind" value="{{ $kind }}">
        <input type="hidden" name="entry_id" value="{{ $expense->id }}">
        <label>Date
            <input class="form-control" type="date" name="{{ $entryDate }}" value="{{ $entryValue($entryDate) }}"
                   min="{{ $start }}" max="{{ $end }}" required>
        </label>
        <label>{{ $kind === 'diesel' ? 'Total cost (₦)' : 'Amount (₦)' }}
            <input class="form-control" type="number" inputmode="decimal" data-grouped-number name="{{ $amountField }}"
                   value="{{ $entryValue($amountField) }}" min="{{ $minimum }}" step="0.01" required>
        </label>
        @if($kind === 'diesel')
            <label>Litres
                <input class="form-control" type="number" inputmode="decimal" data-grouped-number name="litres"
                       value="{{ $entryValue('litres') }}" min="0" step="0.01">
            </label>
            <label>Supplier
                <input class="form-control" name="supplier" value="{{ $entryValue('supplier') }}" maxlength="255">
            </label>
            <label>Notes
                <textarea class="form-control" name="notes" maxlength="2000">{{ $entryValue('notes') }}</textarea>
            </label>
        @else
            <label>Description
                <input class="form-control" name="description" value="{{ $entryValue('description') }}" maxlength="255"
                       @if($minimum === '0.01') required @endif>
            </label>
        @endif
        @if($kind === 'miscellaneous')
            <label>Category
                <select class="form-control" name="category" required>
                    @foreach(['other' => 'Other miscellaneous', 'generator_maintenance' => 'Generator servicing & maintenance', 'repair_maintenance' => 'Repair & maintenance'] as $value => $label)
                        <option value="{{ $value }}" @if($entryValue('category') === $value) selected @endif>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if($kind !== 'apartment-expense' && count($receipts ?? []) < \App\Support\UtilityExpenseReceipts::MAX_FILES)
            @include('admin.power-stats.receipt-input', ['inputId' => 'edit-receipts-'.$kind.'-'.$expense->id])
        @endif
        <button type="submit" class="btn btn-primary btn-sm">Save &amp; Regenerate PDF</button>
    </form>
</details>
