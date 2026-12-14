<?php

namespace App\Http\Controllers\Admin\PowerStats;

use App\Http\Controllers\Controller;
use App\Support\AdminDate;
use App\Support\ApartmentMiscellaneousExpenses;
use App\Support\UtilityStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ApartmentMiscellaneousController extends Controller
{
    public function store(Request $request)
    {
        $request->merge(['unit' => is_string($request->input('unit')) ? UtilityStats::normalized($request->input('unit')) : null]);
        $data = $request->validate([
            'unit' => ['required', Rule::in(array_keys(UtilityStats::UNITS))],
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'report_context' => 'nullable|in:utility_monthly',
            'items' => 'required|array|min:1|max:50',
            'items.*.expense_date' => 'required|date_format:Y-m-d|after_or_equal:start_date|before_or_equal:end_date',
            'items.*.description' => 'required|string|max:255',
            'items.*.amount' => ['required', 'numeric', 'min:0.01', 'max:99999999999999.99', 'regex:/^\d+(?:\.\d{1,2})?$/D'],
        ], [
            'items.*.expense_date.required' => 'Each expense needs a date.',
            'items.*.expense_date.after_or_equal' => 'Expense dates must be within the report period.',
            'items.*.expense_date.before_or_equal' => 'Expense dates must be within the report period.',
            'items.*.description.required' => 'Each expense needs a description.',
            'items.*.amount.required' => 'Each expense needs an amount.',
            'items.*.amount.regex' => 'Amounts can have up to two decimal places.',
        ]);

        $now = now();
        $items = array_map(fn (array $item) => [
            'apartment_key' => $data['unit'],
            'expense_date' => $item['expense_date'],
            'description' => $item['description'],
            'amount' => $item['amount'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $data['items']);

        DB::table('apartment_miscellaneous_expenses')->insert(array_values($items));
        $message = count($items) === 1 ? 'Expense saved.' : count($items).' expenses saved.';
        if (!$request->expectsJson()) return back()->with('success', $message);

        $rows = ApartmentMiscellaneousExpenses::forReport(
            'apartment', $data['unit'], $data['start_date'], $data['end_date'],
            ($data['report_context'] ?? null) === 'utility_monthly'
        );
        foreach ($rows as $row) {
            $row->display_date = AdminDate::date($row->expense_date);
        }

        return response()->json(['message' => $message, 'rows' => $rows, 'total' => $rows->sum('amount')], 201);
    }
}
