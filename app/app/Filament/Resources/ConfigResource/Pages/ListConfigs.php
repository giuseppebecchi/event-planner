<?php

namespace App\Filament\Resources\ConfigResource\Pages;

use App\Filament\Resources\ConfigResource;
use App\Support\CompanyProfile;
use App\Support\PdfPalettes;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;

class ListConfigs extends ListRecords
{
    protected static string $resource = ConfigResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('companyInformation')
                ->label('Company information')
                ->icon('heroicon-o-building-office')
                ->modalWidth('4xl')
                ->modalSubmitActionLabel('Save company information')
                ->fillForm(fn (): array => app(CompanyProfile::class)->settings())
                ->form([
                    Section::make('Company')->columns(2)->schema([
                        TextInput::make('legal_name')->label('Business / legal name')->maxLength(255)->columnSpanFull(),
                        Textarea::make('address')->rows(2)->maxLength(500)->columnSpanFull(),
                        FileUpload::make('logo')->disk('public')->directory('configs')->image()
                            ->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(3072)
                            ->imagePreviewHeight('120')->columnSpanFull(),
                    ]),
                    Section::make('Contacts')->columns(2)->schema([
                        TextInput::make('email')->email()->maxLength(255),
                        TextInput::make('phone')->tel()->maxLength(60),
                        TextInput::make('whatsapp')->label('WhatsApp number')->tel()->maxLength(60)
                            ->helperText('Include the international country code.'),
                        Textarea::make('contact_notes')->label('Contact notes (English)')->rows(3)->maxLength(600)
                            ->helperText('Use [WHATSAPP] to insert the WhatsApp number automatically.')->columnSpanFull(),
                    ]),
                    Section::make('Social channels')->schema([
                        Repeater::make('social_links')->hiddenLabel()->maxItems(8)->defaultItems(0)->columns(2)
                            ->addActionLabel('Add social channel')
                            ->schema([
                                TextInput::make('label')->label('Channel name')->required()->maxLength(40),
                                TextInput::make('url')->label('Link')->url()->rules(['starts_with:https://,http://'])->required()->maxLength(2048),
                            ]),
                    ]),
                    Section::make('PDF style')->columns(2)->schema([
                        Radio::make('pdf_palette.preset')->label('Colour palette')->columns(2)
                            ->options(fn () => [...PdfPalettes::options(), 'custom' => 'Custom colours'])
                            ->required()->live()->columnSpanFull()
                            ->afterStateUpdated(function (?string $state, callable $set): void {
                                foreach (CompanyProfile::PDF_PALETTES[$state] ?? [] as $key => $color) {
                                    $set('pdf_palette.'.$key, $color);
                                }
                            }),
                        ...collect(['primary' => 'Headings', 'accent' => 'Accents', 'ink' => 'Text', 'paper' => 'Page background', 'line' => 'Fine lines'])
                            ->map(fn ($label, $key) => ColorPicker::make('pdf_palette.'.$key)->label($label)->required()
                                ->visible(fn (callable $get): bool => $get('pdf_palette.preset') === 'custom')
                                ->rules(['regex:/^#[0-9A-Fa-f]{6}$/'])->live(onBlur: true)
                                ->afterStateUpdated(fn (callable $set) => $set('pdf_palette.preset', 'custom')))->values()->all(),
                        FileUpload::make('events_header')->label('Events PDF header image')->disk('public')->directory('configs')->image()
                            ->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(8192)
                            ->imagePreviewHeight('160')->columnSpanFull(),
                        TextInput::make('events_heading')->label('Events PDF greeting')->maxLength(100)->columnSpanFull(),
                    ]),
                ])
                ->action(function (array $data): void {
                    abort_unless(auth()->check() && ! auth()->user()->isCustomer(), 403);
                    app(CompanyProfile::class)->save($data);
                    Notification::make()->title('Company information saved')->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
