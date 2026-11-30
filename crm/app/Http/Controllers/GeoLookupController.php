<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cascading State and City lists on party forms (Customer, Vendor, Consignee, Company Entity), from the
 * free GeoNames web service: State depends on the chosen Country, City depends on the chosen State. Both
 * boxes stay plain text either way - a person can always type something not on the list instead of picking.
 *
 * With no query typed yet, both endpoints return the *whole* list for the country (or the state's busiest
 * cities), so the box behaves like a real dropdown the moment its parent is chosen - typing then narrows it.
 *
 * geonames.org needs a free account (config('services.geonames.username')). Without one, or if the service
 * is unreachable, both endpoints just return an empty list rather than failing the page - the boxes still
 * work, typed by hand.
 */
class GeoLookupController extends Controller
{
    private const TIMEOUT_SECONDS = 4;

    private const CACHE_TTL_HOURS = 24;

    /** @return JsonResponse array<int, array{name: string, code: string}> - `code` is GeoNames' own admin-1 code, passed back to scope cities() to this exact state */
    public function states(Request $request): JsonResponse
    {
        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $params = [
            'country' => strtoupper($data['country']),
            'featureCode' => 'ADM1',
            'maxRows' => 100,
            'orderby' => 'population',
            'style' => 'medium',
        ];

        if (filled($data['q'] ?? null)) {
            $params['name_startsWith'] = $data['q'];
        }

        $places = $this->search($params, "geo.states.{$data['country']}." . ($data['q'] ?? ''));

        return response()->json(collect($places)
            ->map(fn ($place) => ['name' => $place['name'] ?? null, 'code' => $place['adminCode1'] ?? null])
            ->filter(fn ($place) => filled($place['name']))
            ->unique('name')
            ->values());
    }

    /** @return JsonResponse array<int, string> place names */
    public function cities(Request $request): JsonResponse
    {
        $data = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'state' => ['nullable', 'string', 'max:20'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $params = [
            'country' => strtoupper($data['country']),
            'featureClass' => 'P',
            'maxRows' => 50,
            'orderby' => 'population',
            'style' => 'short',
        ];

        // Scoped to the exact state when we know its GeoNames admin code (set when the state was picked from
        // its own list); otherwise every city in the country is offered, still useful, just less precise.
        if (filled($data['state'] ?? null)) {
            $params['adminCode1'] = $data['state'];
        }

        if (filled($data['q'] ?? null)) {
            $params['name_startsWith'] = $data['q'];
        }

        $places = $this->search($params, "geo.cities.{$data['country']}." . ($data['state'] ?? '') . '.' . ($data['q'] ?? ''));

        return response()->json(collect($places)->pluck('name')->filter()->unique()->values());
    }

    /** @return array<int, array<string, mixed>> raw GeoNames place records, cached so the free daily credit limit lasts */
    private function search(array $params, string $cacheKey): array
    {
        $username = config('services.geonames.username');

        if (blank($username)) {
            return [];
        }

        return Cache::remember(mb_strtolower($cacheKey), now()->addHours(self::CACHE_TTL_HOURS), function () use ($params, $username) {
            try {
                $response = Http::timeout(self::TIMEOUT_SECONDS)
                    ->get('https://secure.geonames.org/searchJSON', $params + ['username' => $username]);

                return $response->successful() ? $response->json('geonames', []) : [];
            } catch (\Throwable $e) {
                // A slow or unreachable GeoNames service never breaks the form - it just offers no suggestions.
                Log::warning('GeoNames lookup failed: ' . $e->getMessage());

                return [];
            }
        });
    }
}
