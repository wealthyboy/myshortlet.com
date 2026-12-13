<section class="card" data-us-expense-section data-expense-name="electricity bill">
    <div class="card-body">
        <h4>Electricity Bills (EKEDC &amp; Power) <small class="us-muted">Period total <span data-us-expense-total="bill">₦{{ number_format($electricityBill, 2) }}</span></small></h4>
        <form method="POST" action="{{ route('admin.utility-stats.electricity-bill') }}" enctype="multipart/form-data" data-us-save-expense>
            @csrf
            <div class="us-flex">
                <div class="us-field"><label for="us-bill-date">Bill date *</label><input id="us-bill-date" type="date" name="bill_date" class="form-control" required></div>
                <div class="us-field"><label for="us-bill-amount">Bill amount (₦) *</label><input id="us-bill-amount" type="number" name="amount" min="0" step="0.01" class="form-control" required></div>
                <div class="us-field"><label for="us-bill-description">Description</label><input id="us-bill-description" name="description" maxlength="255" class="form-control" placeholder="EKEDC electricity bill"></div>
            </div>
            @include('admin.power-stats.receipt-input', ['inputId' => 'us-bill-receipts'])
            <button class="btn btn-primary" type="submit">Save Electricity Bill</button>
        </form>
        <p class="mt-2 mb-0" data-us-expense-status role="status"></p>
        @include('admin.power-stats.expense-table', [
            'kind' => 'electricity-bill', 'expenses' => $billRows, 'columns' => ['Date', 'Description', 'Amount (₦)'],
            'empty' => 'No electricity bills for this period.',
        ])
    </div>
</section>

<section class="card" data-us-expense-section data-expense-name="estimated electricity bill">
    <div class="card-body">
        <h4>Estimated Electricity Billing <small class="us-muted">Period total <span data-us-expense-total="estimated">₦{{ number_format($estimatedElectricityBill, 2) }}</span></small></h4>
        <p class="us-muted">Estimates are tracked separately and are not deducted as actual electricity expenses.</p>
        <form method="POST" action="{{ route('admin.utility-stats.estimated-electricity-bill') }}" enctype="multipart/form-data" data-us-save-expense>
            @csrf
            <div class="us-flex">
                <div class="us-field"><label for="us-estimated-date">Estimated bill date *</label><input id="us-estimated-date" type="date" name="bill_date" class="form-control" required></div>
                <div class="us-field"><label for="us-estimated-amount">Estimated amount (₦) *</label><input id="us-estimated-amount" type="number" name="amount" min="0" step="0.01" class="form-control" required></div>
                <div class="us-field"><label for="us-estimated-description">Description</label><input id="us-estimated-description" name="description" maxlength="255" class="form-control" placeholder="Estimated EKEDC electricity bill"></div>
            </div>
            @include('admin.power-stats.receipt-input', ['inputId' => 'us-estimated-receipts'])
            <button class="btn btn-primary" type="submit">Save Estimated Bill</button>
        </form>
        <p class="mt-2 mb-0" data-us-expense-status role="status"></p>
        @include('admin.power-stats.expense-table', [
            'kind' => 'estimated-electricity-bill', 'expenses' => $estimatedBillRows, 'columns' => ['Date', 'Description', 'Amount (₦)'],
            'empty' => 'No estimated electricity bills for this period.',
        ])
    </div>
</section>

<section class="card" data-us-expense-section data-expense-name="diesel purchase">
    <div class="card-body">
        <h4>Diesel Purchases <small class="us-muted">Period total <span data-us-expense-total="diesel">₦{{ number_format($diesel, 2) }}</span></small></h4>
        <form method="POST" action="{{ route('admin.utility-stats.diesel') }}" enctype="multipart/form-data" data-us-save-expense>
            @csrf
            <div class="us-flex">
                <div class="us-field"><label for="us-diesel-date">Purchase date *</label><input id="us-diesel-date" class="form-control" type="date" name="purchase_date" required></div>
                <div class="us-field"><label for="us-diesel-litres">Litres</label><input id="us-diesel-litres" class="form-control" type="number" min="0" step="0.01" name="litres"></div>
                <div class="us-field"><label for="us-diesel-cost">Total cost (₦) *</label><input id="us-diesel-cost" class="form-control" type="number" min="0" step="0.01" name="total_cost" required></div>
                <div class="us-field"><label for="us-diesel-supplier">Supplier</label><input id="us-diesel-supplier" class="form-control" name="supplier" maxlength="255"></div>
                <div class="us-field"><label for="us-diesel-notes">Notes</label><input id="us-diesel-notes" class="form-control" name="notes" maxlength="2000"></div>
            </div>
            @include('admin.power-stats.receipt-input', ['inputId' => 'us-diesel-receipts'])
            <button class="btn btn-primary" type="submit">Save Diesel Purchase</button>
        </form>
        <p class="mt-2 mb-0" data-us-expense-status role="status"></p>
        @include('admin.power-stats.expense-table', [
            'kind' => 'diesel', 'expenses' => $dieselRows, 'columns' => ['Date', 'Litres', 'Cost (₦)', 'Supplier'],
            'empty' => 'No diesel purchases for this period.',
        ])
    </div>
</section>

<section class="card" data-us-expense-section data-expense-name="miscellaneous expense">
    <div class="card-body">
        <h4>Miscellaneous Expenses <small class="us-muted">Period total <span data-us-expense-total="misc">₦{{ number_format($misc, 2) }}</span></small></h4>
        <form method="POST" action="{{ route('admin.utility-stats.miscellaneous') }}" enctype="multipart/form-data" data-us-once>
            @csrf
            <div class="us-field us-misc-date"><label for="us-misc-date">Date for these expenses *</label><input id="us-misc-date" type="date" class="form-control" name="expense_date" required></div>
            <div id="us-misc-items">
                @include('admin.power-stats.miscellaneous-fields', ['index' => 0])
            </div>
            <template id="us-misc-template">
                @include('admin.power-stats.miscellaneous-fields', ['index' => '__index__'])
            </template>
            <div class="us-actions">
                <button type="button" class="btn btn-default" id="us-add-misc">+ Add another expense</button>
                <button type="submit" class="btn btn-primary">Save Miscellaneous</button>
            </div>
        </form>
        <p class="mt-2 mb-0" data-us-expense-status role="status"></p>
        @include('admin.power-stats.expense-table', [
            'kind' => 'miscellaneous', 'expenses' => $miscRows, 'columns' => ['Date', 'Description', 'Category', 'Amount (₦)'],
            'empty' => 'No miscellaneous expenses for this period.',
        ])
    </div>
</section>

<div class="card">
    <div class="card-body">
        <h4>Owner's expenditure summary</h4>
        <p>Electricity bill <b data-us-expense-total="bill">₦{{ number_format($electricityBill, 2) }}</b>
            &nbsp; Diesel <b data-us-expense-total="diesel">₦{{ number_format($diesel, 2) }}</b>
            &nbsp; Miscellaneous <b data-us-expense-total="misc">₦{{ number_format($misc, 2) }}</b></p>
        <strong>Total power expenditure <span data-us-expense-total="expenditure">₦{{ number_format($totalPowerExpenditure, 2) }}</span></strong>
    </div>
</div>
