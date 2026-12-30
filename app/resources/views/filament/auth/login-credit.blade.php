@php($profile = app(\App\Support\CompanyProfile::class))
@php($creditLogo = $profile->brandingUrl('company-credit-logo'))
<div class="fi-login-credit">
    <p class="fi-login-credit-kicker">{{ __('Project by') }}</p>
    <p class="fi-login-credit-name">{{ $profile->organization->name }}</p>
    @if ($creditLogo)
        <img src="{{ $creditLogo }}" alt="{{ $profile->organization->name }}" class="fi-login-credit-logo">
    @endif
</div>
