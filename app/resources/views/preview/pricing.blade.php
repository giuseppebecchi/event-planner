@php
    $formatPrice = static function ($value) use ($language): string {
        $amount = \Illuminate\Support\Number::format($value, precision: (float) $value === floor((float) $value) ? 0 : 2, locale: $language->value);

        return $language === \App\Support\Language::Italian ? $amount.' €' : '€'.$amount;
    };
@endphp

<section class="pricing" id="piani" aria-labelledby="pricing-title">
    <div class="wrap">
        <div class="pricing-heading">
            <div>
                <p class="eyebrow">{{ __('preview.pricing_eye') }}</p>
                <h2 id="pricing-title">{{ __('preview.pricing_head') }} <em>{{ __('preview.pricing_tail') }}</em></h2>
                <p>{{ __('preview.pricing_copy') }}</p>
            </div>
            @if ($plans->isNotEmpty())
                <fieldset class="billing">
                    <legend class="sr-only">{{ __('preview.pricing_frequency') }}</legend>
                    <label><input id="billing-monthly" type="radio" name="billing" value="monthly" checked><span>{{ __('preview.pricing_monthly') }}</span></label>
                    <label><input id="billing-annual" type="radio" name="billing" value="annual"><span>{{ __('preview.pricing_annual') }}</span></label>
                </fieldset>
            @endif
        </div>

        @if ($plans->isEmpty())
            <p class="plans-empty">{{ __('preview.pricing_empty') }}</p>
        @else
            <div class="plan-grid">
                @foreach ($plans as $plan)
                    @php
                        $description = 'preview.plan_'.$plan->name;
                        $annualSaving = round((float) $plan->monthly_price * 12 - (float) $plan->annual_price, 2);
                    @endphp
                    <article @class(['plan-card', 'plan-featured' => $plan->name === 'Studio'])>
                        <h3>{{ $plan->name }}</h3>
                        @if (Lang::has($description))
                            <p class="plan-description">{{ __($description) }}</p>
                        @endif
                        <div class="plan-price billing-monthly"><strong>{{ $formatPrice($plan->monthly_price) }}</strong><span>{{ __('preview.pricing_month') }}</span></div>
                        <div class="plan-price billing-annual"><strong>{{ $formatPrice($plan->annual_price) }}</strong><span>{{ __('preview.pricing_year') }}</span></div>
                        @if ($annualSaving > 0)
                            <p class="annual-saving billing-monthly">{{ __('preview.pricing_billed_annual', ['price' => $formatPrice($plan->annual_price)]) }}</p>
                            <p class="annual-saving billing-annual">{{ __('preview.pricing_saving', ['price' => $formatPrice($annualSaving)]) }}</p>
                        @endif
                        <div class="plan-capacity">
                            <x-heroicon-o-folder-open aria-hidden="true" />
                            <span>{{ match ($plan->max_active_projects) {
                                null => __('preview.pricing_unlimited_projects'),
                                0 => __('preview.pricing_zero_projects'),
                                default => trans_choice('preview.pricing_project_count', $plan->max_active_projects),
                            } }}</span>
                        </div>
                        <div class="plan-capacity">
                            <x-heroicon-o-user-group aria-hidden="true" />
                            <span>{{ $plan->max_admin_users === null
                                ? __('preview.pricing_unlimited_admins')
                                : trans_choice('preview.pricing_admin_count', $plan->max_admin_users) }}</span>
                        </div>
                        @if (in_array($plan->name, ['Studio', 'Agency'], true))
                            <div class="plan-access">
                                <strong>{{ __('preview.pricing_access') }}</strong>
                                <p>{{ __('preview.pricing_access_copy') }}</p>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
            <p class="pricing-note">{{ __('preview.pricing_active_note') }}</p>
        @endif

        <div class="pricing-options">
            <article class="pricing-option">
                <x-heroicon-o-clock aria-hidden="true" />
                <h3>{{ __('preview.pricing_trial_head') }}</h3>
                <p>{{ __('preview.pricing_trial_copy') }}</p>
                <a class="text-link" href="{{ route($previewRoute, ['motivo' => 'trial']) }}#contatti" data-contact-link="trial">{{ __('preview.trial_link') }} <span aria-hidden="true">→</span></a>
            </article>
            <article class="pricing-option">
                <x-heroicon-o-building-office-2 aria-hidden="true" />
                <h3>{{ __('preview.pricing_custom_head') }}</h3>
                <p>{{ __('preview.pricing_custom_copy') }}</p>
                <a class="text-link" href="{{ route($previewRoute, ['motivo' => 'quote']) }}#contatti" data-contact-link="quote">{{ __('preview.pricing_custom_link') }} <span aria-hidden="true">→</span></a>
            </article>
        </div>
    </div>
</section>
