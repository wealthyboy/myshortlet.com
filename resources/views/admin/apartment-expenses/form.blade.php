<section class="card" id="apartment-expenses" data-apartment-expenses @if(!empty($editReport)) data-edit-report @endif>
    <div class="card-body">
        <h4>Miscellaneous expenses — {{ \App\Support\UtilityStats::display($unit) }}</h4>
        <p class="us-muted">Add expenses dated within {{ \App\Support\AdminDate::range($start, $end) }}. They appear separately from Service Charge in the apartment report.</p>
        @if(session('success'))<p class="text-success">{{ session('success') }}</p>@endif
        @if($errors->any())<p class="text-danger">{{ $errors->first() }}</p>@endif
        <form action="{{ route('admin.apartment-report-expenses.store') }}" method="POST" data-apartment-expense-form>
            @csrf
            <input type="hidden" name="unit" value="{{ $unit }}">
            <input type="hidden" name="start_date" value="{{ $start }}">
            <input type="hidden" name="end_date" value="{{ $end }}">
            @if($isDraft ?? false)
                <input type="hidden" name="report_context" value="utility_monthly">
            @endif
            <fieldset data-expense-fields>
                <div data-expense-items>
                    <div class="us-misc-row" data-expense-item>
                        <label class="us-field">Date <input class="form-control" type="date" name="items[0][expense_date]" data-field="expense_date" min="{{ $start }}" max="{{ $end }}" required></label>
                        <label class="us-field">Description <input class="form-control" name="items[0][description]" data-field="description" maxlength="255" required></label>
                        <label class="us-field us-amount">Amount (₦) <input class="form-control" type="number" inputmode="decimal" data-grouped-number name="items[0][amount]" data-field="amount" min="0.01" max="99999999999999.99" step="0.01" required></label>
                        <button type="button" class="btn btn-default" data-expense-remove hidden>Remove</button>
                    </div>
                </div>
                <div class="us-actions">
                    <button type="button" class="btn btn-default" data-expense-add hidden>+ Add another expense</button>
                    <button type="submit" class="btn btn-primary">Save Expenses</button>
                </div>
            </fieldset>
            <p class="mt-2 mb-0" data-expense-status role="status" aria-live="polite"></p>
        </form>
        <div class="us-table" style="margin-top:16px">
            <table class="table table-striped">
                <thead><tr><th>Date</th><th>Description</th><th>Amount (₦)</th>@if(!empty($editReport))<th>Actions</th>@endif</tr></thead>
                <tbody data-expense-rows>
                    @forelse($apartmentExpenses as $expense)
                        <tr>
                            <td>{{ \App\Support\AdminDate::date($expense->expense_date) }}</td><td>{{ $expense->description }}</td><td>₦{{ number_format($expense->amount, 2) }}</td>
                            @if(!empty($editReport))
                                <td>@include('admin.power-stats.edit-entry', ['kind' => 'apartment-expense'])</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ empty($editReport) ? 3 : 4 }}">No miscellaneous expenses in this period.</td></tr>
                    @endforelse
                </tbody>
                <tfoot><tr><th colspan="2">Period total</th><td data-expense-total>₦{{ number_format($apartmentExpenses->sum('amount'), 2) }}</td>@if(!empty($editReport))<td></td>@endif</tr></tfoot>
            </table>
        </div>
    </div>
</section>
<script defer src="{{ asset('js/admin/avm-grouped-numbers.js') }}?v=1"></script>
<script defer src="{{ asset('js/admin/avm-apartment-expenses.js') }}?v=3"></script>
