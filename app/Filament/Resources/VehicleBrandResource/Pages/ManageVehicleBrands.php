<?php

namespace App\Filament\Resources\VehicleBrandResource\Pages;

use App\Filament\Resources\VehicleBrandResource;
use App\Models\VehicleBrand;
use App\Models\VehicleBrandAlias;
use App\Services\VehicleBrandNormalizer;
use Database\Seeders\VehicleBrandDictionarySeeder;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageVehicleBrands extends ManageRecords
{
    protected static string $resource = VehicleBrandResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('associate_unmapped')
                ->label('Asociar marca sin mapear')
                ->icon('heroicon-o-link')
                ->color('warning')
                ->form(function (): array {
                    $unmapped = VehicleBrandNormalizer::unmappedRawBrands();
                    $options = empty($unmapped) ? [] : array_combine($unmapped, $unmapped);

                    return [
                        Forms\Components\Select::make('raw_brand')
                            ->label('Marca detectada en vehículos / sesiones')
                            ->options($options)
                            ->searchable()
                            ->required()
                            ->helperText(
                                empty($options)
                                    ? 'Todas las marcas registradas ya están asociadas en el diccionario.'
                                    : count($options) . ' variante(s) detectada(s) sin asociación explícita.'
                            ),
                        Forms\Components\Select::make('vehicle_brand_id')
                            ->label('Asociar a Marca Oficial')
                            ->options(fn () => VehicleBrand::orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                    ];
                })
                ->action(function (array $data): void {
                    $raw = trim((string) $data['raw_brand']);
                    $normalized = VehicleBrandNormalizer::canonicalKey($raw);

                    VehicleBrandAlias::updateOrCreate(
                        ['normalized_alias' => $normalized],
                        [
                            'vehicle_brand_id' => $data['vehicle_brand_id'],
                            'alias' => $raw,
                        ]
                    );

                    VehicleBrandNormalizer::clearCache();

                    Notification::make()
                        ->title('Variante asociada correctamente')
                        ->body("'{$raw}' ahora se agrupará bajo la marca seleccionada.")
                        ->success()
                        ->send();
                }),

            Actions\Action::make('seed_defaults')
                ->label('Cargar diccionario base')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Cargar diccionario base de marcas')
                ->modalDescription('Esto agregará las marcas y variantes predefinidas que aún no existan en el diccionario sin borrar tus asociaciones personalizadas.')
                ->action(function (): void {
                    app(VehicleBrandDictionarySeeder::class)->run();

                    Notification::make()
                        ->title('Diccionario base cargado')
                        ->success()
                        ->send();
                }),

            Actions\CreateAction::make()
                ->label('Nueva Marca'),
        ];
    }
}

