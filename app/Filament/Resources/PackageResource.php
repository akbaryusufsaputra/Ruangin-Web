<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PackageResource\Pages;
use App\Models\AppSetting;
use App\Models\Package;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class PackageResource extends Resource
{
    protected static ?string $model = Package::class;

    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationGroup = 'Monetization';

    protected static ?string $navigationLabel = 'Master Package & SKU';

    protected static ?string $modelLabel = 'Package';

    protected static ?string $pluralModelLabel = 'Master Package & SKU (Monetization)';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas & Harga Paket')
                    ->description('Sesuaikan paket langganan aplikasi Mobile Ruangin.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nama Paket')
                            ->placeholder('Contoh: Pro Bulanan')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('code')
                            ->label('Kode SKU Internal')
                            ->placeholder('Contoh: ruangin_pro_monthly')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->disabled(fn (?Package $record): bool => $record !== null && in_array($record->code, ['free', 'pro_pass_2d', 'quick_calc_unlock', 'ruangin_pro_monthly', 'ruangin_pro_yearly', 'ruangin_pro_lifetime'], true))
                            ->dehydrated()
                            ->helperText('Digunakan untuk sinkronisasi status paket dengan aplikasi Flutter.'),

                        Forms\Components\Select::make('product_type')
                            ->label('Tipe Produk / Monetisasi')
                            ->options(Package::productTypeOptions())
                            ->default('subscription')
                            ->required(),

                        Forms\Components\TextInput::make('store_product_id')
                            ->label('Google Play / RevenueCat Product ID')
                            ->placeholder('Contoh: ruangin_pro_monthly')
                            ->maxLength(100)
                            ->helperText('Opsional — siap untuk integrasi Google Play Billing / RevenueCat.'),

                        Forms\Components\TextInput::make('price_idr')
                            ->label('Harga (Rp)')
                            ->numeric()
                            ->prefix('Rp')
                            ->default(0)
                            ->minValue(0)
                            ->required(),

                        Forms\Components\TextInput::make('price_label')
                            ->label('Label Harga di Mobile')
                            ->placeholder('Contoh: Rp39.000/bulan')
                            ->maxLength(100),

                        Forms\Components\TextInput::make('duration_days')
                            ->label('Durasi Aktif (Hari)')
                            ->numeric()
                            ->minValue(1)
                            ->placeholder('Kosongkan untuk Lifetime / Selamanya')
                            ->helperText('Contoh: 30 untuk bulanan, 365 untuk tahunan, kosongkan untuk selamanya.'),

                        Forms\Components\TextInput::make('sort_order')
                            ->label('Urutan Tampil')
                            ->numeric()
                            ->default(0)
                            ->required(),

                        Forms\Components\Toggle::make('is_pro')
                            ->label('Buka Semua Fitur Pro (All-in-One Pro)')
                            ->default(true)
                            ->live()
                            ->helperText('Jika aktif, user dengan paket ini membuka seluruh 20 fitur Pro di aplikasi mobile.'),

                        Forms\Components\Toggle::make('is_active')
                            ->label('Tampilkan Paket (Aktif)')
                            ->default(true),
                    ]),

                Forms\Components\Section::make('Batas Kuota & Benefit Paket')
                    ->description('Kosongkan kolom kuota jika tanpa batas (Unlimited).')
                    ->columns(4)
                    ->schema([
                        Forms\Components\TextInput::make('max_projects')
                            ->label('Maks. Proyek')
                            ->numeric()
                            ->placeholder('Unlimited')
                            ->disabled(fn (Get $get): bool => (bool) $get('is_pro')),

                        Forms\Components\TextInput::make('max_rooms_per_project')
                            ->label('Maks. Ruangan/Proyek')
                            ->numeric()
                            ->placeholder('Unlimited')
                            ->disabled(fn (Get $get): bool => (bool) $get('is_pro')),

                        Forms\Components\TextInput::make('max_floors_per_project')
                            ->label('Maks. Lantai/Proyek')
                            ->numeric()
                            ->placeholder('Unlimited')
                            ->disabled(fn (Get $get): bool => (bool) $get('is_pro')),

                        Forms\Components\TextInput::make('max_wa_shares_per_day')
                            ->label('Share WA / Hari')
                            ->numeric()
                            ->placeholder('Unlimited')
                            ->disabled(fn (Get $get): bool => (bool) $get('is_pro')),

                        Forms\Components\Textarea::make('description')
                            ->label('Deskripsi Singkat')
                            ->rows(2)
                            ->columnSpan(2),

                        Forms\Components\TagsInput::make('features')
                            ->label('Highlight Poin Marketing (Paywall)')
                            ->placeholder('Tambah poin fitur...')
                            ->columnSpan(2),
                    ]),

                Forms\Components\Section::make('Mapping Feature Entitlement (BRD FR-06)')
                    ->description('Centang fitur dari Feature Master yang otomatis terbuka saat user menggunakan paket ini.')
                    ->schema([
                        Forms\Components\CheckboxList::make('entitledFeatures')
                            ->label('Fitur yang Terbuka pada Paket Ini')
                            ->relationship(name: 'entitledFeatures', titleAttribute: 'name')
                            ->searchable()
                            ->bulkToggleable()
                            ->columns(2),
                    ]),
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
                    ->label('Nama Paket')
                    ->description(fn (Package $record): string => "Kode: {$record->code}")
                    ->weight('bold')
                    ->searchable(),

                Tables\Columns\TextColumn::make('is_pro')
                    ->label('Tier')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'PRO' : 'FREE')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),

                Tables\Columns\TextColumn::make('price_idr')
                    ->label('Harga')
                    ->formatStateUsing(fn (Package $record): string => $record->formattedPrice())
                    ->sortable(),

                Tables\Columns\TextColumn::make('duration_days')
                    ->label('Durasi')
                    ->state(fn (Package $record): string => $record->durationSummary())
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('users_count')
                    ->label('User Pemakai')
                    ->counts('users')
                    ->badge()
                    ->color('primary'),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->actions([
                Tables\Actions\Action::make('previewWa')
                    ->label('Tes Link WA')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->color('success')
                    ->visible(fn (Package $record): bool => $record->is_pro)
                    ->url(fn (Package $record): string => AppSetting::buildUpgradeWhatsappUrl($record, Auth::user()))
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPackages::route('/'),
            'create' => Pages\CreatePackage::route('/create'),
            'edit' => Pages\EditPackage::route('/{record}/edit'),
        ];
    }
}
