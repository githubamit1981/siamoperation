<?php

namespace App\Http\Controllers;

use App\Models\Consignee;
use App\Models\Country;
use App\Models\CountryState;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Parties that can appear as consignor or consignee on a Lorry Receipt.
 *
 * Both masters are offered: the company's own customers, and the wider counterparty
 * list. A party added here lands in the consignee master, so it is reusable
 * on the next LR and on a job, rather than being typed again.
 */
class TradePartyController extends Controller
{
    /** @return array<int, array<string, mixed>> grouped for a select with optgroups */
    public static function options(): array
    {
        $customers = Customer::where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Customer $c) => [
                'key' => "customer:{$c->id}",
                'name' => $c->name,
                'gstin' => $c->gstin,
                'address' => collect([
                    $c->address,
                    collect([$c->city, $c->state?->name, $c->pincode])->filter()->join(', '),
                ])->filter()->join(', '),
            ]);

        $consignees = Consignee::where('is_active', true)
            ->with(['state'])
            ->orderBy('name')
            ->get()
            ->map(fn (Consignee $c) => [
                'key' => "consignee:{$c->id}",
                'name' => $c->name,
                'gstin' => $c->gstin,
                'address' => $c->postalAddress(),
            ]);

        return [
            'Customers' => $customers->values()->all(),
            'Other parties' => $consignees->values()->all(),
        ];
    }

    /**
     * Creates a party from the LR screen without losing what is already typed
     * into the form. Returns the new option so the browser can select it.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('masters_parties.create');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:120'],
            'pincode' => ['nullable', 'string', 'max:20'],
            'country_id' => ['nullable', 'exists:countries,id'],
            // Typed (or picked from the GeoNames suggestions) as a name, like the master forms; matched below.
            'country_state_id' => ['nullable', 'string', 'max:191'],
            'country_state_id_geocode' => ['nullable', 'string', 'max:20'],
            'gstin' => ['nullable', 'string', 'max:20', 'gstin'],
            'pan' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $existing = Consignee::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->first();

        if ($existing) {
            return response()->json([
                'message' => "\"{$existing->name}\" is already on the party list, so it has been selected.",
                'option' => $this->toOption($existing),
                'created' => false,
            ]);
        }

        // The state as typed is matched to that country's state (or added to the States master), as on the master forms.
        $data['country_id'] ??= Country::where('iso2', 'IN')->value('id');
        $data['country_state_id'] = filled($data['country_state_id'] ?? null)
            ? CountryState::resolveByName($data['country_state_id'], $data['country_id'], $data['country_state_id_geocode'] ?? null)
            : null;
        unset($data['country_state_id_geocode']);

        $party = Consignee::create($data + [
            'sanction_status' => 'clear',
            'is_active' => true,
        ]);

        return response()->json([
            'message' => "\"{$party->name}\" added to the party list.",
            'option' => $this->toOption($party),
            'created' => true,
        ], 201);
    }

    /** Reference data for the "add a party" dialog. */
    public function formData(): JsonResponse
    {
        return response()->json([
            'countries' => Country::orderByDesc('is_active')->orderBy('name')->get(['id', 'name']),
            'states' => CountryState::whereHas('country', fn ($q) => $q->where('iso2', 'IN'))
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    /** @return array<string, mixed> */
    private function toOption(Consignee $party): array
    {
        return [
            'key' => "consignee:{$party->id}",
            'name' => $party->name,
            'gstin' => $party->gstin,
            'address' => $party->postalAddress(),
        ];
    }
}
