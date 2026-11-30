<span style="display:block;min-width:180px;padding:12px;border:1px solid #e4ddd5;border-radius:12px;background:{{ $colors['paper'] ?? '#ffffff' }};">
    <span style="display:block;color:{{ $colors['primary'] ?? '#333333' }};font-weight:600;">{{ $name }}</span>
    <span style="display:flex;gap:5px;margin-top:10px;">
        @foreach ($colors as $color)
            <span title="{{ $color }}" style="display:block;width:25px;height:25px;border-radius:50%;border:1px solid #0002;background:{{ $color }};"></span>
        @endforeach
    </span>
</span>
