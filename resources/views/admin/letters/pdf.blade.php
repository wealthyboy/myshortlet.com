@php($top=(int)($branding['top_mm'] ?? 52))
@php($bottom=(int)($branding['bottom_mm'] ?? 32))
@php($side=(int)($branding['side_mm'] ?? 17))
<!doctype html><html><head><meta charset="utf-8"><style>
@page{size:A4;margin:{{ $top }}mm {{ $side }}mm {{ $bottom }}mm}body{margin:0;font-family:DejaVu Serif,serif;font-size:11pt;line-height:1.7;color:#352d28;word-wrap:break-word}.letterhead{position:fixed;top:-{{ $top }}mm;left:-{{ $side }}mm;width:210mm;height:297mm;z-index:-1}.sender{text-align:right;white-space:pre-line;margin-bottom:3mm}.date{text-align:right;margin-bottom:8mm}.recipient{white-space:pre-line;margin-bottom:8mm}.subject{font-weight:bold;text-decoration:underline;margin-bottom:7mm}p{margin:0 0 .8em}h2{font-size:1.4em}h3{font-size:1.2em}ul,ol{padding-left:2em}blockquote{border-left:3px solid #ccc;padding-left:1em}.closing{margin-top:8mm;page-break-inside:avoid}.signature{max-width:38mm;max-height:17mm;margin:2mm 5mm 2mm 0;vertical-align:middle}.stamp{max-width:30mm;max-height:24mm;vertical-align:middle}.fallback{font:bold 18pt DejaVu Sans,sans-serif;border-bottom:2px solid #352d28;padding-bottom:4mm;margin-bottom:6mm}
</style></head><body>
@if($letterhead)<img class="letterhead" src="{{ $letterhead }}" alt="">@else<div class="fallback">{{ $branding['company_name'] }}</div>@endif
<div class="sender">{{ $branding['company_name'] }}@if(!empty($branding['address']))<br>{{ $branding['address'] }}@endif @if(!empty($branding['email']))<br>{{ $branding['email'] }}@endif @if(!empty($branding['phone']))<br>{{ $branding['phone'] }}@endif</div>
<div class="date">{{ $letter->date->format('j F Y') }}</div><div class="recipient">{{ $letter->recipient }}</div><div class="subject">{{ $letter->subject }}</div>
<div class="body">{!! \App\Support\LetterBody::html($letter->body) !!}</div>
<div class="closing"><div>{{ $letter->closing }}</div>@if($signature)<img class="signature" src="{{ $signature }}" alt="Signature">@endif @if($stamp)<img class="stamp" src="{{ $stamp }}" alt="Stamp">@endif<div><strong>{{ $letter->signer_name ?: ($branding['signer_name'] ?? '') }}</strong></div><div>{{ $letter->signer_title ?: ($branding['signer_title'] ?? '') }}</div></div>
</body></html>
