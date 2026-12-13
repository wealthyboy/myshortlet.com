<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Invoice #{{ $invoice->invoice_number ?? 'INV-0001' }}</title>
    <style>
        @page {
            margin: 10px 10px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 13px;
            color: #333;
            background-color: rgb(248, 245, 244);
            position: relative;
        }

        .invoice-box {
            background-color: rgb(248, 245, 244);
            padding: 40px;
            border-radius: 8px;
        }

        /* HEADER */
        .header {
            width: 100%;
            margin-bottom: 30px;
        }

        .header td {
            vertical-align: top;
        }

        .invoice-meta h4 {
            margin: 0;
        }

        .invoice-due-note {
            margin-top: 2px;
            font-size: 11.5px;
            font-weight: 700;
            line-height: 1.3;
            color: #333;
        }

        .invoice-date {
            display: block;
            margin-top: 1px;
        }

        .logo-block {
            background-color: #342c27;
            width: 95px;
            height: 67px;
        }

        .logo-block img {
            height: 60px;
        }

        /* TABLES */
        table {
            width: 100%;
            border-collapse: collapse;
        }

        .table th,
        .table td {
            border: 1px solid #ddd;
            padding: 8px;
            vertical-align: middle;
        }

        .table thead {
            background-color: #342c27;
            color: #fff;
        }

        /* Center numeric columns */
        .table th:nth-child(2),
        .table th:nth-child(3),
        .table th:nth-child(4),
        .table td:nth-child(2),
        .table td:nth-child(3),
        .table td:nth-child(4) {
            text-align: center;
        }

        /* SUMMARY TABLE */
        .summary-table td {
            padding: 4px 0;
        }

        .summary-table tr:last-child td {
            border-top: 1px solid #000;
            font-weight: bold;
            font-size: 14px;
        }

        .terms {
            margin-top: 25px;
            font-size: 12.5px;
            line-height: 1.4;
            color: #333;
            font-weight: bolder;
        }

        .terms p {
            margin: 0 0 3px 0;
            padding: 0;
        }

        .terms-list {
            margin: 3px 0 0 0;
            padding: 0 0 0 18px;
            list-style-type: disc;
            font-family: DejaVu Sans, sans-serif;
            font-size: 13px;
            line-height: 1.35;
            color: #333;
            font-weight: 400;
        }

        .terms-list li {
            margin: 0;
            padding: 0;
            font-weight: 400;
        }

        .important-notice {
            margin-top: 14px;
            font-family: DejaVu Sans, sans-serif;
            font-size: 13px;
            line-height: 1.5;
            color: #333;
        }

        .important-notice-title {
            margin: 0 0 5px 0;
            font-weight: 700;
        }

        .important-notice-copy {
            margin: 0 0 8px 0;
        }

        .policy-links {
            margin: 6px 0 0 0;
            padding: 0 0 0 18px;
            list-style-type: disc;
            line-height: 1.35;
        }

        .policy-links li {
            margin: 0;
            padding: 0;
        }

        .policy-links a {
            color: #2a231f;
            text-decoration: underline;
            font-family: DejaVu Sans, sans-serif;
            font-size: 13px;
            font-weight: 700;
        }

        .paystack-button {
            display: inline-block;
            margin-top: 10px;
            padding: 10px 16px;
            border-radius: 5px;
            background-color: #342c27;
            color: #ffffff;
            text-decoration: none;
            font-family: DejaVu Sans, sans-serif;
            font-size: 12px;
            font-weight: 700;
        }

        /* FOOTER */
        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 11.5px;
            color: #000;
            border-top: 1px solid #ccc;
            padding: 8px 0;
            background-color: rgb(248, 245, 244);
        }
    </style>
</head>

<body>
    @php
        $paystackPaymentUrl = URL::temporarySignedRoute(
            'invoices.paystack.pay',
            now()->addDays(30),
            ['invoice' => $invoice->id]
        );
    @endphp
    <div class="invoice-box">

        <!-- HEADER -->
        <table class="header">
            <tr>
                <td>
                    <div class="logo-block">
                        <img src="https://avenuemontaigne.ng/images/logo/avm_new.png" alt="Logo">
                    </div>
                </td>
                <td align="right" class="invoice-meta">
                    <h4>Invoice #{{ $invoice->invoice }}</h4>
                    <div class="invoice-due-note">Due: Immediately</div>
                    <small class="invoice-date">Date: {{ \App\Support\AdminDate::date($invoice->created_at) }}</small>
                </td>
            </tr>
        </table>

        <!-- CLIENT & COMPANY INFO -->
        <table style="margin-bottom:20px;">
            <tr>
                <td width="50%">
                    <strong>Client</strong><br>
                    {{ $invoice->full_name }}<br>
                    {{ $invoice->address }}<br>
                    {{ $invoice->email }}<br>
                    {{ $invoice->phone }}
                </td>
                <td width="50%" align="right">
                    <strong>Avenue Montaigne Limited</strong><br>
                    37 Cooper Road, Ikoyi, Lagos<br>
                    info@avenuemontaigne.ng<br>
                    +234 701 897 1322
                </td>
            </tr>
        </table>

        <!-- ITEMS -->
        <table class="table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th width="10%">Night(s)</th>
                    <th width="20%">Rate</th>
                    <th width="20%">Amount</th>
                </tr>
            </thead>
            <tbody>
                @php $subTotal = 0; @endphp
                @foreach($invoice->invoice_items as $item)
                @php
                $qty = floatval($item->quantity);
                $price = floatval($item->price);
                $total = $qty * $price;
                $subTotal += $total;
                $checkin = $item->checkin ? \Carbon\Carbon::parse($item->checkin)->format('D, M d, Y') : '';
                $checkout = $item->checkout ? \Carbon\Carbon::parse($item->checkout)->format('D, M d, Y') : '';
                $nights = $qty > 0 ? "{$qty} night" . ($qty > 1 ? 's' : '') : '';
                @endphp
                <tr>
                    <td>
                        {{ $item->name }}
                    </td>
                    <td>{{ $qty }}</td>
                    <td>{{ $invoice->currency }}{{ number_format($price, 2) }}</td>
                    <td>{{ $invoice->currency }}{{ number_format($total, 2) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>


        @if($invoice->extra_items->count())


        <table style="margin-top: 10px;" class="table">
            <thead>
                <tr>
                    <th>Extra(s) - Item Description</th>
                    <th width="10%">Price</th>
                    <th width="20%">Quantity</th>
                    <th width="20%">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoice->extra_items as $item)
                <tr>
                    <td>
                        {{ $item->name }}
                    </td>
                    <td>{{ $item->price }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ $invoice->currency }}{{ number_format(($item->quantity * $item->price), 2) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>

        @endif


        @php
        $cautionFee = floatval($invoice->caution_fee ?? 0);
        @endphp

        <!-- PAYMENT + SUMMARY SIDE BY SIDE -->
        <table style="width:100%; margin-top:25px;">
            <tr>
                <td width="55%" valign="top">
                    <strong>Payment Details</strong><br>
                    {!! nl2br(e($invoice->payment_info ?: \App\Models\Invoice::defaultPaymentInfo($invoice->currency))) !!}
                    <br><br>
                    <strong>Card Payment</strong><br>
                    <a class="paystack-button" href="{{ $paystackPaymentUrl }}">Click here to pay with card</a>
                </td>
                <td width="45%" valign="top" align="right">
                    <table class="summary-table" align="right" style="width:100%;">
                        <tr>
                            <td><b>Subtotal:</b></td>
                            <td align="right">{{ $invoice->currency }}{{ number_format($subTotal, 2) }}</td>
                        </tr>
                        <tr>
                            <td><b>Discount:</b></td>
                            <td align="right">
                                {{ $invoice->formatted_discount }}
                            </td>
                        </tr>
                        <tr>
                            <td><b>Caution Fee:</b></td>
                            <td align="right">{{ $invoice->currency }}{{ number_format($invoice->caution_fee, 2) }}</td>
                        </tr>
                        <tr>
                            <td><b>Extras:</b></td>
                            <td align="right">{{ $invoice->currency }}{{ number_format($invoice->extra_items->sum('total'), 2) }}</td>
                        </tr>
                        <tr>
                            <td><b>Total:</b></td>
                            <td align="right"><b>{{ $invoice->currency }}{{ number_format($invoice->total, 2) }}</b></td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- TERMS -->
        <div>
            <strong>Terms & Conditions</strong>
        </div>

        @php
            $invoiceDescription = $invoice->description ?? '';

            // These fixed reservation-policy lines are rendered below in one consistent order.
            $linesToRemove = [
                'This invoice is due immediately',
                'Payment confirms reservation.',
                'Payment confirms reservation. 50% cancellation fee applies 48 hours after confirmation.',
                '50% cancellation fee applies 48 hours after confirmation.',
                '50% Cancellation fee may apply, Please read our cancellation policy house rules outlined below',
                '50% Cancellation fee may apply, Please read our cancellation policy & house rules outlined below',
                'If you choose to cancel your reservation and opt for a cash refund, a cancellation fee of 50 percent of the total booking amount will apply.',
                'Caution deposit will be refunded within 5 working days after checkout.',
                'Caution deposit will be refunded within 5-10 working days after checkout.',
                'Please read our house rules and cancellation policy',
            ];

            foreach ($linesToRemove as $lineToRemove) {
                $invoiceDescription = str_replace($lineToRemove, '', $invoiceDescription);
            }

            $invoiceDescription = preg_replace('/^Apartment is non-smoking; smoking in the apartment will result in forfeiture of the caution fee\.\R?/m', '', $invoiceDescription);
            $invoiceDescription = preg_replace('/\n{3,}/', "\n\n", $invoiceDescription);
            $invoiceDescription = trim($invoiceDescription);
        @endphp

        @php
            $termItems = [];

            if ($invoiceDescription !== '') {
                $termItems = preg_split('/\R+/', $invoiceDescription, -1, PREG_SPLIT_NO_EMPTY);
                $termItems = array_values(array_filter(array_map('trim', $termItems)));
            }

            $termItems[] = 'Payment confirms reservation.';
            $termItems[] = 'Caution deposit will be refunded within 5-10 working days after checkout.';
            $termItems[] = '50% Cancellation fee may apply, Please read our cancellation policy & house rules outlined below';
        @endphp

        <ul class="terms-list">
            @foreach($termItems as $termItem)
                <li>{{ $termItem }}</li>
            @endforeach
        </ul>

        <div class="important-notice">
            <p class="important-notice-title">Important notice</p>
            <p class="important-notice-copy">By making payment you acknowledge that you have read and agree to Avenue Montaigne's outlined policies below</p>
            <ul class="policy-links">
                <li><a href="https://avenuemontaigne.ng/pages/cancellation-policy">Cancellation Policy</a></li>
                <li><a href="https://avenuemontaigne.ng/pages/house-rules">House Rules</a></li>
                <li><a href="https://avenuemontaigne.ng/pages/privacy-policy">Privacy Policy</a></li>
                <li><a href="https://avenuemontaigne.ng/pages/terms-conditions">Terms &amp; conditions</a></li>
            </ul>
        </div>

    </div>

    <!-- FOOTER -->
    <div class="footer">
        <strong>&copy; {{ date('Y') }} Avenue Montaigne Limited. All Rights Reserved.</strong>
    </div>
</body>

</html>
