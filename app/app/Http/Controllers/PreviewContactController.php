<?php

namespace App\Http\Controllers;

use App\Models\ContactInquiry;
use App\Support\ContactInquiryDelivery;
use App\Support\Language;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PreviewContactController extends Controller
{
    public function __invoke(Request $request, ContactInquiryDelivery $delivery): RedirectResponse
    {
        $language = Language::resolve($request->route('locale', 'it'));
        app()->setLocale($language->value);
        $returnUrl = route($language === Language::English ? 'preview.en' : 'preview').'#contatti';

        if (is_string($request->input('vat_number'))) {
            $request->merge(['vat_number' => Str::upper(preg_replace('/[ .-]/', '', $request->input('vat_number')))]);
        }

        try {
            $validated = $request->validateWithBag('previewContact', [
                'purpose' => ['required', Rule::in(array_keys(ContactInquiry::PURPOSES))],
                'contact_name' => ['required', 'string', 'max:150', 'regex:/^[^\p{C}]+$/u'],
                'email' => ['required', 'email:rfc', 'max:255'],
                'phone' => ['nullable', 'required_if:purpose,trial', 'string', 'max:32', 'regex:/^(?=(?:\D*\d){6})\+?[0-9 .()\/-]{6,31}$/'],
                'company_name' => ['nullable', 'required_if:purpose,trial', 'string', 'max:180'],
                'vat_number' => ['nullable', 'required_if:purpose,trial', 'string', 'regex:/^(?=.*\d)[A-Z0-9]{5,32}$/'],
                'message' => ['nullable', 'required_unless:purpose,trial', 'string', 'max:4000'],
                'website_confirmation' => ['prohibited'],
            ], messages: [
                'phone.required_if' => __('preview.validation_phone'),
                'company_name.required_if' => __('preview.validation_company'),
                'vat_number.required_if' => __('preview.validation_vat'),
                'message.required_unless' => __('preview.validation_message'),
            ], attributes: [
                'purpose' => __('preview.contact_purpose'), 'contact_name' => __('preview.contact_name'), 'email' => 'email', 'phone' => __('preview.contact_phone'),
                'company_name' => __('preview.contact_company'), 'vat_number' => __('preview.contact_vat'), 'message' => __('preview.contact_message'),
            ]);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($returnUrl);
        }

        unset($validated['website_confirmation']);
        $validated['email'] = Str::lower($validated['email']);
        $validated['language'] = $language->value;

        $inquiry = ContactInquiry::create($validated);
        $delivery->notifyTeam($inquiry);

        return redirect($returnUrl)->with('preview_contact_sent', $inquiry->isTrial() ? 'trial' : 'contact');
    }
}
