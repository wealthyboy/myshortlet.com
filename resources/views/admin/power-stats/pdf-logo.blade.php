@php $avmReportLogo = public_path('images/logo/163448147916177879721613642838AVENUE-MONTAIGNE-PNG-BLACK3.png'); @endphp
@if(is_readable($avmReportLogo))
<img alt="Avenue Montaigne" style="display:block;width:200px;height:auto;margin:0 0 6px"
     src="data:image/png;base64,{{ base64_encode(file_get_contents($avmReportLogo)) }}">
@endif
