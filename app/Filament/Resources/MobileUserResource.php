<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MobileUserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers\PackageHistoriesRelationManager;
use App\Models\Package;
use App\Models\User;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class MobileUserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'mobile-users';

    protected static ?string $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?string $navigationGroup = 'User & Device';

    protected static ?string $navigationLabel = 'User Mobile';

    protected static ?string $modelLabel = 'User Mobile';

    protected static ?string $pluralModelLabel = 'Pengguna Aplikasi Mobile';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('user_type', 'mobile')
            ->withCount('projects');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = User::where('user_type', 'mobile')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function canViewAny(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->hasRole('super_admin') || $user->can('mobile_users.view'));
    }

    public static function canCreate(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->hasRole('super_admin') || $user->can('mobile_users.create'));
    }

    public static function canEdit(Model $record): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->hasRole('super_admin') || $user->can('mobile_users.update'));
    }

    public static function canDelete(Model $record): bool
    {
        $user = Auth::user();

        return $user !== null
            && $user->id !== $record->getKey()
            && ($user->hasRole('super_admin') || $user->can('mobile_users.delete'));
    }

    public static function canDeleteAny(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->hasRole('super_admin') || $user->can('mobile_users.delete'));
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas User Mobile')
                    ->description('Data akun pengguna yang mendaftar dari aplikasi Mobile Ruangin.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nama Lengkap')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('email')
                            ->label('Alamat Email')
                            ->email()
                            ->required()
                            ->unique(table: User::class, ignoreRecord: true)
                            ->maxLength(255),

                        Forms\Components\TextInput::make('phone')
                            ->label('No. WhatsApp')
                            ->placeholder('Contoh: 081234567890')
                            ->tel()
                            ->maxLength(30),

                        Forms\Components\TextInput::make('password')
                            ->label('Password')
                            ->password()
                            ->revealable()
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->minLength(8)
                            ->helperText(fn (string $operation): string => $operation === 'edit'
                                ? 'Kosongkan jika tidak ingin mengganti password.'
                                : 'Minimal 8 karakter.'),
                    ]),

                Forms\Components\Section::make('Paket Langganan & Status Akun')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('package_id')
                            ->label('Paket Aktif')
                            ->relationship(
                                name: 'package',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query->where('is_active', true)->orderBy('sort_order')
                            )
                            ->getOptionLabelFromRecordUsing(fn (Package $record): string => "{$record->name} — {$record->formattedPrice()}")
                            ->default(fn (): ?int => Package::query()->where('code', 'free')->value('id'))
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                $pkg = $state ? Package::find($state) : null;
                                if ($pkg && $pkg->is_pro && $pkg->duration_days !== null) {
                                    $set('package_expires_at', now()->addDays($pkg->duration_days)->toDateTimeString());
                                } else {
                                    $set('package_expires_at', null);
                                }
                            })
                            ->required(),

                        Forms\Components\DateTimePicker::make('package_expires_at')
                            ->label('Masa Aktif Sampai')
                            ->placeholder('Selamanya (Lifetime / Free)')
                            ->native(false),

                        Forms\Components\TextInput::make('package_note')
                            ->label('Catatan Paket / Konfirmasi WA')
                            ->placeholder('Contoh: Upgrade Pro Bulanan via WA')
                            ->maxLength(255),

                        Forms\Components\Toggle::make('is_active')
                            ->label('Akun Aktif')
                            ->default(true)
                            ->helperText('Jika dimatikan, token API di HP user langsung dicabut otomatis.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama')
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('phone')
                    ->label('No. WA')
                    ->placeholder('-')
                    ->searchable(),

                Tables\Columns\TextColumn::make('effective_package')
                    ->label('Paket Mobile')
                    ->badge()
                    ->state(function (User $record): string {
                        if ($record->hasExpiredPackage() && $record->package) {
                            return "{$record->package->name} (Expired)";
                        }

                        return $record->package?->name ?? 'Gratis (Free)';
                    })
                    ->color(function (User $record): string {
                        if ($record->hasExpiredPackage()) {
                            return 'danger';
                        }

                        return $record->isProActive() ? 'success' : 'gray';
                    }),

                Tables\Columns\TextColumn::make('package_expires_at')
                    ->label('Masa Aktif')
                    ->state(function (User $record): string {
                        if (! $record->package || ! $record->package->is_pro) {
                            return 'Free';
                        }

                        return $record->package_expires_at
                            ? $record->package_expires_at->format('d M Y')
                            : 'Selamanya (Lifetime)';
                    })
                    ->description(fn (User $record): ?string => $record->package_note),

                Tables\Columns\TextColumn::make('projects_count')
                    ->label('Proyek Sync')
                    ->badge()
                    ->color('info')
                    ->sortable(),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Daftar')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('package_id')
                    ->label('Filter Paket')
                    ->relationship('package', 'name'),

                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Status Akun')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
            ])
            ->actions([
                Tables\Actions\Action::make('assignPackage')
                    ->label('Ubah Paket (WA)')
                    ->icon('heroicon-o-sparkles')
                    ->color('primary')
                    ->modalHeading(fn (User $record): string => "Ubah Paket Langganan — {$record->name}")
                    ->visible(fn (): bool => Auth::user()?->can('packages.manage') ?? false)
                    ->fillForm(fn (User $record): array => [
                        'package_id' => $record->package_id,
                        'payment_method' => 'manual_wa',
                        'amount_paid_idr' => $record->package?->price_idr ?? 0,
                    ])
                    ->form([
                        Forms\Components\Select::make('package_id')
                            ->label('Pilih Paket Baru')
                            ->options(fn (): array => Package::query()
                                ->where('is_active', true)
                                ->orderBy('sort_order')
                                ->get()
                                ->mapWithKeys(fn (Package $p): array => [$p->id => "{$p->name} ({$p->formattedPrice()} · {$p->durationSummary()})"])
                                ->all())
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                $pkg = $state ? Package::find($state) : null;
                                if ($pkg) {
                                    $set('amount_paid_idr', $pkg->price_idr);
                                }
                            })
                            ->required(),

                        Forms\Components\Grid::make(2)
                            ->schema([
                                Forms\Components\Select::make('payment_method')
                                    ->label('Metode Aktivasi')
                                    ->options([
                                        'manual_wa' => 'Konfirmasi WhatsApp Manual',
                                        'transfer_bank' => 'Transfer Bank / QRIS Manual',
                                        'promo_admin' => 'Complimentary / Promo Admin',
                                    ])
                                    ->default('manual_wa')
                                    ->required(),

                                Forms\Components\TextInput::make('amount_paid_idr')
                                    ->label('Nominal Dibayar (Rp)')
                                    ->numeric()
                                    ->prefix('Rp')
                                    ->default(0)
                                    ->required(),
                            ]),

                        Forms\Components\DateTimePicker::make('custom_expires_at')
                            ->label('Tanggal Berakhir Kustom (Opsional)')
                            ->placeholder('Kosongkan agar otomatis sesuai durasi paket')
                            ->native(false),

                        Forms\Components\Textarea::make('notes')
                            ->label('Catatan Konfirmasi WA')
                            ->rows(2),
                    ])
                    ->action(function (User $record, array $data): void {
                        $pkg = Package::findOrFail($data['package_id']);
                        $customExpires = ! empty($data['custom_expires_at'])
                            ? Carbon::parse($data['custom_expires_at'])
                            : null;

                        $record->assignPackageManually(
                            newPackage: $pkg,
                            admin: Auth::user(),
                            amountPaidIdr: (int) ($data['amount_paid_idr'] ?? 0),
                            paymentMethod: (string) ($data['payment_method'] ?? 'manual_wa'),
                            notes: $data['notes'] ?? null,
                            customExpiresAt: $customExpires,
                        );

                        Notification::make()
                            ->title("Paket {$record->name} berhasil diubah ke {$pkg->name}!")
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('chatWa')
                    ->label('WA')
                    ->icon('heroicon-o-chat-bubble-oval-left-ellipsis')
                    ->color('success')
                    ->visible(fn (User $record): bool => filled($record->phone))
                    ->url(function (User $record): string {
                        $digits = preg_replace('/\D+/', '', (string) $record->phone) ?: '';
                        if (str_starts_with($digits, '0')) {
                            $digits = '62' . substr($digits, 1);
                        }
                        $pkgName = $record->package?->name ?? 'Free';
                        $msg = "Halo {$record->name}, akun Ruangin Anda dengan paket *{$pkgName}* sudah aktif.";

                        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($msg);
                    })
                    ->openUrlInNewTab(),

                Tables\Actions\Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (User $record): string => $record->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                    ->color(fn (User $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => static::canEdit($record))
                    ->action(function (User $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'User mobile diaktifkan' : 'User mobile dinonaktifkan & token HP dicabut')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PackageHistoriesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMobileUsers::route('/'),
            'create' => Pages\CreateMobileUser::route('/create'),
            'edit' => Pages\EditMobileUser::route('/{record}/edit'),
        ];
    }
}
