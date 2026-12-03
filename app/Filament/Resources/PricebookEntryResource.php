<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PricebookEntryResource\Pages;
use App\Models\PricebookEntry;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PricebookEntryResource extends Resource
{
    protected static ?string $model = PricebookEntry::class;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Master Pricebook';

    protected static ?string $modelLabel = 'Harga Material';

    protected static ?string $pluralModelLabel = 'Master Harga Material (Pricebook)';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->columns(2)
            ->schema([
                Forms\Components\TextInput::make('label')
                    ->label('Nama Material / Pekerjaan')
                    ->placeholder('Contoh: Semen PC 50 kg')
                    ->required()
                    ->maxLength(255),

                Forms\Components\TextInput::make('key')
                    ->label('Kode SKU Mobile (materialKey)')
                    ->placeholder('Contoh: semen_pc_50kg')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(100)
                    ->helperText('Sesuaikan dengan kode SKU di aplikasi mobile agar harga tersinkron otomatis.'),

                Forms\Components\Select::make('category')
                    ->label('Kategori')
                    ->options(PricebookEntry::categoryOptions())
                    ->default('wall')
                    ->required(),

                Forms\Components\TextInput::make('unit')
                    ->label('Satuan')
                    ->placeholder('Contoh: sak, buah, dus, m³, lembar, batang')
                    ->required()
                    ->maxLength(50),

                Forms\Components\TextInput::make('price_idr')
                    ->label('Harga Satuan (Rp)')
                    ->numeric()
                    ->prefix('Rp')
                    ->minValue(0)
                    ->default(0)
                    ->required(),

                Forms\Components\Toggle::make('is_active')
                    ->label('Aktif Disinkronkan ke Mobile')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('category')
            ->columns([
                Tables\Columns\TextColumn::make('label')
                    ->label('Nama Material')
                    ->description(fn (PricebookEntry $record): string => "SKU: {$record->key}")
                    ->searchable(['label', 'key'])
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PricebookEntry::categoryOptions()[$state] ?? $state)
                    ->color('info')
                    ->sortable(),

                Tables\Columns\TextColumn::make('unit')
                    ->label('Satuan')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('price_idr')
                    ->label('Harga Satuan')
                    ->formatStateUsing(fn (int $state): string => 'Rp' . number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->weight('bold')
                    ->color('success'),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),

                Tables\Columns\TextColumn::make('editor.name')
                    ->label('Diubah Oleh')
                    ->placeholder('Sistem')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Update Terakhir')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('category')
                    ->label('Kategori Material')
                    ->options(PricebookEntry::categoryOptions()),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManagePricebookEntries::route('/'),
        ];
    }
}
