<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Visual proposal') }} · {{ $name }}</title>
    <style>
        @page { margin: 22pt 29pt 19pt; }
        body { font-family: DejaVu Sans, sans-serif; color: #333c30; font-size: 9pt; margin: 0; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .header, .caption { width: 100%; border-collapse: collapse; }
        .header { margin-bottom: 12pt; }
        .caption { margin-top: 9pt; }
        .right { text-align: right; }
        .label { font-size: 8pt; color: #687560; text-transform: uppercase; letter-spacing: 2pt; font-weight: bold; }
        .name { font-family: DejaVu Serif, serif; font-size: 22pt; margin: 3pt 0 0; }
        .photo { width: 100%; height: 426pt; text-align: center; background: #f3efe6; }
        .photo img { max-width: 100%; max-height: 426pt; vertical-align: middle; }
        .caption strong { font-family: DejaVu Serif, serif; font-size: 13pt; font-weight: normal; }
        .swatch { display: inline-block; height: 10pt; width: 17pt; margin-left: 3pt; }
        .footer { margin-top: 7pt; font-size: 7pt; color: #6f7267; }
    </style>
</head>
<body>
@foreach($visuals as $visual)
    <section class="page">
        <table class="header">
            <tr>
                <td><div class="label">{{ __('Visual proposal') }}</div><div class="name">{{ $name }}</div></td>
                <td class="right">{{ $venue }}<br>{{ $loop->iteration }} / {{ $loop->count }}</td>
            </tr>
        </table>
        <div class="photo"><img src="{{ $visual['image'] }}" alt=""></div>
        <table class="caption">
            <tr>
                <td><strong>{{ $visual['title'] }}</strong></td>
                <td class="right">
                    @foreach($visual['palette'] as $color)
                        @if(preg_match('/^#[a-f0-9]{6}$/i', $color))
                            <span class="swatch" style="background-color: {{ $color }}"></span>
                        @endif
                    @endforeach
                </td>
            </tr>
        </table>
        <div class="footer">{{ __('Concept setup · the items shown are indicative.') }}</div>
    </section>
@endforeach
</body>
</html>
