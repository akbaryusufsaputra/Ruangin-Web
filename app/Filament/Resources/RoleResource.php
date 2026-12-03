<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RoleResource\Pages;
use App\Support\RbacDefinitions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Spatie\Permission\Models\Role;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Role & Hak Akses';

    protected static ?string $modelLabel = 'Role';

    protected static ?string $pluralModelLabel = 'Role & Hak Akses';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas Role')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Kode Role')
                            ->placeholder('Contoh: supervisor_lapangan')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->disabled(fn (?Role $record): bool => $record !== null && in_array($record->name, ['super_admin', 'admin', 'staff'], true))
                            ->dehydrated()
                            ->helperText('Role bawaan sistem (super_admin, admin, staff) tidak dapat diubah kodenya.'),

                        Forms\Components\TextInput::make('guard_name')
                            ->label('Guard')
                            ->default('web')
                            ->disabled()
                            ->dehydrated()
                            ->required(),
                    ]),

                Forms\Components\Section::make('Pengaturan Hak Akses (Permissions)')
                    ->description('Centang hak akses yang diizinkan untuk pengguna dengan role ini.')
                    ->schema([
                        Forms\Components\CheckboxList::make('permissions')
                            ->label('Daftar Hak Akses')
                            ->relationship(name: 'permissions', titleAttribute: 'name')
                            ->getOptionLabelFromRecordUsing(fn ($record): string => RbacDefinitions::permissionLabel($record->name))
                            ->descriptions(
                                collect(RbacDefinitions::permissions())
                                    ->mapWithKeys(fn (array $item, string $key): array => [$key => $item['description']])
                                    ->all()
                            )
                            ->searchable()
                            ->bulkToggleable()
                            ->columns(2),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Role')
                    ->formatStateUsing(fn (string $state): string => RbacDefinitions::formatRoleName($state))
                    ->description(fn (Role $record): string => "Kode: {$record->name}")
                    ->weight('bold')
                    ->searchable(),

                Tables\Columns\TextColumn::make('users_count')
                    ->label('Jumlah User')
                    ->counts('users')
                    ->badge()
                    ->color('primary'),

                Tables\Columns\TextColumn::make('permissions_count')
                    ->label('Jumlah Hak Akses')
                    ->counts('permissions')
                    ->badge()
                    ->color('success'),

                Tables\Columns\TextColumn::make('permissions.name')
                    ->label('Ringkasan Hak Akses')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => RbacDefinitions::permissionLabel($state))
                    ->limitList(4)
                    ->color('gray'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
