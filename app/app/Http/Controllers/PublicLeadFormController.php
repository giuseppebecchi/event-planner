<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use App\Notifications\SurveyFilledNotification;
use App\Support\CompanyProfile;
use App\Support\LeadQuestionnaire;
use App\Support\LeadQuestionnaireImageProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicLeadFormController extends Controller
{
    public function show(string $hashId): View
    {
        $lead = $this->resolveLead($hashId);

        $company = CompanyProfile::forRecord($lead)->settings();

        if ($lead->form_completed_at) {
            return view('public.forms.lead-questionnaire-success', [
                'lead' => $lead,
                'company' => $company,
                'alreadySubmitted' => true,
            ]);
        }

        return view('public.forms.lead-questionnaire', [
            'lead' => $lead,
            'company' => $company,
            'questions' => LeadQuestionnaire::definition($company['questionnaire_discovery']),
        ]);
    }

    public function submit(
        Request $request,
        string $hashId,
        LeadQuestionnaireImageProcessor $imageProcessor,
    ): RedirectResponse
    {
        $lead = $this->resolveLead($hashId);

        abort_if(filled($lead->form_completed_at), 409);

        $validated = $request->validate($this->rules(), [], $this->attributes());

        $payload = [];

        foreach (LeadQuestionnaire::definition() as $question) {
            $value = $validated[$question['key']] ?? null;

            if (($question['type'] ?? null) === 'images') {
                $payload[$question['key']] = collect($value ?? [])
                    ->map(fn ($file): string => $imageProcessor->store($lead, $file))
                    ->values()
                    ->all();

                continue;
            }

            if (is_array($value)) {
                $value = array_values($value);
            }

            $payload[$question['key']] = $value;
        }

        $lead->forceFill([
            'couple_name' => $payload['names'] ?: $lead->couple_name,
            'nationality' => $payload['nationality'] ?: $lead->nationality,
            'wedding_period' => $payload['wedding_period'] ?: $lead->wedding_period,
            'estimated_guest_count' => $this->extractInteger($payload['estimated_guest_count']) ?? $lead->estimated_guest_count,
            'desired_region' => $payload['desired_region'] ?: $lead->desired_region,
            'ceremony_type' => $this->normalizeCeremonyType($payload['ceremony_type']) ?? $lead->ceremony_type,
            'additional_events' => $payload['additional_events'] ?: $lead->additional_events,
            'style_description' => $payload['wedding_vision'] ?: $lead->style_description,
            'form_completed_at' => now(),
            'form_payload' => $payload,
        ])->save();

        $this->notifyEnabledAdmins($lead->fresh());

        return redirect()
            ->route('public.lead-form.show', $lead->public_form_hash)
            ->with('submitted', true);
    }

    protected function resolveLead(string $hashId): Lead
    {
        $lead = Lead::query()
            ->where('public_form_hash', $hashId)
            ->firstOrFail();
        app()->setLocale($lead->materialLanguage()->value);

        return $lead;
    }

    protected function notifyEnabledAdmins(Lead $lead): void
    {
        User::query()
            ->where('organization_id', $lead->organization_id)
            ->where('notification_enabled', true)
            ->whereHas('role', fn ($query) => $query->whereIn('name', [Role::SUPER_ADMIN, Role::ADMIN]))
            ->get()
            ->each(fn (User $user): mixed => $user->notify(new SurveyFilledNotification($lead)));
    }

    protected function rules(): array
    {
        $rules = [];

        foreach (LeadQuestionnaire::definition() as $question) {
            $fieldRules = [];

            if ($question['required'] ?? false) {
                $fieldRules[] = 'required';
            } else {
                $fieldRules[] = 'nullable';
            }

            if (($question['type'] ?? null) === 'checkboxes') {
                $fieldRules[] = 'array';

                if (filled($question['max'] ?? null)) {
                    $fieldRules[] = 'max:' . $question['max'];
                }

                $rules[$question['key']] = $fieldRules;
                $rules[$question['key'] . '.*'] = [
                    'string',
                    Rule::in($question['options'] ?? []),
                ];

                continue;
            }

            if (($question['type'] ?? null) === 'images') {
                $rules[$question['key']] = [
                    ...$fieldRules,
                    'array',
                    'max:'.($question['max'] ?? 5),
                ];
                $rules[$question['key'].'.*'] = [
                    'image',
                    'mimes:jpg,jpeg,png,webp',
                    'max:10240',
                ];

                continue;
            }

            $fieldRules[] = 'string';
            $fieldRules[] = 'max:5000';

            if (in_array($question['type'] ?? null, ['radio', 'select'], true)) {
                $fieldRules[] = Rule::in($question['options'] ?? []);
            }

            $rules[$question['key']] = $fieldRules;
        }

        return $rules;
    }

    protected function attributes(): array
    {
        $attributes = collect(LeadQuestionnaire::definition())
            ->mapWithKeys(fn (array $question): array => [$question['key'] => __($question['label'])])
            ->all();

        $attributes['visual_inspirations.*'] = __('visual inspiration image');

        return $attributes;
    }

    protected function extractInteger(mixed $value): ?int
    {
        if (! is_string($value)) {
            return null;
        }

        preg_match('/\d+/', $value, $matches);

        if (! isset($matches[0])) {
            return null;
        }

        return (int) $matches[0];
    }

    protected function normalizeCeremonyType(mixed $value): ?string
    {
        return match ($value) {
            'Symbolic' => 'symbolic',
            'Civil' => 'civil',
            'Religious' => 'religious',
            default => null,
        };
    }
}
