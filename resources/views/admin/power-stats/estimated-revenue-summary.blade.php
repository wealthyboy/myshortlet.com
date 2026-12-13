<section class="card"><div class="card-body">
<h4>Estimated Electricity Billing (Revenue) <small class="us-muted">Period total ₦{{ number_format($estimatedElectricityBill, 2) }}</small></h4>
<p class="us-muted">Estimated billing assigned to {{ $scope === 'apartment' ? \App\Support\UtilityStats::display($unit) : 'all apartments' }}. This is projected revenue, not confirmed receipts.</p>
</div></section>
