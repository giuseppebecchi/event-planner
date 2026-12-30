@php($organization = app(\App\Support\ActiveOrganization::class)->organization)
@if ($organization)
    <footer style="padding:1rem;text-align:center;border-top:1px solid color-mix(in srgb, currentColor 14%, transparent);font-size:.875rem;">
        @if (auth()->user()?->isSuperAdmin())
            <div
                x-data="{ changingCompany: false, activeCompany: @js((string) $organization->id) }"
                style="display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:.5rem;"
            >
                <span>{{ __('Active company') }} ·</span>
                <strong x-bind:style="changingCompany ? 'display: none' : ''">{{ $organization->name }}</strong>
                <x-filament::button
                    size="sm"
                    type="button"
                    x-bind:style="changingCompany ? 'display: none' : ''"
                    x-ref="switchCompanyButton"
                    x-on:click="changingCompany = true"
                    aria-describedby="company-switch-note"
                >
                    {{ __('Switch company') }}
                </x-filament::button>

                <template x-if="changingCompany">
                    <form
                        x-data="{ selectedCompany: activeCompany }"
                        method="POST"
                        action="{{ route('admin.organization.switch') }}"
                        style="display:flex;align-items:center;flex-wrap:wrap;justify-content:center;gap:.5rem;max-width:100%;"
                    >
                        @csrf
                        <select
                            name="organization_id"
                            aria-label="{{ __('Select company') }}"
                            x-model="selectedCompany"
                            x-init="$nextTick(() => $el.focus())"
                            style="border:1px solid color-mix(in srgb, currentColor 30%, transparent);border-radius:.5rem;padding:.35rem;background:transparent;color:inherit;max-width:100%;"
                        >
                            @foreach (\App\Models\Organization::query()->orderBy('name')->get(['id', 'name']) as $option)
                                <option value="{{ $option->id }}" @selected($organization->is($option))>{{ $option->name }}</option>
                            @endforeach
                        </select>
                        <x-filament::button size="sm" type="submit" x-bind:disabled="selectedCompany === activeCompany">
                            {{ __('Confirm change') }}
                        </x-filament::button>
                        <x-filament::button
                            size="sm"
                            color="gray"
                            type="button"
                            x-on:click="const switchButton = $refs.switchCompanyButton; changingCompany = false; $nextTick(() => switchButton.focus())"
                        >
                            {{ __('Cancel') }}
                        </x-filament::button>
                    </form>
                </template>
            </div>
            <p id="company-switch-note" style="margin-top:.375rem;font-size:.75rem;opacity:.75;">
                {{ __('Only SuperAdmins can switch companies.') }}
            </p>
        @else
            <p>{{ __('Active company') }} · <strong>{{ $organization->name }}</strong></p>
        @endif
    </footer>
@endif
