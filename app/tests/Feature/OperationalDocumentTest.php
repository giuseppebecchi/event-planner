<?php

namespace Tests\Feature;

use App\Filament\Resources\OperationalDocumentResource\Pages\EditOperationalDocument;
use App\Models\OperationalDocument;
use App\Models\OperationalDocumentSnapshot;
use App\Models\Role;
use App\Models\User;
use App\Support\Language;
use App\Support\SubscriptionDocuments;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class OperationalDocumentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_super_admin_can_review_and_edit_the_subscription_documents(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);

        $this->get(route('filament.admin.resources.operational-documents.index'))
            ->assertOk()
            ->assertSee('Operational documents')
            ->assertSee('Contratto di abbonamento B2B')
            ->assertDontSee('Ricognizione');

        $this->assertSame(8, OperationalDocument::count());
        $document = OperationalDocument::where('slug', 'aurily-contratto-abbonamento')->where('language', 'it')->firstOrFail();
        $this->assertStringContainsString('07027900484', $document->content);
        $this->assertStringContainsString('help@aurily.app', $document->content);
        $this->assertStringContainsString('info@aurily.app', $document->content);

        Livewire::test(EditOperationalDocument::class, ['record' => $document->getKey()])
            ->fillForm(['version' => '0.3', 'content' => '<p>Contratto aggiornato.</p>'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('<p>Contratto aggiornato.</p>', $document->refresh()->content);
        $this->assertSame('0.3', $document->version);
    }

    public function test_download_links_keep_the_language_and_content_of_the_sent_version(): void
    {
        $service = app(SubscriptionDocuments::class);
        $links = $service->links(Language::English);
        $this->assertCount(4, $links);
        $this->assertSame('B2B Subscription Agreement', $links[0]['title']);
        $this->assertSame($links, $service->links(Language::English));
        $document = OperationalDocument::where('slug', 'aurily-contratto-abbonamento')->where('language', 'en')->firstOrFail();
        $snapshot = OperationalDocumentSnapshot::where('slug', $document->slug)->where('language', 'en')->firstOrFail();
        $document->update(['content' => '<p>New edition</p>']);
        $this->assertStringContainsString('Aurily B2B Subscription Agreement', $snapshot->refresh()->content);
        $this->assertNotSame($links[0], $service->links(Language::English)[0]);

        $this->get(route('subscription-document.pdf', ['snapshot' => $snapshot]))->assertForbidden();
        $this->get($links[0]['url'])->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('aurily-contratto-abbonamento-en-02.pdf');
    }

    public function test_workspace_admin_cannot_access_operational_documents(): void
    {
        $this->signInAs(Role::ADMIN);
        $document = OperationalDocument::firstOrFail();

        $this->get(route('filament.admin.resources.templates.index'))
            ->assertOk()
            ->assertDontSee('Operational documents');
        $this->get(route('filament.admin.resources.operational-documents.index'))->assertForbidden();
        $this->get(route('filament.admin.resources.operational-documents.edit', ['record' => $document]))->assertForbidden();
        $this->get(route('admin.operational-document.pdf', ['document' => $document]))->assertForbidden();
    }

    private function signInAs(string $roleName): void
    {
        $role = Role::firstOrCreate(['name' => $roleName]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id, 'interface_locale' => 'en']));
    }
}
