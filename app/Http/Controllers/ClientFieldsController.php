<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Support\ClientFields;
use App\Support\SfecRecipient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Réglage des champs obligatoires des clients (doc/champs-clients-configurables.md).
 */
class ClientFieldsController extends Controller
{
    public function edit(): View
    {
        $required = ClientFields::required();
        $submitted = old('submitted') ? (array) old('required', []) : null;
        $sfec = [];
        $missing = [];

        foreach (array_keys(ClientFields::TYPES) as $type) {
            // Un champ exigé par la facturation SFEC mais non configurable (le nom) n'est pas listé.
            $sfec[$type] = array_values(array_intersect(
                ClientFields::fieldsFor($type),
                SfecRecipient::REQUIRED[SfecRecipient::typeFor($type, null)]
            ));
            $missing[$type] = array_fill_keys($sfec[$type], 0);

            if ($submitted !== null) {
                $required[$type] = array_values(array_filter((array) ($submitted[$type] ?? []), 'is_string'));
            }
        }

        // Fiches déjà incomplètes, pour mesurer la portée du réglage.
        Client::whereIn('type', array_keys(array_filter($sfec)))
            ->get(['id', 'type', 'recipient_type', 'name', 'phone', 'email', 'niu'])
            ->each(function (Client $client) use (&$missing) {
                foreach (array_keys(SfecRecipient::clientIssues($client)) as $field) {
                    if (isset($missing[$client->type][$field])) {
                        $missing[$client->type][$field]++;
                    }
                }
            });

        return view('settings.client-fields', [
            'required' => $required,
            'sfec' => $sfec,
            'missing' => $missing,
            'isCustomized' => CompanySetting::current()->client_required_fields !== null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = ['required' => ['sometimes', 'array:'.implode(',', array_keys(ClientFields::TYPES))]];

        foreach (array_keys(ClientFields::TYPES) as $type) {
            $rules["required.$type"] = ['sometimes', 'array'];
            $rules["required.$type.*"] = ['string', Rule::in(ClientFields::fieldsFor($type))];
        }

        $validated = $request->validate($rules, [
            'required.array' => 'Le réglage envoyé est illisible.',
            'required.*.*.in' => 'Un des champs ne peut pas être réglé pour ce type de client.',
        ]);

        $settings = [];

        foreach (array_keys(ClientFields::TYPES) as $type) {
            $settings[$type] = array_values(array_unique($validated['required'][$type] ?? []));
        }

        CompanySetting::instance()->update(['client_required_fields' => $settings]);

        return redirect()->route('settings.client-fields.edit')->with('success', 'Champs des clients enregistrés.');
    }

    public function reset(): RedirectResponse
    {
        CompanySetting::instance()->update(['client_required_fields' => null]);

        return redirect()->route('settings.client-fields.edit')->with('success', "Réglage d'origine rétabli.");
    }
}
