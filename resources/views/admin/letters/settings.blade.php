@extends('admin.layouts.app')
@section('pagespecificstyles')<link rel="stylesheet" href="{{ asset('backend/css/avm-letters.css') }}">@endsection
@section('content')
<div class="avm-letters"><h2>Letterhead Settings</h2><p>Save AVM's letterhead, signature and stamp here. They will be available when writing letters.</p>
@include('admin.letters.messages')
<div class="letter-layout"><form class="letter-panel" id="letterhead-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.letterhead.update') }}">@csrf @method('PUT')
<h3>Company details</h3>
@foreach(['company_name'=>'Company name','address'=>'Company address','email'=>'Email','phone'=>'Phone','signer_name'=>'Signatory name','signer_title'=>'Job title'] as $field=>$label)
<label for="{{ $field }}">{{ $label }}</label>
@if($field==='address')<textarea class="form-control" name="{{ $field }}" id="{{ $field }}" maxlength="2000">{{ old($field,$settings->$field) }}</textarea>
@else<input class="form-control" id="{{ $field }}" name="{{ $field }}" type="{{ $field==='email' ? 'email':'text' }}" value="{{ old($field,$settings->$field) }}" maxlength="{{ $field==='phone' ? 80 : ($field==='signer_name' ? 180 : ($field==='signer_title' ? 120 : 200)) }}" {{ $field==='company_name' ? 'required' : '' }}>@endif
@endforeach
<h3>Letterhead, signature and stamp</h3><p class="muted">PNG, JPG or WebP, up to 5 MB and 4096 × 4096 pixels. Use an A4 portrait image for the full letterheaded paper. Transparent PNG works best for signatures and stamps.</p>
@foreach(['letterhead'=>'Letterheaded paper','signature'=>'Signature','stamp'=>'Stamp'] as $type=>$label)
<label for="{{ $type }}_file">{{ $label }}</label><input type="file" id="{{ $type }}_file" name="{{ $type }}_file" accept="image/png,image/jpeg,image/webp">
@if($settings->getAttribute($type.'_path'))<img class="asset-preview" src="{{ route('admin.letterhead.asset',$type) }}" alt="Saved {{ $label }}"><label class="check"><input type="checkbox" name="remove_{{ $type }}" id="remove_{{ $type }}" value="1" {{ old('remove_'.$type) ? 'checked':'' }}> Remove saved {{ strtolower($label) }}</label>@endif
@endforeach
<h3>Space for your letter</h3><p class="muted">Adjust these margins to keep writing clear of the printed header and footer.</p><div class="inline-fields">
@foreach(['top_mm'=>['Top (mm)',20,90],'bottom_mm'=>['Bottom (mm)',15,70],'side_mm'=>['Sides (mm)',12,35]] as $field=>$details)<div><label for="{{ $field }}">{{ $details[0] }}</label><input class="form-control" id="{{ $field }}" name="{{ $field }}" type="number" min="{{ $details[1] }}" max="{{ $details[2] }}" value="{{ old($field,$settings->$field) }}" required></div>@endforeach
</div><div class="letter-actions"><button class="btn btn-primary" type="submit">Save settings</button><a class="btn btn-default" href="{{ route('admin.letters.index') }}">Letters</a></div><p class="muted">Previously saved letters keep their original branding. Removing an image here affects new letters.</p>
</form><div class="preview-column"><h3>Live letterhead preview</h3><p class="muted">Sample text shows where your writing will appear. Scroll sideways on smaller screens.</p><div id="letter-preview" class="paper-scroll"></div><p class="preview-warning" id="preview-warning" role="status"></p></div></div>
</div>
@php($previewBranding=$settings->branding())
@php($previewUrls=[])
@foreach(['letterhead','signature','stamp'] as $type)@php($previewUrls[$type]=$settings->getAttribute($type.'_path') ? route('admin.letterhead.asset',$type) : null)@endforeach
@php($previewConfig=['mode'=>'settings','branding'=>$previewBranding,'urls'=>$previewUrls])
<script id="letter-config" type="application/json">@json($previewConfig, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)</script>
@endsection
@section('page-scripts')<script src="{{ asset('backend/js/avm-letters.js') }}"></script>@endsection
