@extends('admin.layouts.app')
@section('pagespecificstyles')
<link rel="stylesheet" href="{{ asset('vendor/quill/quill.snow.css') }}"><link rel="stylesheet" href="{{ asset('backend/css/avm-letters.css') }}">
@endsection
@section('content')
<div class="avm-letters"><h2>{{ $letter->exists ? 'Edit Letter · '.$letter->reference : 'Write Letter' }}</h2>
@include('admin.letters.messages')
<div class="letter-layout"><form class="letter-panel" id="letter-form" method="POST" action="{{ $letter->exists ? route('admin.letters.update',$letter) : route('admin.letters.store') }}">@csrf @if($letter->exists)@method('PUT')@endif
<h3>1. From AVM</h3>
<div id="sender-details" style="white-space:pre-line"></div><a href="{{ route('admin.letterhead.edit') }}">Manage letterhead, signature and stamp</a>
@if($letter->exists)<label class="check"><input id="use_current_branding" name="use_current_branding" type="checkbox" value="1" {{ old('use_current_branding') ? 'checked':'' }}> Use the latest letterhead settings for this letter</label><p class="muted">Leave unchecked to keep this letter's saved branding.</p>@endif
<h3>2. To</h3><label for="recipient">Recipient company and address</label><textarea class="form-control" id="recipient" name="recipient" maxlength="2000" required placeholder="The Managing Director&#10;Company name&#10;Street address&#10;City, State">{{ old('recipient',$letter->recipient) }}</textarea>
<h3>3. Write your letter</h3><label for="date">Date</label><input class="form-control" type="date" name="date" id="date" value="{{ old('date',optional($letter->date)->format('Y-m-d')) }}" required>
<label for="subject">Subject</label><input class="form-control" id="subject" name="subject" maxlength="250" value="{{ old('subject',$letter->subject) }}" required>
<label for="letter-body">Letter body</label><textarea class="form-control" id="letter-body" name="body" maxlength="30000" required>{{ old('body',$letter->body) }}</textarea><div id="rich-editor" hidden></div><p class="muted" id="editor-status" role="status">Formatting tools are loading.</p>
<h3>4. Signature and stamp</h3>
<input type="hidden" name="show_signature" value="0"><label class="check"><input type="checkbox" name="show_signature" id="show_signature" value="1" {{ old('show_signature',$letter->show_signature) ? 'checked':'' }}> Include saved signature</label>
<input type="hidden" name="show_stamp" value="0"><label class="check"><input type="checkbox" name="show_stamp" id="show_stamp" value="1" {{ old('show_stamp',$letter->show_stamp) ? 'checked':'' }}> Include saved stamp</label><p class="muted" id="asset-status"></p>
<label for="closing">Closing</label><input class="form-control" name="closing" id="closing" maxlength="100" value="{{ old('closing',$letter->closing) }}">
<details><summary>Change signatory name or title (optional)</summary><label for="signer_name">Signatory name</label><input class="form-control" id="signer_name" name="signer_name" maxlength="180" value="{{ old('signer_name',$letter->signer_name) }}" placeholder="Use saved signatory"><label for="signer_title">Job title</label><input class="form-control" id="signer_title" name="signer_title" maxlength="120" value="{{ old('signer_title',$letter->signer_title) }}" placeholder="Use saved job title"></details>
<div class="letter-actions"><button class="btn btn-primary" type="submit">Save Letter</button>@if($letter->exists)<a class="btn btn-default" href="{{ route('admin.letters.pdf',$letter) }}" id="pdf-download">Download saved PDF</a>@endif<a class="btn btn-default" href="{{ route('admin.letters.index') }}">All Letters</a></div><p class="muted" id="save-status">Save changes before downloading. PDF downloads always use the saved letter.</p>
</form><div class="preview-column"><h3>Live Preview · A4</h3><p class="muted">Updates as you type. Scroll to see each page; the PDF may wrap text slightly differently.</p><div id="letter-preview" class="paper-scroll"></div><p class="preview-warning" id="preview-warning" role="status"></p></div></div></div>
@php($currentBranding=$settings->branding())
@php($savedBranding=$letter->exists ? $letter->branding : $currentBranding)
@php($currentUrls=[])
@php($savedUrls=[])
@foreach(['letterhead','signature','stamp'] as $type)
@php($currentUrls[$type]=!empty($currentBranding[$type.'_path']) ? route('admin.letterhead.asset',$type) : null)
@php($savedUrls[$type]=!empty($savedBranding[$type.'_path']) && $letter->exists ? route('admin.letters.asset',[$letter,$type]) : ($letter->exists ? null : $currentUrls[$type]))
@endforeach
@php($previewConfig=['mode'=>'editor','branding'=>$savedBranding,'urls'=>$savedUrls,'currentBranding'=>$currentBranding,'currentUrls'=>$currentUrls,'body'=>\App\Support\LetterBody::html(old('body',$letter->body))])
<script id="letter-config" type="application/json">@json($previewConfig, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)</script>
@endsection
@section('page-scripts')<script src="{{ asset('vendor/quill/quill.js') }}"></script><script src="{{ asset('backend/js/avm-letters.js') }}"></script>@endsection
