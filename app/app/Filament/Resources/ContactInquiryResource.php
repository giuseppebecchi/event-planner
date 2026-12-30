<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\ContactInquiryResource\Pages;
use App\Models\ContactInquiry;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ContactInquiryResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = ContactInquiry::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox';

    protected static string|UnitEnum|null $navigationGroup = 'Setup';

    protected static ?string $navigationParentItem = 'Admin Area';

    protected static ?string $navigationLabel = 'Contact inquiries';

    protected static ?string $modelLabel = 'Contact inquiry';

    protected static ?string $pluralModelLabel = 'Contact inquiries';

    protected static ?string $recordTitleAttribute = 'contact_name';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('created_at')->label(__('Received on'))->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('purpose')->label(__('Contact reason'))->badge()
                ->formatStateUsing(fn (string $state): string => __(ContactInquiry::PURPOSES[$state])),
            TextColumn::make('contact_name')->label(__('Contact person'))->searchable(),
            TextColumn::make('email')->searchable(),
            TextColumn::make('company_name')->label(__('Business name'))->searchable()->placeholder('—'),
            TextColumn::make('approved_at')->label(__('Trial approved on'))->dateTime('d/m/Y H:i')->placeholder('—'),
        ])->filters([
            SelectFilter::make('purpose')->label(__('Contact reason'))->options(array_map('__', ContactInquiry::PURPOSES)),
        ])->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Contact inquiry'))->columnSpanFull()->columns(2)->schema([
                TextEntry::make('purpose')->label(__('Contact reason'))->badge()
                    ->formatStateUsing(fn (string $state): string => __(ContactInquiry::PURPOSES[$state])),
                TextEntry::make('created_at')->label(__('Received on'))->dateTime('d/m/Y H:i'),
                TextEntry::make('contact_name')->label(__('Contact person')),
                TextEntry::make('email')->url(fn (ContactInquiry $record): string => 'mailto:'.$record->email),
                TextEntry::make('company_name')->label(__('Business name'))->placeholder('—'),
                TextEntry::make('vat_number')->label(__('VAT number'))->placeholder('—'),
                TextEntry::make('phone')->label(__('Mobile phone'))->placeholder('—'),
                TextEntry::make('notified_at')->label(__('Notification sent on'))->dateTime('d/m/Y H:i')->placeholder(__('Pending delivery')),
                TextEntry::make('message')->label(__('Message'))->placeholder('—')->columnSpanFull(),
            ]),
            Section::make(__('Trial'))->columnSpanFull()->columns(2)->visible(fn (ContactInquiry $record): bool => $record->approved_at !== null)->schema([
                TextEntry::make('approved_at')->label(__('Trial approved on'))->dateTime('d/m/Y H:i'),
                TextEntry::make('invited_at')->label(__('Invitation sent on'))->dateTime('d/m/Y H:i')->placeholder(__('Pending delivery')),
                TextEntry::make('organization_link')->label(__('Company'))->state(__('Open company'))
                    ->visible(fn (ContactInquiry $record): bool => $record->organization_id !== null)
                    ->url(fn (ContactInquiry $record): string => OrganizationResource::getUrl('edit', ['record' => $record->organization_id])),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContactInquiries::route('/'),
            'view' => Pages\ViewContactInquiry::route('/{record}'),
        ];
    }
}
