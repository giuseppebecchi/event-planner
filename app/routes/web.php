<?php

use App\Http\Controllers\LeadContractPdfController;
use App\Http\Controllers\LeadBudgetPdfController;
use App\Http\Controllers\LeadProposalPdfController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\PreviewContactController;
use App\Http\Controllers\OperationalDocumentPdfController;
use App\Http\Controllers\ProjectBudgetProposalPdfController;
use App\Http\Controllers\ProjectBudgetComparisonPdfController;
use App\Http\Controllers\ProjectEventProgramPdfController;
use App\Http\Controllers\ProjectEventsProgramPdfController;
use App\Http\Controllers\ProjectPaymentsPdfController;
use App\Http\Controllers\ProjectSeatingPlanPdfController;
use App\Http\Controllers\PublicLeadFormController;
use App\Http\Controllers\PublicGuestRsvpController;
use App\Http\Controllers\PublicProjectRsvpLookupController;
use App\Http\Controllers\PublicProjectWebsiteController;
use App\Http\Controllers\SwitchOrganizationController;
use App\Http\Middleware\AuthorizeProjectModules;
use App\Http\Middleware\SetActiveOrganization;
use App\Http\Middleware\SetMaterialLanguage;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::get('/preview', PreviewController::class)->name('preview');
Route::post('/preview/contatti', PreviewContactController::class)->middleware('throttle:5,1')->name('preview.contact');
Route::get('/preview/sito-sposi', [PreviewController::class, 'wedding'])->name('preview.wedding');
Route::get('/preview/en', PreviewController::class)->defaults('locale', 'en')->name('preview.en');
Route::post('/preview/en/contact', PreviewContactController::class)->defaults('locale', 'en')->middleware('throttle:5,1')->name('preview.en.contact');
Route::get('/preview/en/wedding-website', [PreviewController::class, 'wedding'])->defaults('locale', 'en')->name('preview.en.wedding');

Route::get('/admin/operational-documents/{document}/pdf', [OperationalDocumentPdfController::class, 'admin'])
    ->middleware(['auth', SetActiveOrganization::class])->name('admin.operational-document.pdf');
Route::get('/subscription-documents/{snapshot}/pdf', [OperationalDocumentPdfController::class, 'snapshot'])
    ->middleware(['signed', 'throttle:30,1'])->name('subscription-document.pdf');

Route::get('/form/{hashId}', [PublicLeadFormController::class, 'show'])
    ->name('public.lead-form.show');

Route::post('/form/{hashId}', [PublicLeadFormController::class, 'submit'])
    ->name('public.lead-form.submit');

Route::get('/rsvp/{token}', [PublicGuestRsvpController::class, 'show'])
    ->name('public.rsvp.show');

Route::post('/rsvp/{token}', [PublicGuestRsvpController::class, 'submit'])
    ->name('public.rsvp.submit');

Route::get('/event/{projectAlias}/rsvp', [PublicProjectRsvpLookupController::class, 'show'])
    ->name('public.project-rsvp.lookup');

Route::post('/event/{projectAlias}/rsvp', [PublicProjectRsvpLookupController::class, 'submit'])
    ->name('public.project-rsvp.lookup.submit');

Route::get('/event/{projectAlias}/rsvp/{rsvpToken}', PublicProjectWebsiteController::class)
    ->name('public.project-website.rsvp');

Route::get('/event/{projectAlias}', PublicProjectWebsiteController::class)
    ->name('public.project-website.show');

Route::post('/admin/organization/switch', SwitchOrganizationController::class)
    ->middleware(['auth', SetActiveOrganization::class])->name('admin.organization.switch');

Route::get('/admin/leads/{lead}/proposal.pdf', LeadProposalPdfController::class)
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])
    ->name('admin.leads.proposal.pdf');

Route::get('/admin/leads/{lead}/proposal-preview', [\App\Http\Controllers\VisualProposalPdfController::class, 'leadPreview'])
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])->name('admin.leads.proposal.preview');
Route::get('/admin/proposal-templates/{proposalTemplate}/preview', [\App\Http\Controllers\VisualProposalPdfController::class, 'templatePreview'])
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])->name('admin.proposal-templates.preview');
Route::get('/admin/proposal-templates/{proposalTemplate}/preview.pdf', [\App\Http\Controllers\VisualProposalPdfController::class, 'templatePdf'])
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])->name('admin.proposal-templates.pdf');

Route::get('/admin/leads/{lead}/contract.pdf', LeadContractPdfController::class)
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])
    ->name('admin.leads.contract.pdf');

Route::get('/admin/leads/{lead}/budget.pdf', LeadBudgetPdfController::class)
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])
    ->name('admin.leads.budget.pdf');

Route::get('/admin/projects/{project}/budget/{categoryBudget}/proposals.pdf', ProjectBudgetProposalPdfController::class)
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])
    ->name('admin.projects.budget.proposals.pdf');

Route::get('/admin/projects/{project}/budget/{categoryBudget}/comparison.pdf', ProjectBudgetComparisonPdfController::class)
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])
    ->name('admin.projects.budget.comparison.pdf');

Route::get('/admin/projects/{project}/payments.pdf', ProjectPaymentsPdfController::class)
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])
    ->name('admin.projects.payments.pdf');

Route::get('/admin/projects/{project}/calendar/events/{event}/program.pdf', ProjectEventProgramPdfController::class)
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])
    ->name('admin.projects.calendar.events.program.pdf');

Route::get('/admin/projects/{project}/calendar/events/{event}/group-program.pdf', ProjectEventsProgramPdfController::class)
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])
    ->name('admin.projects.calendar.events.group-program.pdf');

Route::get('/admin/projects/{project}/layouts/{seatingPlan}/seating-plan.pdf', ProjectSeatingPlanPdfController::class)
    ->middleware(['auth', SetActiveOrganization::class, AuthorizeProjectModules::class, SetMaterialLanguage::class])
    ->name('admin.projects.layouts.seating-plan.pdf');

Route::prefix('admin/moodboard')->middleware(['auth', SetActiveOrganization::class])->group(function (): void {
    Route::get('/visuals/{visual}', [\App\Http\Controllers\MoodboardStudioController::class, 'visual'])->name('admin.moodboard.visual');
    Route::get('/items/{item}', [\App\Http\Controllers\MoodboardStudioController::class, 'item'])->name('admin.moodboard.item');
    Route::get('/{studio}/proposta.pdf', [\App\Http\Controllers\MoodboardStudioController::class, 'proposal'])->name('admin.moodboard.pdf');
});
