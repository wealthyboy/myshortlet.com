<?php

namespace App\Http\Controllers\Admin\Letters;

use App\Http\Controllers\Controller;
use App\Models\LetterheadSetting;
use App\Models\OfficialLetter;
use App\Support\LetterAssets;
use App\Support\LetterBody;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LetterController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['search' => 'nullable|string|max:200']);
        $query = OfficialLetter::query();
        if (!empty($data['search'])) {
            $query->where(function ($q) use ($data) {
                $q->where('subject', 'like', '%'.$data['search'].'%')->orWhere('recipient', 'like', '%'.$data['search'].'%');
            });
        }
        return view('admin.letters.index', ['letters' => $query->latest()->paginate(20)->withQueryString()]);
    }

    public function create()
    {
        return $this->editor(new OfficialLetter([
            'date' => now()->timezone('Africa/Lagos')->toDateString(), 'closing' => 'Yours faithfully,',
            'show_signature' => true, 'show_stamp' => true,
        ]));
    }

    public function edit(OfficialLetter $letter)
    {
        return $this->editor($letter);
    }

    private function editor(OfficialLetter $letter)
    {
        return view('admin.letters.editor', ['letter' => $letter, 'settings' => LetterheadSetting::current()]);
    }

    private function validated(Request $request, OfficialLetter $letter)
    {
        $data = $request->validate([
            'date' => 'required|date', 'recipient' => 'required|string|max:2000',
            'subject' => 'required|string|max:250', 'body' => 'required|string|max:30000',
            'closing' => 'nullable|string|max:100', 'signer_name' => 'nullable|string|max:180',
            'signer_title' => 'nullable|string|max:120', 'show_signature' => 'required|boolean',
            'show_stamp' => 'required|boolean', 'use_current_branding' => 'sometimes|boolean',
        ]);
        $data['body'] = LetterBody::html($data['body']);
        if (trim(html_entity_decode(strip_tags($data['body']), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\xc2\xa0") === '') {
            throw ValidationException::withMessages(['body' => 'Please enter the letter body.']);
        }
        $data['closing'] = $data['closing'] ?? '';
        $data['branding'] = !$letter->exists || $request->boolean('use_current_branding')
            ? LetterheadSetting::current()->branding() : $letter->branding;
        unset($data['use_current_branding']);
        return $data;
    }

    public function store(Request $request)
    {
        $letter = OfficialLetter::create($this->validated($request, new OfficialLetter) + ['created_by' => optional($request->user())->id]);
        return redirect()->route('admin.letters.edit', $letter)->with('success', 'Letter saved. You can download its PDF.');
    }

    public function update(Request $request, OfficialLetter $letter)
    {
        $letter->update($this->validated($request, $letter));
        return redirect()->route('admin.letters.edit', $letter)->with('success', 'Letter updated.');
    }

    public function asset(OfficialLetter $letter, $type)
    {
        abort_unless(in_array($type, ['letterhead', 'signature', 'stamp'], true), 404);
        return LetterAssets::response($letter->branding[$type.'_path'] ?? null);
    }

    public function pdf(OfficialLetter $letter)
    {
        $branding = $letter->branding;
        $letterhead = LetterAssets::data($branding['letterhead_path'] ?? null);
        $signature = $letter->show_signature ? LetterAssets::data($branding['signature_path'] ?? null) : null;
        $stamp = $letter->show_stamp ? LetterAssets::data($branding['stamp_path'] ?? null) : null;
        return Pdf::loadView('admin.letters.pdf', compact('letter', 'branding', 'letterhead', 'signature', 'stamp'))
            ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Serif'])
            ->setPaper('a4')->download($letter->reference.'.pdf');
    }
}
