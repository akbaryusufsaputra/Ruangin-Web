<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers\PackageHistoriesRelationManager;
use App\Models\Package;
use App\Models\User;
use App\Support\RbacDefinitions;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'User Admin & Operator';

    protected static ?string $modelLabel = 'User Admin';

    protected static ?string $pluralModelLabel = 'User Admin & Operator';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_type', 'admin');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informasi Akun')
                    ->description('Atur identitas akun untuk login ke Web Admin maupun Aplikasi Mobile Ruangin.')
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
                            ->unique(ignoreRecord: true)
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

                Forms\Components\Section::make('Paket Langganan Mobile (Manual Payment)')
                    ->description('Hubungkan user dengan paket mobile. Untuk mencatat pembayaran manual via WA lengkap dengan riwayat, gunakan tombol "Ubah Paket (WA)" di tabel.')
                    ->columns(3)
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
                            ->label('Berlaku Sampai')
                            ->placeholder('Selamanya (Lifetime / Free)')
                            ->native(false),

                        Forms\Components\TextInput::make('package_note')
                            ->label('Catatan Paket / WA')
                            ->placeholder('Contoh: Lunas via WA 03/12')
                            ->maxLength(255),
                    ]),

                Forms\Components\Section::make('Hak Akses (Role) & Status Akun')
                    ->description('Pilih role pengguna dan kontrol status aktif akun.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('roles')
                            ->label('Role / Jabatan')
                            ->relationship(
                                name: 'roles',
                                titleAttribute: 'name',
                                modifyQueryUsing: function (Builder $query): Builder {
                                    $currentUser = Auth::user();
                                    if ($currentUser && ! $currentUser->hasRole('super_admin')) {
                                        $query->where('name', '!=', 'super_admin');
                                    }

                                    return $query;
                                }
                            )
                            ->getOptionLabelFromRecordUsing(fn ($record): string => RbacDefinitions::formatRoleName($record->name))
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->required(),

                        Forms\Components\Toggle::make('is_active')
                            ->label('Akun Aktif')
                            ->default(true)
                            ->disabled(fn (?User $record): bool => $record !== null && $record->id === Auth::id())
                            ->helperText('Jika dimatikan, sesi Web & Token API Mobile user ini langsung diputus otomatis.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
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

                Tables\Columns\TextColumn::make('roles.name')
                    ->label('Role')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => RbacDefinitions::formatRoleName($state))
                    ->color(fn (string $state): string => match ($state) {
                        'super_admin' => 'danger',
                        'admin' => 'warning',
                        'staff' => 'info',
                        default => 'gray',
                    }),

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

                        if ($record->package_expires_at === null) {
                            return 'Selamanya (Lifetime)';
                        }

                        return $record->package_expires_at->format('d M Y');
                    })
                    ->description(fn (User $record): ?string => $record->package_note),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->sortable(),

                Tables\Columns\TextColumn::make('last_login_at')
                    ->label('Login Terakhir')
                    ->dateTime('d M Y H:i')
                    ->placeholder('Belum pernah')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('package_id')
                    ->label('Filter Paket')
                    ->relationship('package', 'name'),

                Tables\Filters\SelectFilter::make('roles')
                    ->label('Filter Role')
                    ->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record): string => RbacDefinitions::formatRoleName($record->name)),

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
                    ->modalDescription('Gunakan menu ini setelah user melakukan request & konfirmasi pembayaran manual via WhatsApp.')
                    ->visible(fn (): bool => Auth::user()?->can('packages.manage') ?? false)
                    ->fillForm(fn (User $record): array => [
                        'package_id' => $record->package_id,
                        'payment_method' => 'manual_wa',
                        'amount_paid_idr' => $record->package?->price_idr ?? 0,
                        'notes' => null,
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
                                    ->label('Metode Pembayaran / Aktivasi')
                                    ->options([
                                        'manual_wa' => 'Konfirmasi WhatsApp Manual',
                                        'transfer_bank' => 'Transfer Bank / QRIS Manual',
                                        'promo_admin' => 'Complimentary / Tim Internal',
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
                            ->placeholder('Kosongkan agar dihitung otomatis sesuai durasi paket')
                            ->native(false),

                        Forms\Components\Textarea::make('notes')
                            ->label('Catatan Konfirmasi WA / Bukti Pembayaran')
                            ->placeholder('Contoh: Konfirmasi WA 0812xxx, transfer BCA lunas tgl 03/12')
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
                            ->body('Perubahan langsung tercatat di riwayat & siap tersinkron ke aplikasi mobile.')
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
                        $msg = "Halo {$record->name}, paket Ruangin Anda (*{$pkgName}*) sudah aktif. Silakan buka aplikasi Ruangin untuk sinkronisasi.";

                        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($msg);
                    })
                    ->openUrlInNewTab(),

                Tables\Actions\Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (User $record): string => $record->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                    ->color(fn (User $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => Auth::id() !== $record->id
                        && (Auth::user()?->can('update', $record) ?? false))
                    ->action(function (User $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'Akun berhasil diaktifkan' : 'Akun berhasil dinonaktifkan & token dicabut')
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
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
