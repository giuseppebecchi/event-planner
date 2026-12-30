<div class="pdf-paper"></div>
<div class="company-header">
    <table><tr>
        @if ($company['logo_data_uri'])
            <td class="company-logo-cell"><img class="company-logo" src="{{ $company['logo_data_uri'] }}" alt="Company logo"></td>
        @endif
        <td class="company-identity">
            <div class="company-name">{{ $company['legal_name'] }}</div>
            <div class="company-address">{{ $company['address'] }}</div>
        </td>
    </tr></table>
</div>
<div class="company-footer">
    <div class="company-contacts">
        @if ($company['email'])
            {{ $company['email'] }}
        @endif
        @if ($company['phone'])
            {{ $company['email'] ? ' · ' : '' }}{{ $company['phone'] }}
        @endif
        @if ($company['whatsapp_url'])
            &nbsp; · &nbsp;<a href="{{ $company['whatsapp_url'] }}">WhatsApp {{ $company['whatsapp'] }}</a>
        @endif
    </div>
    @if ($company['contact_notes'])
        <div class="company-note">{{ $company['contact_notes'] }}</div>
    @endif
    @if ($company['social_links'])
        <div class="company-socials">
            @foreach ($company['social_links'] as $social)
                <a href="{{ $social['url'] }}">{{ $social['label'] }}</a>
            @endforeach
        </div>
    @endif
    <div class="company-page">{{ __('Page') }} </div>
    @if (isset($generatedAt))
        <div class="company-generated">Generated on {{ $generatedAt->format('F j, Y \a\t H:i') }}</div>
    @endif
</div>
