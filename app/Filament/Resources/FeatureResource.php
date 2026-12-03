<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FeatureResource\Pages;
use App\Models\Feature;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class FeatureResource extends Resource
{
    protected static ?string $model = Feature::class;

    protected static ?string $navigationIcon = 'heroicon-o-puzzle-piece';

    protected static ?string $navigationGroup = 'Monetization';

    protected static ?string $navigationLabel = 'Feature Master';

    protected static ?string $modelLabel = 'Fitur';

    protected static ?string $pluralModelLabel = 'Feature Master (Entitlement)';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        $u = Auth::user();

        return $u !== null && ($u->hasRole('super_admin') || $u->can('features.manage') || $u->can('packages.view'));
    }

    public static function canCreate(): bool
    {
        $u = Auth::user();

        return $u !== null && ($u->hasRole('super_admin') || $u->can('features.manage'));
    }

    public static function canEdit(Model $record): bool
    {
        return static::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canCreate();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->columns(2)
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nama Fitur')
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('feature_code')
                    ->label('Feature Code (Mobile Enum)')
                    ->placeholder('Contoh: excel_export')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(100),

                Forms\Components\Select::make('category')
                    ->label('Kategori')
                    ->options(Feature::categoryOptions())
                    ->default('core')
                    ->required(),

                Forms\Components\TextInput::make('min_app_version')
                    ->label('Min. App Version')
                    ->placeholder('1.0.0')
                    ->default('1.0.0')
                    ->maxLength(30),

                Forms\Components\Textarea::make('description')
                    ->label('Deskripsi')
                    ->rows(2)
                    ->columnSpanFull(),

                Forms\Components\TextInput::make('sort_order')
                    ->label('Urutan')
                    ->numeric()
                    ->default(0),

                Forms\Components\Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                Tables\Columns\TextColumn::make('sort_order')
                    ->label('#')
                    ->sortable(),

                Tables\Columns\TextColumn::make('name')
                    ->label('Nama Fitur')
                    ->description(fn (Feature $record): string => "Code: {$record->feature_code}")
                    ->searchable(['name', 'feature_code'])
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Feature::categoryOptions()[$state] ?? $state)
                    ->color('info'),

                Tables\Columns\TextColumn::make('packages_count')
                    ->label('Paket Terhubung')
                    ->counts('packages')
                    ->badge()
                    ->color('success'),

                Tables\Columns\TextColumn::make('min_app_version')
                    ->label('Min. Versi')
                    ->placeholder('-'),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('category')
                    ->label('Kategori')
                    ->options(Feature::categoryOptions()),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageFeatures::route('/'),
        ];
    }
}
