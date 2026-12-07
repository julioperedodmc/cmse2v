<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Services\VehicleBrandNormalizer;
use Illuminate\Http\Request;

class VehicleController extends Controller
{
    /**
     * Lookup vehicle and associated owner(s) by plate (for scanner app).
     */
    public function lookup(Request $request)
    {
        $rawPlate = $request->query('placa', $request->query('plate'));

        if (empty($rawPlate) || trim((string) $rawPlate) === '') {
            return response()->json([
                'success' => false,
                'message' => 'La placa del vehículo es requerida.',
            ], 400);
        }

        $cleanPlate = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $rawPlate));

        if ($cleanPlate === '') {
            return response()->json([
                'success' => false,
                'message' => 'No se encontraron datos para la placa ingresada',
            ], 404);
        }

        $vehicles = Vehicle::with([
            'user.rfidTags' => function ($query) {
                $query->where('is_virtual', false);
            },
        ])
            ->where(function ($query) use ($cleanPlate) {
                $query->where('plate', $cleanPlate)
                    ->orWhereRaw("REPLACE(REPLACE(UPPER(plate), '-', ''), ' ', '') = ?", [$cleanPlate]);
            })
            ->get();

        if ($vehicles->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No se encontraron datos para la placa ingresada',
            ], 404);
        }

        $primaryVehicle = $vehicles->first();

        $owners = $vehicles
            ->pluck('user')
            ->filter()
            ->unique('id')
            ->values()
            ->map(function ($user) {
                $cards = $user->rfidTags->map(function ($tag) {
                    return [
                        'tag_code' => $tag->tag_code,
                        'nombre_tarjeta' => $tag->name,
                        'activo' => (bool) $tag->is_active,
                        'saldo' => (float) $tag->balance,
                        'moneda' => $tag->currency ?? 'BOB',
                    ];
                })->values();

                return [
                    'id' => $user->id,
                    'nombre' => $user->name,
                    'email' => $user->email,
                    'telefono' => $user->phone,
                    'documento' => $user->billing_document,
                    'rol' => 'Propietario',
                    'tarjetas' => $cards,
                ];
            });

        return response()->json([
            'success' => true,
            'vehiculo' => [
                'placa' => $primaryVehicle->plate,
                'marca' => VehicleBrandNormalizer::normalize($primaryVehicle->brand),
                'modelo' => $primaryVehicle->model,
                'color' => $primaryVehicle->color ?? null,
            ],
            'duenos' => $owners,
        ]);
    }
    /**
     * List user's vehicles.
     */
    public function index(Request $request)
    {
        $vehicles = $request->user()->vehicles;

        return response()->json([
            'status' => 'success',
            'data' => $vehicles
        ]);
    }

    /**
     * Register a new vehicle.
     */
    public function store(Request $request)
    {
        // Pre-clean plate for validation check (strip spaces, hyphens, non-alphanumeric, and uppercase)
        if ($request->has('plate')) {
            $cleanedPlate = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $request->input('plate')));
            $request->merge(['plate' => $cleanedPlate]);
        }

        $validated = $request->validate([
            'brand' => 'required|string|max:255',
            'model' => 'required|string|max:255',
            'plate' => ['required', 'string', 'regex:/^[0-9]{3,4}[A-Z]{3}$/'],
            'vin' => 'nullable|string|max:255',
            'battery_capacity' => 'nullable|numeric|min:0',
        ], [
            'plate.regex' => 'El formato de la placa boliviana debe ser de 3 o 4 números seguidos de 3 letras (ej. 123ABC o 1234ABC).',
        ]);

        $vehicle = $request->user()->vehicles()->create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Vehículo registrado exitosamente.',
            'data' => $vehicle
        ], 201);
    }

    /**
     * Delete user's vehicle.
     */
    public function destroy(Request $request, Vehicle $vehicle)
    {
        // Enforce owner deletion only
        if ($vehicle->user_id !== $request->user()->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'No autorizado para eliminar este vehículo.'
            ], 403);
        }

        $vehicle->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Vehículo eliminado exitosamente.'
        ]);
    }

    /**
     * Update user's vehicle.
     */
    public function update(Request $request, Vehicle $vehicle)
    {
        // Enforce owner update only
        if ($vehicle->user_id !== $request->user()->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'No autorizado para modificar este vehículo.'
            ], 403);
        }

        // Pre-clean plate for validation check (strip spaces, hyphens, non-alphanumeric, and uppercase)
        if ($request->has('plate')) {
            $cleanedPlate = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $request->input('plate')));
            $request->merge(['plate' => $cleanedPlate]);
        }

        $validated = $request->validate([
            'brand' => 'required|string|max:255',
            'model' => 'required|string|max:255',
            'plate' => ['required', 'string', 'regex:/^[0-9]{3,4}[A-Z]{3}$/'],
            'vin' => 'nullable|string|max:255',
            'battery_capacity' => 'nullable|numeric|min:0',
        ], [
            'plate.regex' => 'El formato de la placa boliviana debe ser de 3 o 4 números seguidos de 3 letras (ej. 123ABC o 1234ABC).',
        ]);

        $vehicle->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Vehículo actualizado exitosamente.',
            'data' => $vehicle
        ]);
    }

}
