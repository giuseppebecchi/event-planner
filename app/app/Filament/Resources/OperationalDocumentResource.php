<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\OperationalDocumentResource\Pages;
use App\Models\OperationalDocument;
use App\Support\RichEditorHtmlNormalizer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class OperationalDocumentResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = OperationalDocument::class;

    protected static ?string $recordTitleAttribute = 'title';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = 'Setup';

    protected static ?string $navigationParentItem = 'Admin Area';

    protected static ?string $navigationLabel = 'Operational documents';

    protected static ?string $pluralModelLabel = 'Operational documents';

    protected static ?string $modelLabel = 'Operational document';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Operational document'))
                ->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextInput::make('title')->required()->maxLength(255)->columnSpan(2),
                    TextInput::make('version')->required()->maxLength(32),
                    RichEditor::make('content')
                        ->columnSpanFull()
                        ->required()
                        ->afterStateHydrated(function (RichEditor $component, ?string $state): void {
                            $component->state(RichEditorHtmlNormalizer::normalizeListItems((string) $state));
                        })
                        ->dehydrateStateUsing(fn (?string $state): string => RichEditorHtmlNormalizer::normalizeListItems((string) $state))
                        ->toolbarButtons(['bold', 'italic', 'h2', 'h3', 'bulletList', 'orderedList', 'link', 'undo', 'redo']),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id')
            ->columns([
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('language')->badge()->formatStateUsing(fn (string $state): string => strtoupper($state)),
                TextColumn::make('version')->badge(),
                TextColumn::make('updated_at')->label(__('Last updated'))->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([SelectFilter::make('language')->options(\App\Support\Language::options())])
            ->recordActions([
                Action::make('downloadPdf')->label(__('Download PDF'))->icon('heroicon-o-arrow-down-tray')
                    ->url(fn (OperationalDocument $record): string => route('admin.operational-document.pdf', ['document' => $record])),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOperationalDocuments::route('/'),
            'edit' => Pages\EditOperationalDocument::route('/{record}/edit'),
        ];
    }
}
