<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AppConfigResource\Pages;
use App\Models\AppConfig;
use App\Models\ConfigVersion;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AppConfigResource extends Resource
{
    protected static ?string $model = AppConfig::class;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationGroup = 'App Management';

    protected static ?string $navigationLabel = 'App Config & Versioning';

    protected static ?string $modelLabel = 'Konfigurasi Aplikasi';

    protected static ?string $pluralModelLabel = 'App Configuration & Versioning';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        $u = Auth::user();

        return $u !== null && ($u->hasRole('super_admin') || $u->can('app_configs.manage'));
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return Auth::user()?->hasRole('super_admin') ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->columns(2)
            ->schema([
                Forms\Components\TextInput::make('config_key')
                    ->label('Config Key')
                    ->placeholder('Contoh: min_app_version')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->disabled(fn (?AppConfig $record): bool => $record !== null)
                    ->dehydrated(),

                Forms\Components\Select::make('data_type')
                    ->label('Tipe Data')
                    ->options([
                        'string' => 'String / Teks',
                        'integer' => 'Integer / Angka',
                        'boolean' => 'Boolean (true / false)',
                        'json' => 'JSON Object / Array',
                    ])
                    ->default('string')
                    ->required(),

                Forms\Components\TextInput::make('description')
                    ->label('Deskripsi')
                    ->columnSpanFull()
                    ->maxLength(255),

                Forms\Components\Textarea::make('current_value')
                    ->label('Nilai Aktif')
                    ->rows(2)
                    ->columnSpanFull()
                    ->required(),

                Forms\Components\Toggle::make('is_public')
                    ->label('Publikasikan ke API Mobile (/api/v1/config)')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('config_key')
                    ->label('Config Key')
                    ->description(fn (AppConfig $record): string => $record->description ?? '')
                    ->weight('bold')
                    ->searchable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('current_value')
                    ->label('Nilai Aktif')
                    ->badge()
                    ->color('primary')
                    ->limit(40),

                Tables\Columns\TextColumn::make('current_version')
                    ->label('Versi')
                    ->formatStateUsing(fn (int $state): string => "v{$state}")
                    ->badge()
                    ->color('success'),

                Tables\Columns\TextColumn::make('data_type')
                    ->label('Tipe')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\IconColumn::make('is_public')
                    ->label('Publik')
                    ->boolean(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Update Terakhir')
                    ->dateTime('d M Y H:i'),
            ])
            ->actions([
                Tables\Actions\Action::make('publishVersion')
                    ->label('Publikasi Versi Baru')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('primary')
                    ->fillForm(fn (AppConfig $record): array => [
                        'value' => $record->current_value,
                        'change_note' => '',
                    ])
                    ->form([
                        Forms\Components\Textarea::make('value')
                            ->label('Nilai Baru')
                            ->rows(2)
                            ->required(),
                        Forms\Components\TextInput::make('change_note')
                            ->label('Alasan / Catatan Perubahan')
                            ->placeholder('Contoh: Naikkan versi minimum ke 1.1.0')
                            ->required(),
                    ])
                    ->action(function (AppConfig $record, array $data): void {
                        $ver = $record->publishNewVersion($data['value'], $data['change_note'], Auth::user());

                        Notification::make()
                            ->title("Konfigurasi {$record->config_key} naik ke v{$ver->version}")
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('rollback')
                    ->label('Rollback')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('warning')
                    ->visible(fn (AppConfig $record): bool => $record->versions()->count() > 1)
                    ->form(fn (AppConfig $record): array => [
                        Forms\Components\Select::make('version_id')
                            ->label('Pilih Versi Sebelumnya untuk Dipulihkan')
                            ->options(
                                $record->versions()
                                    ->where('version', '<', $record->current_version)
                                    ->get()
                                    ->mapWithKeys(fn (ConfigVersion $v): array => [
                                        $v->id => "v{$v->version} — Nilai: {$v->value} ({$v->change_note})",
                                    ])
                                    ->all()
                            )
                            ->required(),
                    ])
                    ->action(function (AppConfig $record, array $data): void {
                        $target = ConfigVersion::findOrFail($data['version_id']);
                        $ver = $record->publishNewVersion(
                            $target->value,
                            "Rollback ke nilai v{$target->version}",
                            Auth::user()
                        );

                        Notification::make()
                            ->title("Berhasil rollback {$record->config_key} → dipublikasikan sebagai v{$ver->version}")
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAppConfigs::route('/'),
        ];
    }
}
