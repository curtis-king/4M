{{-- Règles des champs clients côté navigateur, issues de ClientFields et SfecRecipient. --}}
@once
    @php
        $clientRules = [
            'required' => \App\Support\ClientFields::required(),
            'fields' => collect(array_keys(\App\Support\ClientFields::TYPES))
                ->mapWithKeys(fn ($type) => [$type => \App\Support\ClientFields::fieldsFor($type)]),
            'names' => \App\Support\ClientFields::attributes(),
            'sfec' => \App\Support\SfecRecipient::REQUIRED,
            'sfecLabels' => \App\Support\SfecRecipient::LABELS,
            'emailMax' => \App\Support\SfecRecipient::EMAIL_MAX,
        ];
    @endphp
    <script>
        window.ClientRules = {
            ...@js($clientRules),

            isRequired(type, field) {
                return (this.required[type] || []).includes(field);
            },

            // Même règle que SfecRecipient::typeFor().
            sfecType(type, recipient) {
                return ['entreprise', 'assureur'].includes(type) ? 'business' : (this.sfec[recipient] ? recipient : 'individual');
            },

            usable(field, value) {
                if (value === '') return false;
                if (field === 'phone') return /\d/.test(value);
                if (field === 'email') return value.length <= this.emailMax && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
                if (field === 'niu') return /^[MP][A-Z0-9]{15,16}$/.test(value.toUpperCase());
                return true;
            },

            // « e-mail manquant », « NIU invalide »… Le nom, toujours obligatoire, n'est pas rappelé.
            sfecIssues(type, recipient, values) {
                return this.sfec[this.sfecType(type, recipient)]
                    .filter((field) => field !== 'name')
                    .map((field) => [field, String(values[field] ?? '').trim()])
                    .filter(([field, value]) => !this.usable(field, value))
                    .map(([field, value]) => this.sfecLabels[field] + (value.replace(/[\s-]/g, '') === '' ? ' manquant' : ' invalide'));
            },
        };
    </script>
@endonce
