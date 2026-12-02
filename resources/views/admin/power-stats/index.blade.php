@extends('admin.layouts.app')
@section('content')
<style>
/* AVM Power Stats: page-scoped spacing and responsive layout */
.power-stats-page { padding: 26px 30px 40px; }
.power-stats-page .ps-heading { margin: 0 0 8px; font-weight: 700; }
.power-stats-page .ps-intro { margin: 0 0 24px; color: #68717c; }
.power-stats-page .row { margin-bottom: 12px; }
.power-stats-page .card { margin-bottom: 24px; border: 1px solid #e7e9ed; border-radius: 10px; background: #fff; box-shadow: 0 2px 8px rgba(18,34,50,.045); }
.power-stats-page .card-body { padding: 24px !important; }
.power-stats-page .ps-stat .card-body { min-height: 126px; display: flex; flex-direction: column; justify-content: space-between; }
.power-stats-page .ps-stat b { font-size: 14px; color: #5b6470; }
.power-stats-page .ps-stat h3 { margin: 12px 0 0; font-size: 26px; font-weight: 700; }
.power-stats-page h4 { margin: 0 0 20px; font-weight: 700; }
.power-stats-page h4 small { font-weight: 400; color: #66717c; }
.power-stats-page .ps-toolbar { display: flex; align-items: end; flex-wrap: wrap; gap: 12px; }
.power-stats-page .ps-toolbar form { display: flex; align-items: end; flex-wrap: wrap; gap: 10px; margin: 0 !important; }
.power-stats-page .ps-toolbar label { display: flex; flex-direction: column; gap: 6px; margin: 0; font-weight: 600; }
.power-stats-page .ps-toolbar input[type="month"] { height: 38px; border: 1px solid #ccd2d9; border-radius: 5px; padding: 6px 10px; }
.power-stats-page .ps-toolbar input[type="file"] { max-width: 240px; }
.power-stats-page .btn { padding: 9px 16px; min-height: 38px; border-radius: 5px; font-weight: 600; }
.power-stats-page .ps-sync { margin: 16px 0 0; color: #66717c; }
.power-stats-page .ps-form { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 18px; }
.power-stats-page .ps-form .form-control { margin: 0; height: 40px; padding: 8px 12px; min-width: 150px; flex: 1 1 150px; }
.power-stats-page .ps-form button { flex: 0 0 auto; }
.power-stats-page .ps-comparison { margin: 16px 0 0; }
.power-stats-page .ps-table-wrap { width: 100%; overflow-x: auto; }
.power-stats-page .table { margin: 0; }
.power-stats-page .table th, .power-stats-page .table td { padding: 12px 14px !important; vertical-align: middle; }
.power-stats-page .table thead th { background: #f4f6f8; font-weight: 700; border-bottom: 1px solid #e1e5e9; }
.power-stats-page .ps-pagination { padding-top: 16px; }
@media (max-width: 767px) { .power-stats-page { padding: 16px; } .power-stats-page .card-body { padding: 16px !important; } .power-stats-page .ps-toolbar { align-items: stretch; } .power-stats-page .ps-toolbar form { width: 100%; } .power-stats-page .ps-form .form-control { flex-basis: 100%; } }
</style>

<div class="container-fluid power-stats-page">
<h3 class="ps-heading">Power Stats</h3><p class="ps-intro">24 meters: 22 apartments, 1 boutique and 1 restaurant. All values below are from locally imported records.</p>
@if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{implode(' ', $errors->all())}}</div>@endif
<div class="row"><div class="col-md-3"><div class="card ps-stat"><div class="card-body"><b>Transactions</b><h3>{{number_format($summary->transactions)}}</h3></div></div></div><div class="col-md-3"><div class="card ps-stat"><div class="card-body"><b>Total Vend</b><h3>₦{{number_format($summary->amount,2)}}</h3></div></div></div><div class="col-md-3"><div class="card ps-stat"><div class="card-body"><b>Recorded Cost</b><h3>₦{{number_format($summary->cost,2)}}</h3></div></div></div><div class="col-md-3"><div class="card ps-stat"><div class="card-body"><b>kWh</b><h3>{{number_format($summary->kwh,2)}}</h3></div></div></div></div>
<div class="card"><div class="card-body">
<div class="ps-toolbar"><form method="GET" style="display:inline-block;margin-right:12px"><label>Month <input type="month" name="month" value="{{$month}}"></label> <button class="btn btn-primary btn-sm">Apply</button></form>
<a class="btn btn-info btn-sm" href="{{route('admin.power-stats.csv',['month'=>$month])}}">Export CSV</a> <a class="btn btn-info btn-sm" href="{{route('admin.power-stats.pdf',['month'=>$month])}}">Export PDF</a>
<form action="{{route('admin.power-stats.sync')}}" method="POST" style="display:inline-block">@csrf<button class="btn btn-warning btn-sm">Download Now</button></form>
<form action="{{route('admin.power-stats.import')}}" method="POST" enctype="multipart/form-data" style="display:inline-block">@csrf<input type="file" name="file" accept=".csv,.txt" required style="display:inline-block;max-width:220px"><button class="btn btn-success btn-sm">Import CSV</button></form>
</div><p class="ps-sync"><small>Portal sync: {{$sync ? $sync->status.' — '.$sync->started_at.' — '.$sync->message : 'Not run'}}. Automatic sync runs every 14 days after it is enabled in the environment.</small></p>
</div></div>
<div class="card"><div class="card-body"><h4>Monthly Summary by Meter</h4><div class="ps-table-wrap"><table class="table table-striped"><thead><tr><th>Meter / Unit</th><th>Transactions</th><th>Amount</th><th>Cost</th><th>kWh</th></tr></thead><tbody>@foreach($byMeter as $r)<tr><td><b>{{$r->label}}</b></td><td>{{$r->transactions}}</td><td>₦{{number_format($r->amount,2)}}</td><td>₦{{number_format($r->cost,2)}}</td><td>{{number_format($r->kwh,2)}}</td></tr>@endforeach</tbody></table></div></div></div>
<div class="card"><div class="card-body"><h4>Diesel Purchases <small>Monthly cost: ₦{{number_format($diesel,2)}}</small></h4><form action="{{route('admin.power-stats.diesel')}}" method="POST" class="ps-form">@csrf<input class="form-control" type="date" name="purchase_date" required><input class="form-control" type="number" step="0.01" name="litres" placeholder="Litres"><input class="form-control" type="number" step="0.01" name="total_cost" placeholder="Total cost ₦" required><input class="form-control" name="supplier" placeholder="Supplier"><input class="form-control" name="notes" placeholder="Notes"><button class="btn btn-primary">Save Diesel</button></form><p class="ps-comparison">Vending amount less diesel purchase cost: <b>₦{{number_format($summary->amount-$diesel,2)}}</b> (comparison only, not accounting profit).</p></div></div>
<div class="card"><div class="card-body"><h4>All Transaction Columns</h4><div class="ps-table-wrap"><table class="table table-striped table-hover" style="white-space:nowrap"><thead><tr><th>Account</th><th>Meter No</th><th>Unit</th><th>Amount</th><th>Cost</th><th>Token Date</th><th>Tariff</th><th>kWh</th><th>Payment Ref</th><th>Token</th><th>Token Reference</th><th>Details</th></tr></thead><tbody>@foreach($transactions as $r)<tr><td>{{$r->account}}</td><td>{{$r->meter_number}}</td><td><b>{{$r->external_label}}</b></td><td>{{$r->amount}}</td><td>{{$r->cost}}</td><td>{{$r->token_date}}</td><td>{{$r->tariff}}</td><td>{{$r->kwh}}</td><td>{{$r->payment_ref}}</td><td>{{$r->token}}</td><td>{{$r->token_reference}}</td><td><details><summary>View More</summary><pre style="max-width:450px;white-space:pre-wrap">{{json_encode(json_decode($r->raw_fields,true),JSON_PRETTY_PRINT)}}</pre></details></td></tr>@endforeach</tbody></table></div><div class="ps-pagination">{{$transactions->links()}}</div></div></div>
<div class="card"><div class="card-body"><h4>Meter Mapping</h4><form action="{{route('admin.power-stats.meter')}}" method="POST" class="ps-form">@csrf<input class="form-control" name="external_label" placeholder="External label (e.g. AFLOOR1)" required><input class="form-control" name="meter_number" placeholder="Meter number"><input class="form-control" name="unit_name" placeholder="AVM unit name" required><select class="form-control" name="unit_type"><option value="apartment">Apartment</option><option value="boutique">Boutique</option><option value="restaurant">Restaurant</option></select><button class="btn btn-primary">Save Mapping</button></form><table class="table table-striped"><thead><tr><th>External Label</th><th>Meter</th><th>AVM Unit</th><th>Type</th></tr></thead><tbody>@foreach($meters as $meter)<tr><td>{{$meter->external_label}}</td><td>{{$meter->meter_number}}</td><td>{{$meter->unit_name}}</td><td>{{$meter->unit_type}}</td></tr>@endforeach</tbody></table></div></div>
</div>
@endsection
