<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VehicleBrandResource\Pages;
use App\Models\VehicleBrand;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class VehicleBrandResource extends Resource
{
    protected static ?string $model = VehicleBrand::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Catálogo de Marcas';

    protected static ?string $modelLabel = 'Marca';

    protected static ?string $pluralLabel = 'Catálogo de Marcas';

    protected static ?string $navigationGroup = 'Usuarios';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'staff_admin']) ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Marca Oficial')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nombre Oficial (Canónico)')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(120)
                            ->placeholder('Ej. BYD, Volkswagen, GAC'),
                        Forms\Components\Toggle::make('is_active')
                            ->label('Activa')
                            ->default(true),
                    ])->columns(2),
                Forms\Components\Section::make('Diccionario de Variantes / Alias')
                    ->description('Nombres escritos por clientes que se agruparán automáticamente bajo esta marca en los reportes.')
                    ->schema([
                        Forms\Components\Repeater::make('aliases')
                            ->relationship('aliases')
                            ->label('Variantes asociadas')
                            ->schema([
                                Forms\Components\TextInput::make('alias')
                                    ->label('Texto escrito por el cliente')
                                    ->required()
                                    ->maxLength(120)
                                    ->placeholder('Ej. Wolsvagen, B4YD, 6788 REK'),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Agregar variante')
                            ->grid(2),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Marca Oficial')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('aliases_count')
                    ->counts('aliases')
                    ->label('Variantes')
                    ->sortable()
                    ->badge(),
                Tables\Columns\TextColumn::make('aliases.alias')
                    ->label('Alias en diccionario')
                    ->badge()
                    ->color('gray')
                    ->limitList(6)
                    ->expandableLimitedList()
                    ->searchable(),
                Tables\Columns\IconColumn::make('is_active')
                    ->label('Activa')
                    ->boolean()
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Actualizado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageVehicleBrands::route('/'),
        ];
    }
}

