<?php

return [
    /*
     * Durée de conservation d'un brouillon de formulaire, en jours.
     * Chaque enregistrement repousse l'expiration à now() + retention_days.
     */
    'retention_days' => 7,

    // Taille maximale du payload JSON en clair, en octets (512 Kio).
    'max_payload_bytes' => 524288,

    // Nombre maximal de brouillons actifs par utilisateur.
    'max_per_user' => 100,

    // Délai d'inactivité avant l'enregistrement serveur (côté client).
    'debounce_ms' => 3000,

    // Préfixe des clés localStorage : {prefix}.{userId}.{formKey}.
    'local_key_prefix' => '4m.form-draft',
];
