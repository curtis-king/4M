@props(['fields', 'model', 'type', 'enabled' => 'true'])
{{-- Champs d'un client dans une fenêtre rapide : « model » est le préfixe Alpine des
     valeurs, « type » l'expression Alpine du type de client. Le composant Alpine
     parent fournit showsField(field). « enabled » lève les obligations quand la
     saisie est masquée, sinon le navigateur bloquerait l'envoi. --}}
@php
    $inputs = [
        'phone' => ['tel', 20, '+242 06 XXX XXXX'],
        'email' => ['email', 255, 'contact@exemple.cg'],
        'niu' => ['text', 17, 'M1234567890123456'],
        'rccm' => ['text', 50, 'Ex. CG-BZV-01-2026-B12-00001'],
        'contact_phone' => ['tel', 20, '+242 06 XXX XXXX'],
        'company_nif' => ['text', 50, ''],
        'company_rcs' => ['text', 50, ''],
    ];
    $class = 'block w-full rounded-lg border-gray-300 shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500';
@endphp
@foreach ($fields as $field)
    @php [$inputType, $max, $placeholder] = $inputs[$field] ?? ['text', 255, '']; @endphp
    <div x-show="showsField('{{ $field }}')">
        <label class="block text-xs font-medium text-gray-600 mb-1">
            {{ \App\Support\ClientFields::FIELDS[$field]['label'] }}
            <span x-show="ClientRules.isRequired({{ $type }}, '{{ $field }}')">*</span>
            @if ($field === 'city')
                <select x-model="{{ $model.$field }}" :required="{{ $enabled }} && ClientRules.isRequired({{ $type }}, 'city')" class="{{ $class }} mt-1">
                    <option value="">—</option>
                    @foreach (\App\Support\ClientFields::CITIES as $city)
                        <option value="{{ $city }}">{{ $city }}</option>
                    @endforeach
                </select>
            @else
                <input type="{{ $inputType }}" x-model="{{ $model.$field }}" maxlength="{{ $max }}" placeholder="{{ $placeholder }}"
                    :required="{{ $enabled }} && ClientRules.isRequired({{ $type }}, '{{ $field }}')" class="{{ $class }} mt-1">
            @endif
        </label>
    </div>
@endforeach
