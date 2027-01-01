@extends('admin.layouts.app')
@section('pagespecificstyles')
<style>
.bill-form .card-header{padding:18px 24px;border-radius:4px 4px 0 0;font-size:20px}.bill-form .card-body{padding:24px}.bill-form .form-group{margin:0 0 22px;padding:0 12px}.bill-form label{display:block;color:#352d28}.bill-form .form-control{border:1px solid #ccc;border-radius:4px;padding:8px 12px;background-image:none;height:44px}.bill-form .remove-item{margin-top:25px}.bill-form small{display:block;margin-top:6px}
</style>
@endsection
@section('content')
<div class="container-fluid bill-form">
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
<h2>{{ $bill->exists ? 'Edit bill' : 'Create bill' }}</h2>
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ $bill->exists ? route('admin.bills.update',$bill) : route('admin.bills.store') }}">
@csrf @if($bill->exists) @method('PUT') @endif
<div class="card"><div class="card-header" style="background:#352d28;color:white">Personal / Company Details</div><div class="card-body">
<div class="row">
<div class="col-md-6 form-group"><label for="recipient_name">Full Name / Company Name</label><input class="form-control" id="recipient_name" name="recipient_name" value="{{ old('recipient_name',$bill->recipient_name) }}" maxlength="200" required></div>
<div class="col-md-6 form-group"><label for="recipient_email">Email override (optional)</label><input class="form-control" type="email" id="recipient_email" name="recipient_email" value="{{ old('recipient_email',$bill->recipient_email) }}"><small>Leave empty to use the selected apartment owner's email.</small></div>
<div class="col-md-6 form-group"><label for="apartment_id">Apartment</label><select class="form-control" id="apartment_id" name="apartment_id" required><option value="">Select apartment</option>@foreach($apartments as $apartment)<option value="{{ $apartment->id }}" data-email="{{ $apartment->owner_email }}" {{ old('apartment_id',$bill->apartment_id)==$apartment->id ? 'selected' : '' }}>{{ $apartment->name }}</option>@endforeach</select><small id="owner-email"></small></div>
<div class="col-md-6 form-group"><label for="charge_type">Charge type</label><select class="form-control" id="charge_type" name="charge_type">@foreach(['estimated_billing'=>'Estimated Billing','service_charge'=>'Service Charge'] as $value=>$label)<option value="{{ $value }}" {{ old('charge_type',$bill->charge_type)==$value ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></div>
<div class="col-md-4 form-group"><label for="starts_on">Billing period start</label><input class="form-control" type="date" id="starts_on" name="starts_on" value="{{ old('starts_on',optional($bill->starts_on)->format('Y-m-d')) }}" required></div>
<div class="col-md-4 form-group"><label for="ends_on">Billing period end</label><input class="form-control" type="date" id="ends_on" name="ends_on" value="{{ old('ends_on',optional($bill->ends_on)->format('Y-m-d')) }}" required></div>
<div class="col-md-4 form-group"><label for="currency">Currency</label><select class="form-control" id="currency" name="currency">@foreach(['NGN','USD'] as $currency)<option {{ old('currency',$bill->currency)==$currency ? 'selected' : '' }}>{{ $currency }}</option>@endforeach</select></div>
</div></div></div>
<div class="card"><div class="card-header" style="background:#352d28;color:white">Bill Items <button class="btn btn-success btn-sm pull-right" type="button" id="add-item">+ Add Item</button></div><div class="card-body">
<div id="bill-items">
@php($rows=old('items',$bill->exists ? collect($bill->items)->map(function($i){return ['description'=>$i['description'],'amount'=>number_format($i['amount_minor']/100,2,'.','')];})->all() : [['description'=>'','amount'=>'']]))
@foreach($rows as $index=>$item)
<div class="row bill-item"><div class="col-md-8 form-group"><label>Description</label><input aria-label="Item description" class="form-control" name="items[{{ $index }}][description]" value="{{ $item['description'] ?? '' }}" maxlength="1000" required></div><div class="col-md-3 form-group"><label>Amount</label><input aria-label="Item amount" class="form-control item-amount" type="number" min="0" max="999999999.99" step="0.01" name="items[{{ $index }}][amount]" value="{{ $item['amount'] ?? '' }}" required></div><div class="col-md-1"><button class="btn btn-danger remove-item" type="button" aria-label="Remove item">Delete</button></div></div>
@endforeach
</div><p class="text-right"><strong>Total: <span id="bill-total">0.00</span></strong></p></div></div>
<button class="btn btn-primary" type="submit">Save bill</button> <a class="btn btn-default" href="{{ route('admin.bills.index') }}">Cancel</a><p>Saving does not send an email. Review and send from Bills.</p>
</form></div>
@endsection
@section('page-scripts')
<script>
(function(){
const items=document.getElementById('bill-items'),currency=document.getElementById('currency');let next=Date.now();
function total(){let cents=0;items.querySelectorAll('.item-amount').forEach(input=>{const v=input.value;if(/^\d+(\.\d{1,2})?$/.test(v)){const p=v.split('.');cents+=Number(p[0])*100+Number((p[1]||'').padEnd(2,'0'));}});document.getElementById('bill-total').textContent=currency.value+' '+(cents/100).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});}
document.getElementById('add-item').addEventListener('click',()=>{if(items.children.length>=100)return;const row=document.createElement('div');row.className='row bill-item';const n=next++;row.innerHTML='<div class="col-md-8 form-group"><label>Description</label><input aria-label="Item description" class="form-control" name="items['+n+'][description]" maxlength="1000" required></div><div class="col-md-3 form-group"><label>Amount</label><input aria-label="Item amount" class="form-control item-amount" type="number" min="0" max="999999999.99" step="0.01" name="items['+n+'][amount]" required></div><div class="col-md-1"><button class="btn btn-danger remove-item" type="button" aria-label="Remove item">Delete</button></div>';items.appendChild(row);});
items.addEventListener('click',e=>{if(e.target.classList.contains('remove-item')&&items.children.length>1){e.target.closest('.bill-item').remove();total();}});items.addEventListener('input',total);currency.addEventListener('change',total);
const apartments=document.getElementById('apartment_id');function email(){const option=apartments.options[apartments.selectedIndex];document.getElementById('owner-email').textContent=option.dataset.email ? 'Owner email: '+option.dataset.email : 'No owner email saved. Enter an email override to send this bill.';}apartments.addEventListener('change',email);email();total();
})();
</script>
@endsection
