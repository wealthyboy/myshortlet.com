@extends('admin.layouts.app')
@section('content')
<div class="row">
   <div class="col-md-12">
      @if(session('success'))
      <div class="alert alert-success">{{ session('success') }}</div>
      @endif

      @if(session('error'))
      <div class="alert alert-danger">{{ session('error') }}</div>
      @endif
   </div>
   <div class="col-md-12">
      <div class="text-right">

      </div>
   </div>
   <div class="col-md-4">
      <div class="card">
         <div class="card-content">
            <div class="panel panel-default">
               <div class="panel-heading">
                  <h3 class="panel-title"><i class="fa fa-shopping-cart"></i> reservation Details</h3>
               </div>
               <table class="table">
                  <tbody>
                     <tr>
                        <td style="width: 1%;"><button data-toggle="tooltip" title="" class="btn btn-info btn-xs" data-original-title="Store"><i class="fa fa-shopping-cart fa-fw"></i></button></td>
                        <td><a href="" target="_blank">{{ Config('app.name') }}</a></td>
                     </tr>
                     <tr>
                        <td><button data-toggle="tooltip" title="Date Added" class="btn btn-info btn-xs"><i class="fa fa-calendar fa-fw"></i></button></td>
                        <td>{{ \App\Support\AdminDate::timestamp($user_reservation->created_at) }}</td>
                     </tr>
                     <tr>
                        <td><button data-toggle="tooltip" title="Payment Method" class="btn btn-info btn-xs"><i class="fa fa-credit-card fa-fw"></i></button></td>
                        <td>{{ $user_reservation->payment_type }}</td>
                     </tr>
                     <tr>
                        <td>Invoice</td>
                        <td id="invoice" class="text-right">{{ $user_reservation->invoice  }}</td>
                        <td style="width: 1%;" class="text-center"><button disabled="disabled" class="btn btn-success btn-xs"><i class="fa fa-refresh"></i></button>
                        </td>
                     </tr>

                     <tr>
                        <td><button data-toggle="tooltip" title="Payment Method" class="btn btn-info btn-xs"><i class="fa fa-credit-card fa-fw"></i></button></td>
                        <td>

                           <a href="?delete=true&id={{$user_reservation->id}}" class="href">delete</a>
                        </td>
                     </tr>


                  </tbody>
               </table>
            </div>
         </div>
      </div>
   </div>
   <div class="col-md-4">
      <div class="card">
         <div class="card-content">
            <div class="panel panel-default">
               <div class="panel-heading">
                  <h3 class="panel-title"><i class="fa fa-user"></i> Agent Details</h3>
               </div>
               <table class="table">
                  <tbody>
                     <tr>
                        <td style="width: 1%;"><button data-toggle="tooltip" title="Customer" class="btn btn-info btn-xs"><i class="fa fa-user fa-fw"></i></button></td>
                        <td> <a href="" target="_blank">{{ $user_reservation->user->fullname() }}</a></td>
                     </tr>
                     <tr>
                        <td><button data-toggle="tooltip" title="E-Mail" class="btn btn-info btn-xs"><i class="fa fa-envelope-o fa-fw"></i></button></td>
                        <td><a href="">{{ $user_reservation->user->email }}</a></td>
                     </tr>
                     <tr>
                        <td><button data-toggle="tooltip" title="Telephone" class="btn btn-info btn-xs"><i class="fa fa-phone fa-fw"></i></button></td>
                        <td>{{ $user_reservation->user->phone_number }}</td>
                     </tr>
                  </tbody>
               </table>
            </div>
         </div>
      </div>
   </div>
   <div class="col-md-4">
      <div class="card">
         <div class="card-content">
            <a target="_blank" href="{{$user_reservation->guest_user->image }}">
               <img src="{{$user_reservation->guest_user->image }}" alt="" srcset="">
            </a>

         </div>
      </div>
   </div>

   <div class="col-md-12">
      <div class="card">
         <div class="card-content">
            <div class="row">
               <div class="col-sm-8">
                  <h4 class="card-title">Booking dates</h4>
                  <p class="text-muted" style="margin-bottom: 0;">
                     {{ \App\Support\AdminDate::date(optional($user_reservation->reservations->first())->checkin) }}
                     &mdash;
                     {{ \App\Support\AdminDate::date(optional($user_reservation->reservations->first())->checkout) }}
                  </p>
               </div>
               <div class="col-sm-4 text-right">
                  <form method="post" id="hotel-collect-renew">
                     @csrf
                     @include('admin.reservations.hotel-collect', ['booking' => $user_reservation])
                  </form>
                  @if(!$user_reservation->is_cancelled)
                  <a href="{{ route('admin.reservations.edit', ['reservation' => $user_reservation->id]) }}" class="btn btn-rose">
                     <i class="material-icons">edit_calendar</i> Edit booking
                  </a>
                  @endif
               </div>
            </div>
         </div>
      </div>
   </div>

   <div class="col-md-12">

      @if($user_reservation->reservations[0]->extension_date)

      <div class="card">
         <div class="card-content">
            <div class="">
               <h5 class="card-title">{{ \App\Support\AdminDate::date($user_reservation->reservations[0]->extension_date) }}</h5>
            </div>
         </div>
      </div>
      @endif

   </div>
   <div class="col-md-12">
      <div class="card">
         <div class="card-header card-header-icon" data-background-color="rose">
            <i class="material-icons">assignment</i>
         </div>

         <div class="card-content">
            <h4 class="card-title">Booking Details</h4>
            <div class="table-responsive">
               <table class="table table-bordered">

                  <tr>
                     <td valign="top" align="center">
                        <table class="tableTxt" width="252" cellspacing="0" cellpadding="0" border="0" align="left">
                           <tr>
                              <td>
                                 <h4>Guests</h4>
                                 <div>
                                    <b>Name:</b> {{$user_reservation->guest_user->name }} {{ $user_reservation->guest_user->last_name}}
                                 </div>
                                 <div>
                                    <b>Email:</b> {{$user_reservation->guest_user->email }}
                                 </div>
                                 <div>
                                    <b>Phone Number:</b> {{$user_reservation->guest_user->phone_number }}
                                 </div>
                              </td>
                           </tr>

                           <tr>
                              <td colspan="3" style="font-size:0;line-height:0;" height="25"></td>
                           </tr>
                        </table>
                     </td>
                  </tr>
               </table>


               <div class="card-content">

                  <h2>Apartment</h2>
                  <table class="table table-shopping">
                     <thead>
                        <tr>
                           <th class="th-description">Apartment name</th>
                           <th class="text-left">Check-in</th>
                           <th class="text-left">Check-out</th>
                           <th class="text-right">Price</th>
                           <th class="text-right">Nights</th>
                           <th class="text-right">Amount</th>
                           <th class="text-right"></th>

                        </tr>
                     </thead>
                     <tbody>
                        @foreach ( $user_reservation->reservations as $reservation )
                        <tr>

                           <td class="td-name">
                              <a href="">{{ optional($reservation->apartment)->name ?? optional($reservation->attribute)->name }}</a>
                              <br><small></small>
                           </td>

                           <td>{{ \App\Support\AdminDate::date($reservation->checkin) }}</td>
                           <td class="text-center">{{ \App\Support\AdminDate::date($reservation->checkout) }}</td>


                           <td class="td-number text-right">
                              {{ $user_reservation->currency ?? $reservation->currency ?? '₦' }}{{ number_format($reservation->price) }}
                           </td>
                           <td class="td-number">
                              {{ $reservation->checkin->diffInDays($reservation->checkout); }}
                           </td>
                           <td class="td-number">
                              <small>{{ $user_reservation->currency ?? $reservation->currency ?? '₦' }}</small>{{ number_format(data_get($reservation->pricing_snapshot, 'accommodation_total', data_get($user_reservation->pricing_snapshot, 'accommodation_total', $reservation->price * max(1, (int) $reservation->length_of_stay)))) }}
                           </td>

                           <td class="td-number">
                              <a href="?delete=true&id={{ $user_reservation->id}}">delete</a>
                           </td>
                        </tr>
                        @endforeach
                     </tbody>
                  </table>
                  <table class="table ">
                     <tfoot>
                        <tr>
                           <td colspan="6" class="text-right">Sub-Total</td>
                           <td class="text-right"><small>{{ $user_reservation->currency ?? $reservation->currency ?? '₦' }}</small>{{ number_format($user_reservation->original_amount)  }}</td>
                        </tr>
                        <tr>
                           <td colspan="6" class="text-right">Coupon</td>
                           <td class="text-right"> &nbsp; {{ $user_reservation->coupon ?  $user_reservation->coupon.'  -%'. optional($user_reservation->voucher())->amount . 'off'  : '---' }}</td>
                        </tr>

                        <tr>
                           <td colspan="6" class="text-right">Total</td>
                           <td class="text-right">{{ $user_reservation->currency ?? $reservation->currency ?? '₦' }}{{ number_format($user_reservation->total) }}</td>
                        </tr>
                     </tfoot>
                  </table>
               </div>
            </div>
         </div>
      </div>
   </div>
   @section('page-scripts')
   <script src="{{ asset('ckeditor/ckeditor.js') }}"></script>
   <script src="{{ asset('backend/js/products.js') }}"></script>
   <script src="{{ asset('backend/js/uploader.js') }}"></script>
   @stop
   <!-- end row -->
   @endsection
   @section('inline-scripts')




   $(".update_status").on('change',function(e){
   let self = $(this)
   if(self.val() == '') return;

   let value = self.parent().find(".p-v-id").val()
   var payLoad = { reservationed_product_id: value,status: self.val()}
   $.ajax({
   type: "POST",
   url: "/admin/update/reservationed_product/status",
   data: payLoad,
   }).done(function(response){
   console.log(response)
   })
   })
   @stop
