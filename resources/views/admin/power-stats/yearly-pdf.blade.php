<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 32pt; }
        body { color: #1c2934; font: 10pt "DejaVu Sans", sans-serif; }
        h1 { color: #24527a; font-size: 19pt; margin: 12pt 0 5pt; }
        .yearly-period { color: #465568; margin: 0 0 16pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ccd6df; padding: 7pt 6pt; text-align: right; white-space: nowrap; }
        th:first-child { text-align: left; }
        thead th { background: #24527a; color: white; font-size: 9pt; }
        tbody th { font-weight: normal; }
        tbody tr:nth-child(even) { background: #f4f7fa; }
        tfoot { background: #dce8f4; font-weight: bold; }
        .yearly-result { font-size: 12pt; margin: 16pt 0 7pt; }
        .yearly-positive { color: #137047; }
        .yearly-negative { color: #a6251f; }
        .yearly-note { color: #465568; line-height: 1.5; margin: 0; }
    </style>
</head>
<body>
    @include('admin.power-stats.pdf-logo')
    <h1>{{ $title }}</h1>
    <p class="yearly-period">Avenue Montaigne · {{ \App\Support\AdminDate::range($summary['start'], $summary['end']) }}</p>
    @include('admin.power-stats.yearly-table')
</body>
</html>
