<!doctype html>
<html lang="{{ $document->language }}">
<head>
    <meta charset="utf-8">
    <title>{{ $document->title }}</title>
    <style>
        @page { margin: 34pt 48pt 46pt; }
        body { font: 10pt/1.36 "DejaVu Sans", sans-serif; color: #233239; }
        header { padding-bottom: 8pt; border-bottom: 1pt solid #abc2b3; color: #3f5b50; font-size: 9pt; font-weight: bold; letter-spacing: 1.4pt; }
        footer { position: fixed; bottom: -27pt; left: 0; right: 0; padding-top: 6pt; border-top: 1pt solid #cdd8d1; font-size: 8pt; color: #46595f; }
        h2, h3, h4 { color: #253e4a; page-break-after: avoid; }
        h2 { font: 21pt/1.2 "DejaVu Serif", serif; margin: 14pt 0 8pt; }
        h3 { font-size: 11pt; margin: 11pt 0 4pt; }
        h4 { font-size: 10pt; margin: 9pt 0 4pt; }
        p { margin: 0 0 6pt; }
        ul, ol { padding-left: 17pt; margin: 5pt 0 8pt; }
        li { margin-bottom: 4pt; }
        a { color: #3b6253; }
    </style>
</head>
<body>
    <header>AURILY</header>
    <footer>{{ $document->title }} · {{ $document->language === 'it' ? 'Versione' : 'Version' }} {{ $document->version }}</footer>
    {!! $content !!}
</body>
</html>
