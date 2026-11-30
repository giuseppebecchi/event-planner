<?php

namespace Tests\Feature;

use App\Filament\Resources\ConfigResource\Pages\CreateConfig;
use App\Filament\Resources\ConfigResource\Pages\EditConfig;
use App\Models\Config;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\CompanyProfile;
use App\Support\PdfPalettes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class ConfigTypesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::firstOrCreate(['name' => Role::ADMIN]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
    }

    public function test_color_can_be_created_edited_and_previewed_as_a_swatch(): void
    {
        Livewire::test(CreateConfig::class)->fillForm(['label' => 'Accent', 'slug' => 'qa-accent',
            'type' => Config::TYPE_COLOR, 'color_value' => '#ab3456'])->call('create')->assertHasNoFormErrors();
        $record = Config::where('slug', 'qa-accent')->firstOrFail();
        $this->assertSame('#AB3456', $record->text);
        Livewire::test(EditConfig::class, ['record' => $record->id])->assertFormSet(['color_value' => '#AB3456'])
            ->fillForm(['color_value' => '#235678'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('#235678', $record->fresh()->text);
        $html = view('filament.configs.value', ['getRecord' => fn () => $record->fresh()])->render();
        $this->assertStringContainsString('background:#235678', $html);
    }

    public function test_invalid_colors_and_unknown_palettes_are_rejected(): void
    {
        Livewire::test(CreateConfig::class)->fillForm(['label' => 'Invalid', 'slug' => 'qa-invalid',
            'type' => Config::TYPE_COLOR, 'color_value' => 'red;url(example.test)'])->call('create')->assertHasFormErrors(['color_value']);
        Livewire::test(CreateConfig::class)->fillForm(['label' => 'Invalid palette', 'slug' => 'qa-invalid-palette',
            'type' => Config::TYPE_PALETTE, 'palette_value' => 'unknown'])->call('create')->assertHasFormErrors(['palette_value']);
        $this->assertFalse(Config::whereIn('slug', ['qa-invalid', 'qa-invalid-palette'])->exists());
    }

    public function test_five_visual_palettes_include_the_original_and_are_persisted_as_pdf_colors(): void
    {
        $this->assertCount(5, PdfPalettes::COLORS);
        $this->assertSame('#59634C', PdfPalettes::COLORS['olive']['primary']);
        $options = PdfPalettes::options();
        foreach (PdfPalettes::COLORS as $key => $colors) {
            $this->assertStringContainsString($colors['primary'], $options[$key]->toHtml());
            $this->assertStringContainsString($colors['paper'], $options[$key]->toHtml());
        }
        Livewire::test(CreateConfig::class)->fillForm(['label' => 'Document palette', 'slug' => 'qa-palette',
            'type' => Config::TYPE_PALETTE, 'palette_value' => 'terracotta'])->call('create')->assertHasNoFormErrors();
        $record = Config::where('slug', 'qa-palette')->firstOrFail();
        $this->assertSame(['preset' => 'terracotta', ...PdfPalettes::COLORS['terracotta']], json_decode($record->text, true));
        Livewire::test(EditConfig::class, ['record' => $record->id])->assertFormSet(['palette_value' => 'terracotta'])
            ->fillForm(['palette_value' => 'plum'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('plum', json_decode($record->fresh()->text, true)['preset']);
    }

    public function test_existing_company_palette_type_is_upgraded_without_changing_saved_colors(): void
    {
        $value = json_encode(['preset' => 'olive', ...PdfPalettes::COLORS['olive']]);
        $record = Config::updateOrCreate(['slug' => 'company-pdf-palette'], ['label' => 'PDF palette', 'type' => Config::TYPE_TEXT, 'text' => $value]);
        $migration = require database_path('migrations/2026_11_30_090000_use_palette_type_for_company_pdf_config.php');
        $migration->up();
        $this->assertSame(Config::TYPE_PALETTE, $record->fresh()->type);
        $this->assertSame($value, $record->fresh()->text);
        Livewire::test(EditConfig::class, ['record' => $record->id])->fillForm(['palette_value' => 'coastal'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(PdfPalettes::COLORS['coastal']['primary'], app(CompanyProfile::class)->forProject(new Project)['pdf_palette']['primary']);
    }

    public function test_existing_custom_palette_and_plain_text_survive_editing(): void
    {
        $custom = json_encode(['preset' => 'custom', ...PdfPalettes::COLORS['olive'], 'primary' => '#123456']);
        $record = Config::create(['slug' => 'qa-custom', 'label' => 'Custom', 'type' => Config::TYPE_PALETTE, 'text' => $custom]);
        Livewire::test(EditConfig::class, ['record' => $record->id])->assertFormSet(['palette_value' => '__current__'])
            ->fillForm(['label' => 'Renamed custom'])->call('save')->assertHasNoFormErrors();
        $this->assertSame($custom, $record->fresh()->text);
        $text = Config::create(['slug' => 'qa-text', 'label' => 'Text', 'type' => Config::TYPE_TEXT, 'text' => 'Existing text']);
        Livewire::test(EditConfig::class, ['record' => $text->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Existing text', $text->fresh()->text);
    }
}
