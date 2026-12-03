<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UpgradeRequestResource\Pages;
use App\Models\Package;
use App\Models\UpgradeRequest;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class UpgradeRequestResource extends Resource
{
    protected static ?string $model = UpgradeRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Monetization';

    protected static ?string $navigationLabel = 'Request Upgrade (WA)';

    protected static ?string $modelLabel = 'Request Upgrade';

    protected static ?string $pluralModelLabel = 'Antrean Request Upgrade Paket';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $pending = UpgradeRequest::where('status', 'pending')->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Form $form): Form
    {
        return $form
            ->columns(2)
            ->schema([
                Forms\Components\Select::make('user_id')
                    ->label('Pengguna')
                    ->relationship('user', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),

                Forms\Components\Select::make('requested_package_id')
                    ->label('Paket Diminta')
                    ->options(fn (): array => Package::query()
                        ->where('is_active', true)
                        ->where('is_pro', true)
                        ->orderBy('sort_order')
                        ->get()
                        ->mapWithKeys(fn (Package $p): array => [$p->id => "{$p->name} — {$p->formattedPrice()}"])
                        ->all())
                    ->required(),

                Forms\Components\Textarea::make('user_note')
                    ->label('Catatan / Pesan WA dari User')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Waktu Request')
                    ->dateTime('d M Y H:i')
                    ->sortable(),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Pengguna')
                    ->description(fn (UpgradeRequest $record): string => $record->user?->email ?? '')
                    ->searchable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('currentPackage.name')
                    ->label('Paket Lama')
                    ->placeholder('Free')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('requestedPackage.name')
                    ->label('Paket Diminta')
                    ->description(fn (UpgradeRequest $record): string => $record->requestedPackage?->formattedPrice() ?? '')
                    ->badge()
                    ->color('primary'),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Menunggu WA',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('user_note')
                    ->label('Catatan User')
                    ->placeholder('-')
                    ->limit(40),

                Tables\Columns\TextColumn::make('processor.name')
                    ->label('Diproses Oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Menunggu WA',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Approve & Aktifkan')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (UpgradeRequest $record): bool => $record->status === 'pending' && (Auth::user()?->can('packages.manage') ?? false))
                    ->fillForm(fn (UpgradeRequest $record): array => [
                        'amount_paid_idr' => $record->requestedPackage?->price_idr ?? 0,
                        'payment_method' => 'manual_wa',
                        'admin_note' => 'Konfirmasi pembayaran via WA diterima.',
                    ])
                    ->form([
                        Forms\Components\TextInput::make('amount_paid_idr')
                            ->label('Nominal Dibayar (Rp)')
                            ->numeric()
                            ->prefix('Rp')
                            ->required(),

                        Forms\Components\Select::make('payment_method')
                            ->label('Metode Pembayaran')
                            ->options([
                                'manual_wa' => 'Konfirmasi WhatsApp Manual',
                                'transfer_bank' => 'Transfer Bank / QRIS Manual',
                                'promo_admin' => 'Complimentary / Promo Admin',
                            ])
                            ->default('manual_wa')
                            ->required(),

                        Forms\Components\DateTimePicker::make('custom_expires_at')
                            ->label('Tanggal Berakhir Kustom (Opsional)')
                            ->placeholder('Kosongkan agar otomatis sesuai durasi paket')
                            ->native(false),

                        Forms\Components\Textarea::make('admin_note')
                            ->label('Catatan Admin')
                            ->rows(2),
                    ])
                    ->action(function (UpgradeRequest $record, array $data): void {
                        $customExpires = ! empty($data['custom_expires_at'])
                            ? Carbon::parse($data['custom_expires_at'])
                            : null;

                        $record->approve(
                            admin: Auth::user(),
                            amountPaidIdr: (int) ($data['amount_paid_idr'] ?? 0),
                            paymentMethod: (string) ($data['payment_method'] ?? 'manual_wa'),
                            adminNote: $data['admin_note'] ?? null,
                            customExpiresAt: $customExpires,
                        );

                        Notification::make()
                            ->title('Request disetujui & paket langsung aktif!')
                            ->body('Email konfirmasi upgrade telah dikirim ke user.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('reject')
                    ->label('Tolak')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (UpgradeRequest $record): bool => $record->status === 'pending' && (Auth::user()?->can('packages.manage') ?? false))
                    ->form([
                        Forms\Components\Textarea::make('admin_note')
                            ->label('Alasan Penolakan')
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (UpgradeRequest $record, array $data): void {
                        $record->reject(Auth::user(), $data['admin_note'] ?? null);

                        Notification::make()
                            ->title('Request upgrade ditolak.')
                            ->warning()
                            ->send();
                    }),

                Tables\Actions\Action::make('chatWa')
                    ->label('WA')
                    ->icon('heroicon-o-chat-bubble-oval-left-ellipsis')
                    ->color('info')
                    ->visible(fn (UpgradeRequest $record): bool => filled($record->user?->phone))
                    ->url(function (UpgradeRequest $record): string {
                        $digits = preg_replace('/\D+/', '', (string) $record->user?->phone) ?: '';
                        if (str_starts_with($digits, '0')) {
                            $digits = '62' . substr($digits, 1);
                        }
                        $pkgName = $record->requestedPackage?->name ?? 'Pro';
                        $msg = "Halo {$record->user?->name}, kami menerima request upgrade Anda ke *{$pkgName}*.";

                        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($msg);
                    })
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageUpgradeRequests::route('/'),
        ];
    }
}
