<?php

namespace App\Http\Controllers\Admin\Letters;

use App\Http\Controllers\Controller;
use App\Models\LetterheadSetting;
use App\Support\LetterAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LetterheadController extends Controller
{
    public function edit()
    {
        return view('admin.letters.settings', ['settings' => LetterheadSetting::current()]);
    }

    public function update(Request $request)
    {
        $rules = [
            'company_name' => 'required|string|max:200', 'address' => 'nullable|string|max:2000',
            'email' => 'nullable|email|max:254', 'phone' => 'nullable|string|max:80',
            'signer_name' => 'nullable|string|max:180', 'signer_title' => 'nullable|string|max:120',
            'top_mm' => 'required|integer|between:20,90', 'bottom_mm' => 'required|integer|between:15,70',
            'side_mm' => 'required|integer|between:12,35',
        ];
        foreach (['letterhead', 'signature', 'stamp'] as $type) {
            $rules[$type.'_file'] = 'nullable|image|mimes:png,jpg,jpeg,webp|max:5120|dimensions:max_width=4096,max_height=4096';
            $rules['remove_'.$type] = 'sometimes|boolean';
        }
        $validated = $request->validate($rules);
        $fields = array_intersect_key($validated, array_flip([
            'company_name', 'address', 'email', 'phone', 'signer_name', 'signer_title', 'top_mm', 'bottom_mm', 'side_mm',
        ]));
        $newFiles = [];
        try {
            foreach (['letterhead', 'signature', 'stamp'] as $type) {
                if ($request->boolean('remove_'.$type)) {
                    $fields[$type.'_path'] = null;
                }
                if ($request->hasFile($type.'_file')) {
                    $path = $request->file($type.'_file')->store('assets', 'avm_letters');
                    if (!$path) {
                        throw new \RuntimeException('Unable to save letter asset.');
                    }
                    $newFiles[] = $path;
                    $fields[$type.'_path'] = $path;
                }
            }
            DB::transaction(function () use ($fields) {
                $settings = LetterheadSetting::find(1) ?: new LetterheadSetting;
                $settings->id = 1;
                $settings->fill($fields)->save();
            });
        } catch (\Throwable $exception) {
            Storage::disk('avm_letters')->delete($newFiles);
            throw $exception;
        }
        // Retain previous files: saved letters reference immutable branding snapshots.
        return redirect()->route('admin.letterhead.edit')->with('success', 'Letterhead settings saved. Existing letters keep their saved branding.');
    }

    public function asset($type)
    {
        abort_unless(in_array($type, ['letterhead', 'signature', 'stamp'], true), 404);
        return LetterAssets::response(LetterheadSetting::current()->getAttribute($type.'_path'));
    }
}
