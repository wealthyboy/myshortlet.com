<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @include('admin.power-stats.yearly-highlights')
    <style>
        @page { margin: 32pt; }
        body { color: #1c2934; font: 10pt "DejaVu Sans", sans-serif; }
        h1 { color: #24527a; font-size: 19pt; margin: 12pt 0 5pt; }
        .yearly-period { color: #465568; margin: 0 0 12pt; }
        table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 9pt; line-height: 1.3; }
        th, td { border: 1px solid #ccd6df; padding: 3pt 5pt; text-align: right; overflow-wrap: break-word; }
        th:first-child { text-align: left; }
        thead th { width: 13%; background: #24527a; color: white; }
        thead th:first-child { width: 14%; }
        thead th:nth-child(2) { width: 10%; }
        thead th:nth-child(3) { width: 11%; }
        tbody th { font-weight: normal; }
        tbody tr:nth-child(even) { background: #f4f7fa; }
        tfoot { display: table-row-group; background: #dce8f4; font-weight: bold; }
        .yearly-result { font-size: 12pt; margin: 10pt 0 6pt; page-break-inside: avoid; }
        .yearly-note { color: #465568; font-size: 9pt; line-height: 1.4; margin: 0; }
    </style>
</head>
<body>
    @include('admin.power-stats.pdf-logo')
    <h1>{{ $title }}</h1>
    <p class="yearly-period">Avenue Montaigne · {{ \App\Support\AdminDate::range($summary['start'], $summary['end']) }}</p>
    @include('admin.power-stats.yearly-table')
</body>
</html>
