<table class="table table-striped">
<thead><tr><th>ID</th><th>Date</th><th>Apartment / account</th><th>Category</th><th>Description</th><th>Billed</th><th>Paid</th><th>Running balance</th></tr></thead>
<tbody>@forelse($rows as $row)
<tr><td>{{$row->transid}}</td><td>{{ \App\Support\AdminDate::timestamp($row->tstamp) }}</td><td>{{\App\Support\UtilityStats::display($row->apartment_key)}}</td><td>{{$row->category}}</td><td>{{$row->description}}</td><td>₦{{number_format($row->debit,2)}}</td><td>₦{{number_format($row->credit,2)}}</td><td>₦{{number_format($row->balance,2)}}</td></tr>
@empty<tr><td colspan="8">No transactions for the selected period.</td></tr>@endforelse</tbody>
</table>
