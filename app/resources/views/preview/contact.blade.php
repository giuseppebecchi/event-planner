@php
    $purpose = old('purpose', in_array(request()->query('motivo'), ['trial', 'quote'], true) ? request()->query('motivo') : 'info');
    $contactErrors = $errors->getBag('previewContact');
    $contactFields = [
        'contact_name' => [__('preview.contact_name'), 'text', 'name', 150],
        'email' => [__('preview.contact_email'), 'email', 'email', 255],
        'phone' => [__('preview.contact_phone'), 'tel', 'tel', 32],
        'company_name' => [__('preview.contact_company'), 'text', 'organization', 180],
        'vat_number' => [__('preview.contact_vat'), 'text', null, 32],
    ];
@endphp

<section class="contact" id="contatti" aria-labelledby="contact-title">
    <div class="wrap contact-layout">
        <div class="contact-copy">
            <p class="eyebrow">{{ __('preview.contact_nav') }}</p>
            <h2 id="contact-title">{{ __('preview.contact_head') }} <em>{{ __('preview.contact_tail') }}</em></h2>
            <p>{{ __('preview.contact_intro') }}</p>
            <a class="text-link" href="mailto:info@aurily.app">info@aurily.app</a>
        </div>

        <form class="contact-form" method="post" action="{{ route($previewRoute.'.contact') }}" data-contact-form>
            @csrf
            @if (session('preview_contact_sent'))
                <p class="contact-feedback" role="status" tabindex="-1" data-contact-feedback>
                    {{ session('preview_contact_sent') === 'trial' ? __('preview.contact_trial_sent') : __('preview.contact_sent') }}
                </p>
            @elseif ($contactErrors->any())
                <p class="contact-feedback contact-feedback-error" role="alert" tabindex="-1" data-contact-feedback>{{ __('preview.contact_retry') }}</p>
            @endif

            <label class="contact-field contact-field-wide" for="contact-purpose">
                <span>{{ __('preview.contact_purpose') }}</span>
                <select id="contact-purpose" name="purpose" required data-contact-purpose @if ($contactErrors->has('purpose')) aria-invalid="true" aria-describedby="contact-purpose-error" @endif>
                    @foreach (\App\Models\ContactInquiry::PURPOSES as $value => $label)
                        <option value="{{ $value }}" @selected($purpose === $value)>{{ __($label) }}</option>
                    @endforeach
                </select>
                @error('purpose', 'previewContact')<small id="contact-purpose-error" class="contact-field-error">{{ $message }}</small>@enderror
            </label>
            <p class="contact-hint contact-field-wide" data-trial-help>{{ __('preview.contact_requirement') }}</p>

            @foreach ($contactFields as $field => [$label, $type, $autocomplete, $max])
                <label class="contact-field" for="contact-{{ $field }}" @if (in_array($field, ['company_name', 'vat_number'], true)) data-trial-field @endif>
                    <span>{{ $label }}</span>
                    <input id="contact-{{ $field }}" name="{{ $field }}" type="{{ $type }}" maxlength="{{ $max }}"
                        value="{{ is_string(old($field)) ? old($field) : '' }}" @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
                        @required(in_array($field, ['contact_name', 'email'], true))
                        @if (in_array($field, ['phone', 'company_name', 'vat_number'], true)) data-trial-required @endif
                        @if ($contactErrors->has($field)) aria-invalid="true" aria-describedby="contact-{{ $field }}-error" @endif>
                    @error($field, 'previewContact')<small id="contact-{{ $field }}-error" class="contact-field-error">{{ $message }}</small>@enderror
                </label>
            @endforeach

            <label class="contact-field contact-field-wide" for="contact-message">
                <span>{{ __('preview.contact_message') }}</span>
                <textarea id="contact-message" name="message" rows="4" maxlength="4000" data-contact-message
                    @if ($contactErrors->has('message')) aria-invalid="true" aria-describedby="contact-message-error" @endif>{{ is_string(old('message')) ? old('message') : '' }}</textarea>
                @error('message', 'previewContact')<small id="contact-message-error" class="contact-field-error">{{ $message }}</small>@enderror
            </label>

            <div class="contact-trap" aria-hidden="true"><label>{{ __('preview.contact_trap') }} <input name="website_confirmation" tabindex="-1" autocomplete="off"></label></div>
            <div class="contact-submit contact-field-wide">
                <button class="button button-primary" type="submit" data-contact-submit data-contact-label="{{ __('preview.contact_submit') }}" data-trial-label="{{ __('preview.contact_trial_submit') }}" data-sending-label="{{ __('preview.contact_sending') }}">{{ __('preview.contact_submit') }}</button>
                <p class="contact-hint">{{ __('preview.contact_data') }}</p>
            </div>
        </form>
    </div>
</section>
