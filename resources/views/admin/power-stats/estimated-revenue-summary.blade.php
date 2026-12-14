<section class="card"><div class="card-body">
<h4>Estimated Electricity Billing (Revenue) <small class="us-muted">Period total ₦{{ number_format($estimatedElectricityBill, 2) }}</small></h4>
<p class="us-muted">Estimated billing assigned to {{ $scope === 'apartment' ? \App\Support\UtilityStats::display($unit) : 'all apartments' }}. This is projected revenue, not confirmed receipts.</p>
@if(!empty($editReport))
    @include('admin.power-stats.expense-table', [
        'kind' => 'estimated-electricity-bill', 'expenses' => $estimatedBillRows,
        'columns' => ['Date', 'Apartment', 'Description', 'Amount (₦)'],
        'empty' => 'No estimated electricity bills for this period.', 'readOnly' => true,
    ])
@endif
</div></section>
