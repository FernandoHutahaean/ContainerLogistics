<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function index(Request $request)
    {
        $island = $request->query('island');
        $locations = Location::query()
            ->where('is_active', true)
            ->when($island, fn ($q) => $q->where('island', $island))
            ->orderBy('island')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $locations->map(fn (Location $loc) => [
                'id' => $loc->id,
                'code' => $loc->code,
                'name' => $loc->name,
                'island' => $loc->island,
                'type' => $loc->type,
                'province' => $loc->province,
                'latitude' => (float) $loc->latitude,
                'longitude' => (float) $loc->longitude,
                'geofence_radius_m' => $loc->geofence_radius_m,
            ]),
        ]);
    }
}
