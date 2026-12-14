<div class="us-misc-item">
    <div class="us-flex">
        <div class="us-field">
            <label for="us-misc-{{ $index }}-description">Description</label>
            <input id="us-misc-{{ $index }}-description" class="form-control" name="items[{{ $index }}][description]" required maxlength="255">
        </div>
        <div class="us-field">
            <label for="us-misc-{{ $index }}-category">Category</label>
            <select id="us-misc-{{ $index }}-category" class="form-control" name="items[{{ $index }}][category]">
                <option value="other">Other miscellaneous</option>
                <option value="generator_maintenance">Generator servicing &amp; maintenance</option>
                <option value="repair_maintenance">Repair &amp; maintenance</option>
            </select>
        </div>
        <div class="us-field us-amount">
            <label for="us-misc-{{ $index }}-amount">Amount (₦) *</label>
            <input id="us-misc-{{ $index }}-amount" class="form-control" type="number" inputmode="decimal" data-grouped-number name="items[{{ $index }}][amount]" min="0.01" step="0.01" required>
        </div>
        @if($index !== 0)
            <button type="button" class="btn btn-default" data-us-remove-misc>Remove</button>
        @endif
    </div>
    @include('admin.power-stats.receipt-input', ['inputId' => 'us-misc-'.$index.'-receipts', 'field' => 'items['.$index.'][receipts][]'])
</div>
