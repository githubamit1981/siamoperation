<?php

namespace App\Http\Controllers;

use App\Models\LrRegister;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The "+" beside the LR's drop point: adds a point to the list kept in Settings (Settings > Jobs > LR drop points). */
class LrDropPointController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('lr.create') || $request->user()->can('lr.edit'), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:60']], [], ['name' => 'drop point']);
        $name = trim(strip_tags($data['name']));

        $points = LrRegister::dropPoints();
        $existing = collect($points)->first(fn ($p) => mb_strtolower($p) === mb_strtolower($name));
        if ($existing) {
            return response()->json(['message' => "\"{$existing}\" is already on the list, so it has been selected.", 'option' => ['id' => $existing, 'label' => $existing, 'name' => $existing], 'created' => false]);
        }

        Setting::put('lr.drop_points', implode("\n", array_merge(array_values($points), [$name])), 'jobs');

        return response()->json(['message' => "Drop point \"{$name}\" added and selected.", 'option' => ['id' => $name, 'label' => $name, 'name' => $name], 'created' => true], 201);
    }
}
