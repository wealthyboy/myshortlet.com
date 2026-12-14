<section class="card" data-us-expense-section data-expense-name="estimated electricity revenue">
    <div class="card-body">
        <h4>Estimated Electricity Billing (Revenue) <small class="us-muted">Period total <span data-us-expense-total="estimated">₦{{ number_format($estimatedElectricityBill, 2) }}</span></small></h4>
        <form method="POST" action="{{ route('admin.utility-stats.estimated-electricity-bill') }}" enctype="multipart/form-data" data-us-save-expense>
            @csrf
            <div class="us-flex">
                <div class="us-field"><label for="us-estimated-date">Estimated bill date *</label><input id="us-estimated-date" type="date" name="bill_date" class="form-control" required></div>
                <div class="us-field"><label for="us-estimated-amount">Estimated amount (₦) *</label><input id="us-estimated-amount" type="number" inputmode="decimal" data-grouped-number name="amount" min="0" step="0.01" class="form-control" required></div>
                <div class="us-field"><label for="us-estimated-description">Description</label><input id="us-estimated-description" name="description" maxlength="255" class="form-control" placeholder="Estimated electricity billing revenue"></div>
            </div>
            <div class="us-field" style="max-width:350px;margin-top:10px"><label for="us-estimated-unit">Apartment / Commercial Unit *</label>
                <select id="us-estimated-unit" name="unit" class="form-control" required>
                    <option value="">Select apartment or commercial unit</option>
                    @foreach(\App\Support\UtilityStats::UNITS as $key => $value)
                        <option value="{{ $key }}">{{ $value[0] }} — {{ $value[1] }}</option>
                    @endforeach
                    @foreach(\App\Support\UtilityStats::COMMERCIAL_UNITS as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @include('admin.power-stats.receipt-input', ['inputId' => 'us-estimated-receipts'])
            <button class="btn btn-primary" type="submit">Save Estimated Bill</button>
        </form>
        <p class="mt-2 mb-0" data-us-expense-status role="status"></p>
        @include('admin.power-stats.expense-table', [
            'kind' => 'estimated-electricity-bill', 'expenses' => $estimatedBillRows, 'columns' => ['Date', 'Apartment', 'Description', 'Amount (₦)'],
            'empty' => 'No estimated electricity bills for this period.',
        ])
    </div>
</section>

