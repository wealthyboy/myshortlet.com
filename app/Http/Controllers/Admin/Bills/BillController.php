<?php

namespace App\Http\Controllers\Admin\Bills;

use App\Http\Controllers\Controller;
use App\Models\Apartment;
use App\Models\ApartmentBill;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BillController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'apartment_id' => 'nullable|integer',
            'charge_type' => 'nullable|in:estimated_billing,service_charge',
            'email_status' => 'nullable|in:not_sent,sent,failed',
            'from' => 'nullable|date', 'to' => 'nullable|date',
        ]);
        $query = ApartmentBill::with('apartment');
        foreach (['apartment_id', 'charge_type', 'email_status'] as $key) {
            if (!empty($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (!empty($filters['from'])) {
            $query->whereDate('ends_on', '>=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $query->whereDate('starts_on', '<=', $filters['to']);
        }
        return view('admin.bills.index', [
            'bills' => $query->latest()->paginate(20)->withQueryString(),
            'apartments' => $this->apartments(),
        ]);
    }

    private function apartments()
    {
        return Apartment::orderBy('name')->get(['id', 'name', 'owner_email']);
    }

    public function create()
    {
        return view('admin.bills.form', [
            'bill' => new ApartmentBill(['currency' => 'NGN']),
            'apartments' => $this->apartments(),
        ]);
    }

    public function edit(ApartmentBill $bill)
    {
        abort_if($bill->sent_at !== null, 422, 'Sent bills cannot be edited. Create a new bill for corrections.');
        return view('admin.bills.form', ['bill' => $bill, 'apartments' => $this->apartments()]);
    }

    public function store(Request $request)
    {
        ApartmentBill::create($this->validated($request));
        return redirect()->route('admin.bills.index')->with('success', 'Bill saved. Review it before sending.');
    }

    public function update(Request $request, ApartmentBill $bill)
    {
        // Serialise edits against sending so the attachment always matches the saved bill.
        $lock = Cache::lock('apartment-bill:'.$bill->id, 120);
        if (!$lock->get()) {
            return back()->with('error', 'This bill is being processed. Please try again shortly.');
        }
        try {
            $bill->refresh();
            abort_if($bill->sent_at !== null, 422, 'Sent bills cannot be edited. Create a new bill for corrections.');
            $bill->update($this->validated($request));
        } finally {
            $lock->release();
        }
        return redirect()->route('admin.bills.index')->with('success', 'Bill updated.');
    }

    private function validated(Request $request)
    {
        $data = $request->validate([
            'recipient_name' => 'required|string|max:200',
            'recipient_email' => 'nullable|email|max:254',
            'apartment_id' => 'required|integer|exists:apartments,id,deleted_at,NULL',
            'charge_type' => 'required|in:estimated_billing,service_charge',
            'starts_on' => 'required|date', 'ends_on' => 'required|date|after_or_equal:starts_on',
            'currency' => 'required|in:NGN,USD', 'items' => 'required|array|min:1|max:100',
            'items.*.description' => 'required|string|max:1000',
            'items.*.amount' => 'required|regex:/^\d{1,9}(\.\d{1,2})?$/',
        ]);
        $items = [];
        $total = 0;
        foreach ($data['items'] as $item) {
            // Integer minor units avoid rounding money through floating-point arithmetic.
            $parts = explode('.', (string) $item['amount']);
            $minor = ((int) $parts[0]) * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
            $total += $minor;
            $items[] = ['description' => $item['description'], 'amount_minor' => $minor];
        }
        return array_merge($data, [
            'items' => $items, 'total_minor' => $total,
            'apartment_name' => Apartment::findOrFail($data['apartment_id'])->name,
        ]);
    }

    public function pdf(ApartmentBill $bill)
    {
        return $this->document($bill)->download($bill->reference.'.pdf');
    }

    private function document(ApartmentBill $bill)
    {
        return Pdf::loadView('admin.bills.pdf', compact('bill'))->setPaper('a4');
    }

    public function send(ApartmentBill $bill)
    {
        $lock = Cache::lock('apartment-bill:'.$bill->id, 120);
        if (!$lock->get()) {
            return back()->with('error', 'This bill is being processed. Please try again shortly.');
        }
        try {
            $bill->refresh();
            $email = $bill->deliveryEmail();
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return back()->with('error', 'Enter a valid bill email or add the apartment owner email before sending.');
            }
            try {
                $pdf = $this->document($bill)->output();
                Mail::send('admin.bills.email', compact('bill'), function ($message) use ($bill, $email, $pdf) {
                    $message->to($email)
                        ->subject($bill->title.' · '.$bill->apartment_name.' · '.$bill->reference)
                        ->attachData($pdf, $bill->reference.'.pdf', ['mime' => 'application/pdf']);
                });
            } catch (\Throwable $exception) {
                $bill->update(['email_status' => 'failed']);
                Log::warning('Apartment bill email failed', ['bill_id' => $bill->id, 'exception' => get_class($exception)]);
                return back()->with('error', 'Email failed. You can retry or download the PDF.');
            }
            $bill->update(['email_status' => 'sent', 'sent_to' => $email, 'sent_at' => now()]);
            return back()->with('success', 'Bill sent to '.$email.'.');
        } finally {
            $lock->release();
        }
    }
}
