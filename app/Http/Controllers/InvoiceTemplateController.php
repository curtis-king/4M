<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Support\InvoiceTemplate;
use App\Support\InvoiceTemplateSample;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Modèles de factures (doc/modeles-factures-configurables.md). */
class InvoiceTemplateController extends Controller
{
    public function edit(string $type = 'assureur'): View
    {
        $this->ensureType($type);

        // Après un refus, l'administrateur retrouve le modèle qu'il a soumis.
        $submitted = json_decode((string) old('template'), true);
        $template = is_array($submitted) ? InvoiceTemplate::make($type, $submitted) : InvoiceTemplate::for($type);

        return view('settings.invoice-templates', [
            'type' => $type,
            'config' => $template->toArray(),
            'blocks' => InvoiceTemplate::blocksFor($type),
            'elements' => InvoiceTemplate::elementsFor($type),
            'labels' => collect(InvoiceTemplate::labelsFor($type))->map(fn (array $label, string $key) => [
                'group' => $label['group'],
                'text' => InvoiceTemplate::defaultLabel($type, $key),
                'max' => $label['max'] ?? InvoiceTemplate::MAX_LABEL,
            ])->all(),
            'isCustomized' => isset(CompanySetting::current()->invoice_templates[$type]),
        ]);
    }

    public function update(Request $request, string $type): RedirectResponse
    {
        $this->ensureType($type);
        $validator = $this->validator($request, $type);

        if ($validator->fails()) {
            return redirect()->route('settings.invoice-templates.edit', $type)->withErrors($validator)->withInput();
        }

        $this->store($type, InvoiceTemplate::make($type, $validator->getData())->toArray());

        return redirect()->route('settings.invoice-templates.edit', $type)
            ->with('success', 'Modèle « '.InvoiceTemplate::TYPES[$type]['label'].' » enregistré.');
    }

    public function reset(string $type): RedirectResponse
    {
        $this->ensureType($type);
        $this->store($type, null);

        return redirect()->route('settings.invoice-templates.edit', $type)
            ->with('success', "Modèle d'origine rétabli.");
    }

    /** Rendu du modèle en cours d'édition avec des données fictives ; n'enregistre rien. */
    public function preview(Request $request, string $type): Response
    {
        $this->ensureType($type);
        $validator = $this->validator($request, $type);

        if ($validator->fails()) {
            return response('<p style="font: 14px sans-serif; color: #b91c1c;">'.e($validator->errors()->first()).'</p>', 422);
        }

        [$view, $data] = InvoiceTemplateSample::for($type);

        return response()->view($view, $data + [
            'company' => CompanySetting::current(),
            'template' => InvoiceTemplate::make($type, $validator->getData()),
        ]);
    }

    private function ensureType(string $type): void
    {
        abort_unless(isset(InvoiceTemplate::TYPES[$type]), 404);
    }

    /** Les autres types ne sont jamais touchés, même enregistrés au même moment. */
    private function store(string $type, ?array $template): void
    {
        CompanySetting::instance();

        DB::transaction(function () use ($type, $template) {
            $settings = CompanySetting::query()->lockForUpdate()->firstOrFail();
            $templates = is_array($settings->invoice_templates) ? $settings->invoice_templates : [];
            unset($templates[$type]);

            if ($template !== null) {
                $templates[$type] = $template;
            }

            $settings->update(['invoice_templates' => $templates ?: null]);
        });
    }

    private function validator(Request $request, string $type): ValidatorContract
    {
        $data = json_decode((string) $request->input('template'), true);
        $labels = InvoiceTemplate::labelsFor($type);
        $blocks = InvoiceTemplate::blocksFor($type);

        $rules = [
            'labels' => ['present', 'array:'.implode(',', array_keys($labels))],
            'hidden' => ['present', 'array', 'list'],
            'hidden.*' => ['string', Rule::in(array_keys(InvoiceTemplate::elementsFor($type)))],
            'blocks' => ['required', 'array', 'list', 'max:'.InvoiceTemplate::MAX_BLOCKS],
            'blocks.*.type' => ['required', 'string', Rule::in(array_keys($blocks))],
            'blocks.*.title' => ['nullable', 'string', 'max:80'],
            'blocks.*.body' => ['nullable', 'string', 'max:1000'],
            'blocks.*.align' => ['nullable', Rule::in(['left', 'center', 'right'])],
            'blocks.*.boxed' => ['nullable', 'boolean'],
        ];

        foreach ($labels as $key => $label) {
            $rules["labels.$key"] = ['nullable', 'string', 'max:'.($label['max'] ?? InvoiceTemplate::MAX_LABEL)];
        }

        return Validator::make(is_array($data) ? $data : [], $rules, [
            'blocks.required' => 'Le modèle envoyé est vide ou illisible.',
            'blocks.max' => 'Un modèle ne peut pas dépasser '.InvoiceTemplate::MAX_BLOCKS.' blocs.',
            'blocks.*.type.in' => "Un des blocs n'existe pas pour ce type de facture.",
            'blocks.*.title.max' => "Le titre d'un texte libre ne doit pas dépasser 80 caractères.",
            'blocks.*.body.max' => 'Un texte libre ne doit pas dépasser 1 000 caractères.',
            'labels.*.max' => 'Une désignation ne doit pas dépasser :max caractères.',
        ])->after(function (ValidatorContract $validator) use ($data, $blocks) {
            $list = is_array($data) && is_array($data['blocks'] ?? null) ? $data['blocks'] : [];
            $types = array_filter(array_map(fn ($block) => is_array($block) ? ($block['type'] ?? null) : null, $list), 'is_string');
            $counts = array_count_values($types);

            foreach ($blocks as $key => $block) {
                if (($block['locked'] ?? false) && ! isset($counts[$key])) {
                    $validator->errors()->add('blocks', '« '.$block['label'].' » est obligatoire sur une facture.');
                }

                if (! ($block['multiple'] ?? false) && ($counts[$key] ?? 0) > 1) {
                    $validator->errors()->add('blocks', '« '.$block['label'].' » ne peut figurer qu\'une seule fois.');
                }
            }
        });
    }
}
