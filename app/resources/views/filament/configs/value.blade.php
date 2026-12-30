@php
    $record = $getRecord();
@endphp
<div style="padding:8px 12px;">
    @if ($record->type === \App\Models\Config::TYPE_PALETTE)
        @php
            $colors = \App\Support\PdfPalettes::colors($record->text);
            $selected = \App\Support\PdfPalettes::selected($record->text);
            $name = \App\Support\PdfPalettes::LABELS[$selected] ?? 'Custom palette';
        @endphp
        @include('filament.configs.palette-card', ['name' => $name, 'colors' => $colors])
    @elseif ($record->type === \App\Models\Config::TYPE_COLOR)
        <span style="display:flex;align-items:center;gap:8px;">
            @if (preg_match('/^#[0-9a-f]{6}$/i', $record->text ?? ''))
                <span style="width:28px;height:28px;border:1px solid #0002;border-radius:7px;background:{{ $record->text }};"></span>
            @endif
            <span>{{ $record->text }}</span>
        </span>
    @elseif ($record->type === \App\Models\Config::TYPE_IMAGE && filled($record->img))
        @if (str_contains($record->img, '/private-configs/'))
            <span>{{ __('Private image') }}</span>
        @else
            <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($record->img) }}" target="_blank" rel="noopener noreferrer">
                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($record->img) }}" alt="{{ $record->label }}" style="display:block;width:auto;height:64px;max-width:180px;object-fit:contain;object-position:left;">
            </a>
        @endif
    @elseif ($record->type === \App\Models\Config::TYPE_TEXT)
        {{ \Illuminate\Support\Str::limit($record->text, 80) }}
    @endif
</div>
