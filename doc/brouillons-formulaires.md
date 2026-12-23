# Brouillons de formulaires (« saisie en cours »)

> Statut : **proposition technique — à valider avant implémentation**
> Date : 23 décembre 2026
> Périmètre : formulaires de saisie de l'application 4M (Laravel 13 / PHP 8.3)
> Objet : éviter la perte d’une saisie en cas de rafraîchissement, de fermeture
> d’onglet, d’expiration de session ou de changement de poste.

---

## 1. Contexte et objectif

Plusieurs formulaires longs (visite individuelle, visite groupée, devis, facture,
client) demandent une saisie de plusieurs minutes. Aujourd’hui, un rafraîchissement
accidentel, une fermeture de page, une expiration de session ou un changement de
poste fait perdre tout ou partie des données saisies. Laravel ne conserve les
valeurs que lors d’un échec de validation (`old()`), jamais lorsqu’on quitte la page.

L’objectif est de proposer une **sauvegarde automatique de la saisie en cours**,
puis une **reprise explicite** par l’utilisateur, y compris sur un autre poste.

### Ce que le système n’est pas

- Ce n’est **pas** un statut métier : les statuts `brouillon` des devis et
  factures (`devis.status`, `invoices.status`) restent inchangés et indépendants.
- Ce n’est **pas** une création de modèle métier anticipée : aucun `Visit`, `Devis`,
  `Invoice` ou `Client` n’est créé, modifié ou réservé avant la soumission réelle
  du formulaire.
- Ce n’est **pas** une restauration automatique : à l’ouverture du formulaire, les
  valeurs par défaut (ou les données du modèle en édition) restent affichées ; la
  saisie précédente est seulement signalée et proposée.

---

## 2. Décisions validées

| Sujet | Décision |
|---|---|
| Durée de conservation | **7 jours** glissants à compter de la dernière modification du brouillon. |
| Reprise | **Explicite** : bandeau « Vous avez une saisie en cours » + bouton « Reprendre ma saisie ». |
| Persistance | **Double** : copie locale immédiate (`localStorage`) + copie serveur (debounce 3 s + flush à la sortie) pour couvrir le changement de poste et l’expiration de session. |
| Stockage serveur | Table dédiée `form_drafts`, clé **utilisateur + formulaire**, payload JSON **chiffré** (`encrypted:array`). |
| Périmètre phase 1 | Visites (individuelle, groupée, édition), devis (création, édition), factures (création, édition), clients (création, édition). |
| Hors périmètre | Imports de fichiers (fichier non sérialisable), paramètres, catalogue, réactifs, rôles, modales de création rapide (client/contrat/agent), recherche globale. |
| Frontend | Alpine.js existant, **aucune dépendance nouvelle** : mixin `autoDraft(...)` + adaptateurs par formulaire (pas de sérialisation DOM générique). |
| Sécurité | Endpoints `auth` + CSRF, clés autorisées, limite de taille, rate limit, accès strictement propriétaire, droits et statut modifiable revérifiés à la reprise. |
| Déploiement | Sandbox d’abord ; production uniquement après validation explicite. |

---

## 3. Périmètre phase 1 et clés de brouillon

Chaque formulaire est identifié par une clé stable `form_key` :

| Formulaire | Clé | Route(s) concernée(s) |
|---|---|---|
| Visite individuelle — création | `visits.create` | `GET /visits/create` |
| Visite groupée — création | `visits.grouped.create` | `GET /visits/grouped/create` |
| Visite — édition | `visits.edit.{id}` | `GET /visits/{visit}/edit` |
| Devis — création | `devis.create` | `GET /devis/create` |
| Devis — édition | `devis.edit.{id}` | `GET /devis/{devis}/edit` |
| Facture — création | `invoices.create` | `GET /invoices/create` |
| Facture — édition | `invoices.edit.{id}` | `GET /invoices/{invoice}/edit` |
| Client — création | `clients.create` | `GET /clients/create` |
| Client — édition | `clients.edit.{id}` | `GET /clients/{client}/edit` |

Notes :

- Chaque enregistrement (visite, devis, facture, client) a sa propre clé
  d’édition : les brouillons de deux devis différents ne se mélangent pas.
- Les paramètres de préremplissage dans l’URL (`?client_id=…`, `?visit_id=…`)
  ne créent pas de clés distinctes ; ils servent uniquement de valeurs par défaut
  lorsque le brouillon n’est pas repris (même comportement qu’aujourd’hui).
- Les 9 formulaires gardent leurs contrôleurs et validations actuels : seule
  l’UX de sauvegarde est ajoutée.

---

## 4. Modèle de données

### 4.1 Table `form_drafts`

Nouvelle migration `database/migrations/2026_12_23_000001_create_form_drafts_table.php`
(ne jamais modifier une migration versionnée).

| Colonne | Type | Contraintes | Rôle |
|---|---|---|---|
| `id` | `bigIncrements` | PK | Identifiant technique. |
| `user_id` | `foreignId` | `constrained('users')->cascadeOnDelete()` | Propriétaire unique du brouillon. |
| `form_key` | `string(100)` | requis | Clé du formulaire (§ 3). |
| `payload` | `longText` | requis | État du formulaire, sérialisé JSON puis chiffré par Eloquent (`encrypted:array`). |
| `expires_at` | `timestamp` | requis, indexé | `now() + 7 jours` à chaque enregistrement. |
| `created_at` / `updated_at` | `timestamps` | | Suivi métier, affichage « enregistré à … ». |

Contraintes et index :

- `unique(['user_id', 'form_key'])` : un seul brouillon actif par utilisateur et
  par formulaire ; les sauvegardes successives font un **upsert**.
- Index sur `expires_at` pour la purge et les requêtes `active()`.

### 4.2 Modèle `App\Models\FormDraft`

- `$fillable = ['user_id', 'form_key', 'payload', 'expires_at']` (ou attributs PHP
  selon le style du projet).
- `casts()` :
  - `'payload' => 'encrypted:array'`
  - `'expires_at' => 'datetime'`
- Relation `user(): BelongsTo`.
- Scope `scopeActive($query)` : `where('expires_at', '>', now())`.
- Le chiffrement utilise `APP_KEY` existante ; aucun nouveau secret n’est ajouté.
  La base ne contient jamais le payload en clair. Conséquence assumée : une
  rotation ou perte de `APP_KEY` rend les brouillons existants illisibles ; ils
  sont alors simplement purgés/ignorés au bout de 7 jours.

### 4.3 Configuration

Fichier `config/form-drafts.php` (valeurs par défaut, pas de secret) :

```php
return [
    'retention_days' => 7,
    'max_payload_bytes' => 524288,   // 512 Kio de JSON en clair
    'max_per_user' => 100,           // brouillons actifs max par utilisateur
    'debounce_ms' => 3000,           // sauvegarde serveur après la dernière frappe
    'local_key_prefix' => '4m.form-draft',
];
```

---

## 5. API serveur

### 5.1 Routes

Ajout dans le groupe `Route::middleware('auth')->group(...)` de `routes/web.php`,
avec limitation de débit :

```php
Route::middleware('throttle:120,1')->prefix('form-drafts')->name('form-drafts.')->group(function () {
    Route::get('/{formKey}', [FormDraftController::class, 'show'])->name('show');
    Route::put('/{formKey}', [FormDraftController::class, 'update'])->name('update');
    Route::delete('/{formKey}', [FormDraftController::class, 'destroy'])->name('destroy');
});
```

- `PUT` et `DELETE` sont protégés par le middleware CSRF web standard : le client
  envoie l’en-tête `X-CSRF-TOKEN` lu dans `<meta name="csrf-token">`.
- `{formKey}` accepte les points (ex. `visits.edit.12`) ; contrainte de route
  `where('formKey', '[A-Za-z0-9._-]+')`.
- Un invité ou une session expirée reçoivent la réponse JSON 401 existante
  (`bootstrap/app.php` : « Votre session a expiré… »). Le client bascule alors
  l’indicateur sur « brouillon local uniquement » sans bloquer la saisie.

### 5.2 `GET /form-drafts/{formKey}` — charger un brouillon

Réponse `200` :

```json
{
  "form_key": "devis.create",
  "payload": { "client_id": "12", "items": [ ... ] },
  "saved_at": "2026-12-23T10:15:00.000000Z",
  "expires_at": "2026-12-30T10:15:00.000000Z",
  "is_expired": false
}
```

- Si aucun brouillon actif : `404` JSON `{ "message": "Aucun brouillon." }`.
- Si le brouillon existe mais `expires_at <= now()` : il est supprimé et `404`.
- Si la cible n’est plus modifiable (ex. devis/facture sortis de `brouillon`,
  visite facturée, client supprimé) : le brouillon est supprimé et `409` JSON
  `{ "message": "Ce formulaire n'est plus modifiable." }`.

### 5.3 `PUT /form-drafts/{formKey}` — enregistrer (upsert)

Corps JSON :

```json
{
  "payload": { "client_id": "12", "items": [ ... ] }
}
```

Traitement :

1. Authentification (`auth`) et CSRF (middleware web).
2. Validation de la clé via le registre (`FormDraftRegistry`) et des droits
   (§ 6). Refus `403`/`422` sans écrire.
3. Validation de la forme : `payload` doit être un tableau/objet JSON (pas un
   scalaire), profondeur et taille contrôlées ; JSON ré-encodé ≤
   `max_payload_bytes` (`422` sinon).
4. Suppression des brouillons expirés de l’utilisateur (purge opportuniste).
5. Upsert sur `(user_id, form_key)` :
   - `payload` chiffré,
   - `expires_at = now()->addDays(config('form-drafts.retention_days'))`.
6. Si l’utilisateur dépasse `max_per_user` brouillons actifs, suppression du plus
   ancien (`updated_at` le plus bas) avant/après l’écriture.
7. Réponse `200` :

```json
{
  "form_key": "devis.create",
  "saved_at": "2026-12-23T10:15:00.000000Z",
  "expires_at": "2026-12-30T10:15:00.000000Z"
}
```

Aucun modèle métier n’est créé ni modifié.

### 5.4 `DELETE /form-drafts/{formKey}` — supprimer

- Supprime le brouillon de l’utilisateur pour cette clé.
- Réponse `204` idempotente (même si le brouillon n’existe pas).

---

## 6. Autorisations et validation des clés

`App\Services\FormDraftRegistry` (ou `FormDraftAuthorizer`) centralise la liste
blanche et les contrôles. Une clé hors liste est refusée (`422`) sur les trois
endpoints.

| Clé | Permission requise | Contrôle métier supplémentaire |
|---|---|---|
| `visits.create` | `create visit` | — |
| `visits.grouped.create` | `create visit` | — |
| `visits.edit.{id}` | `edit visit` | La visite existe et n’est pas facturée (`! $visit->isBilled()`). |
| `devis.create` | `create devis` | — |
| `devis.edit.{id}` | `edit devis` | Le devis existe et `status === 'brouillon'`. |
| `invoices.create` | `create invoice` | — |
| `invoices.edit.{id}` | `edit invoice` | La facture existe et `status === 'brouillon'`. |
| `clients.create` | `create client` | — |
| `clients.edit.{id}` | `edit client` | Le client existe. |

Règles complémentaires :

- **Propriété stricte** : toutes les lectures/écritures/suppressions filtrent par
  `user_id = auth()->id()`. Le brouillon d’un autre utilisateur est invisible
  (`404`), jamais retourné ni écrasé.
- **Revérification à la reprise** : les droits et le statut modifiable sont
  contrôlés au moment du `GET` ; un brouillon devenu obsolète est supprimé.
- **Aucune confiance dans le client** : le serveur ne fait jamais confiance à la
  clé ni au contenu ; il ne journalise pas le payload (données potentiellement
  personnelles : noms, téléphones, montants).
- **Isolation des erreurs** : une réponse 401/403/419/422/429/500 côté brouillon
  n’empêche jamais la soumission normale du formulaire.

---

## 7. Expérience utilisateur

### 7.1 Bandeau de reprise

À l’ouverture d’un formulaire, si un brouillon actif existe (serveur et/ou local),
un bandeau non bloquant est affiché en haut du formulaire :

> **Vous avez une saisie en cours**
> Enregistrée le 23/12/2026 à 10:15.
> [ Reprendre ma saisie ]  [ Ignorer ]

- Le bandeau n’est **jamais** affiché automatiquement avec les données restaurées :
  le formulaire reste dans son état par défaut (ou état du modèle en édition).
- « Reprendre ma saisie » recharge le payload (serveur si plus récent que le local,
  sinon local), l’applique via l’adaptateur du formulaire, recalcule les totaux et
  affiche une confirmation discrète :
  « Saisie restaurée depuis votre brouillon du 23/12/2026 à 10:15. »
- « Ignorer » masque le bandeau pour cette visite de page. Le brouillon n’est pas
  supprimé ; il sera écrasé à la prochaine modification ou expirera à 7 jours.
- En cas d’échec de reprise (brouillon expiré entre-temps, 404/409/réseau), message
  explicite : « Ce brouillon n’est plus disponible. » (ou « Impossible de charger
  le brouillon, réessayez. »), bannière refermée ou maintenue selon le cas.
- Les erreurs de validation serveur (`$errors->any()`, retour arrière avec `old()`)
  suppriment l’affichage du bandeau : le formulaire est déjà repeuplé par la
  soumission précédente.

### 7.2 Indicateur d’état de sauvegarde

Près des boutons d’action du formulaire (ou en pied de bandeau), un indicateur
discret et accessible (`aria-live="polite"`) affiche l’un des états :

| État | Libellé |
|---|---|
| `idle` | rien (ou « Brouillon automatique activé ») |
| `saving` | « Enregistrement du brouillon… » |
| `saved` | « Brouillon enregistré à 10:15 » |
| `local` | « Enregistré sur cet appareil uniquement » (session expirée / serveur indisponible) |
| `error` | « Brouillon non enregistré — nouvelle tentative… » |

L’indicateur ne bloque jamais la saisie ni le bouton de soumission.

### 7.3 Déclenchement de la sauvegarde

- **Local** : à chaque modification (immédiat ou debounce court ~300 ms), écriture
  dans `localStorage` sous la clé
  `4m.form-draft.{userId}.{formKey}` avec `{ savedAt, payload }`.
  La clé inclut l’identifiant utilisateur pour éviter qu’un autre compte sur le
  même poste ne voie le brouillon.
- **Serveur** : debounce **3 s** après la dernière modification (`debounce_ms`),
  puis `PUT`. En cas d’échec réseau/5xx, nouvel essai avec backoff léger (ex. 5 s,
  15 s, 60 s) sans boucle agressive ; l’état reste `local`/`error`.
- **Sortie de page** : sur `pagehide` (et `visibilitychange` → `hidden`), envoi
  immédiat de la dernière version :
  - via `fetch(..., { method: 'PUT', keepalive: true, credentials: 'same-origin',
    headers: { 'X-CSRF-TOKEN': …, 'Content-Type': 'application/json', 'Accept': 'application/json' } })`
    si la taille du corps est compatible avec `keepalive` (≤ ~60 Ko) ;
  - sinon sauvegarde locale seule (déjà faite) et régularisation au prochain
    chargement du formulaire sur ce poste.
- **Reprise / resynchronisation locale** : à l’ouverture, si le brouillon local
  est plus récent que le brouillon serveur, le local est ré-uploadé en arrière-plan
  (sans restaurer le formulaire) afin qu’il soit disponible depuis un autre poste.
- **Pas de `beforeunload` bloquant** ni de dialogue navigateur.

### 7.4 Après soumission réussie

- Le contrôleur (`store`/`update`) supprime le brouillon serveur de la clé
  concernée après succès de l’enregistrement métier.
- Il redirige avec un flash technique `draft_cleared` = clé du formulaire ; le
  layout (`resources/views/layouts/app.blade.php`) inclut un petit script qui
  supprime la copie `localStorage` correspondante pour l’utilisateur connecté.
- En cas d’échec de validation, le brouillon n’est pas supprimé ; le formulaire
  affiche les erreurs et `old()`, bandeau masqué (§ 7.1). La prochaine
  modification relance l’autosave.
- En cas de clic « Annuler » / navigation vers une autre page : le brouillon
  reste disponible 7 jours (comportement voulu).

### 7.5 Expiration et cycle de vie

- Un brouillon dont `expires_at <= now()` n’est jamais proposé ni retourné ; il
  est supprimé à la lecture ou par la purge.
- La copie locale est ignorée (et supprimée) si `savedAt` date de plus de 7 jours.
- **Purge planifiée** : commande `form-drafts:purge` (`php artisan form-drafts:purge`)
  supprimant les lignes `expires_at <= now()` et journalisant le nombre supprimé.
  Planification quotidienne dans `routes/console.php` via
  `Schedule::command('form-drafts:purge')->daily()`.
- **Purge opportuniste** : à chaque `PUT`, les brouillons expirés de l’utilisateur
  sont supprimés. Ainsi la rétention de 7 jours est respectée même si le cron
  `schedule:run` du serveur n’est pas actif. Le guide de déploiement devra
  mentionner la vérification du cron pour une purge globale régulière.
- **Changement de poste** : fonctionne via le serveur (brouillon retrouvé par
  `user_id + form_key`). L’horloge serveur (`UTC`, `expires_at`) fait foi.
- **Plusieurs onglets / postes simultanés** : dernière écriture gagnante, sans
  fusion ni verrou. Limite documentée et acceptée en phase 1.

---

## 8. Architecture frontend

### 8.1 Fichiers

| Fichier | Rôle |
|---|---|
| `resources/js/form-drafts.js` | Mixin `window.autoDraft(...)`, gestion locale/serveur, debounce, flush, indicateur, bandeau, restauration. |
| `resources/js/app.js` | `import './form-drafts';` avant `Alpine.start()`. |
| `resources/views/components/form-draft-banner.blade.php` | Bandeau Alpine « Vous avez une saisie en cours » + bouton « Reprendre ma saisie » + indicateur d’état, réutilisé par les 9 formulaires. |
| `resources/views/layouts/app.blade.php` | Script de nettoyage `localStorage` sur flash `draft_cleared`. |
| 9 vues formulaires | Ajout de `autoDraft(...)` dans l’objet Alpine existant, attributs `data-draft-*` sur le `<form>`, inclusion du bandeau. |
| `app/Http/Controllers/FormDraftController.php` | Endpoints JSON `show`/`update`/`destroy`. |
| `app/Services/FormDraftService.php` | Upsert, lecture, suppression, purge, métadonnées pour la vue. |
| `app/Services/FormDraftRegistry.php` | Liste blanche des clés + vérifications permissions/statut. |
| `app/Models/FormDraft.php` | Modèle Eloquent. |
| `app/Console/Commands/PurgeFormDraftsCommand.php` | Commande `form-drafts:purge`. |
| `config/form-drafts.php` | Constantes de rétention/limites/debounce. |

Aucune dépendance npm/composer nouvelle.

### 8.2 Contrat d’adaptateur

Chaque formulaire fournit un adaptateur explicite (sérialisation des propriétés
Alpine et des champs non liés à `x-model`, pas de parcours DOM générique) :

```js
autoDraft({
    formKey: 'visits.create',        // ou `visits.edit.{id}` injecté par Blade
    collect() { /* retourne l'objet JSON à sauvegarder */ },
    apply(payload) { /* réapplique le payload dans l'état Alpine et les champs */ },
    isEmpty(payload) { /* optionnel : vrai si rien de significatif à reprendre */ },
    afterApply() { /* optionnel : recalculs (totaux, loadClientData, etc.) */ },
})
```

Le mixin expose dans le composant Alpine :

- état : `draftAvailable`, `draftSavedAt`, `draftSource` (`server`/`local`),
  `draftStatus` (`idle`/`saving`/`saved`/`local`/`error`), `draftBannerOpen`,
  `draftNotice` ;
- méthodes : `initAutoDraft()`, `restoreDraft()`, `dismissDraft()`,
  `scheduleDraftSave()`, `flushDraft()`, `clearDraft()` ;
- il lit la métadonnée serveur injectée par Blade
  (`data-draft-server="1" data-draft-saved-at="…"`) et la copie locale.

Le bandeau et le mixin vivent dans le même périmètre `x-data` que le formulaire
pour appeler directement l’adaptateur et l’état Alpine ; le bandeau est inclus
en tête du `<form>`.

### 8.3 Adaptateurs par formulaire

| Formulaire | État collecté / restauré | Points d’attention |
|---|---|---|
| `visits.create` (`visitForm()`) | `clientId`, `clientSearch`, `selectedContractId`, `selectedAgentIds`, `rows` (lignes d’examens), `globalDiscount`, `isAlimentaire`, `status`, `paymentAmount`, `paymentTouched`, `paymentMethod`, champs non Alpine : `agent_ids[]`, `beneficiary_name`, `objet`, `visit_date`, `produit_alimentaire`, `numero_lot`, `origine_produit`, `date_prelevement`, `type_controle`, `statut_resultat`, `discount_value`, `notes`, `print_invoice`. | Après `apply`, recharger `loadClientData()` pour agents/contrats puis réappliquer `selectedContractId`/`selectedAgentIds` (garde anti-réponse obsolète). Dates via setter `input.value` pour mettre à jour flatpickr. Ne pas restaurer `after_save`. `paymentTouched` permet de ne pas écraser un montant reçu saisi à la main. |
| `visits.edit.{id}` (`visitForm()`) | Mêmes champs que `visits.create` (sans paiement/impression), plus `agents`/`contracts` initiaux. | Même précaution de rechargement des agents/contrats ; ne pas toucher à l’identifiant de visite. |
| `visits.grouped.create` (`groupedVisitForm()`) | `clientId`, `clientSearch`, `selectedContractId`, `defaultDate`, `entries` (employés, `exam_items`, options alimentaires, remise, montant reçu, agent libre) ; `newAgent`/`newAgentOpen`/`savingAgent` exclus. | Après `apply`, recharger `companyAgents`/`contracts` via l’API client puis remapper les `agentMode` (id ou `free`). Le champ `defaultDate` est aussi sur l’input date. Adapter le plus volumineux : tester plusieurs employés/lignes. |
| `devis.create` (`devisForm()`) | `selectedClientId`, `clientSearch`, `isWalkIn`, `walkInName`, `payment_mode`, `items`, `catFilter`, `discount_type`, `discount_value`, `tax_rate` ; champs : `agent_id`, `date`, `due_date`, `currency`, `subject`, `sample_nature`, `company_site`, `notes`. | Recalculer les lignes (`calcLine`/totaux) après dépôt ; recharger les agents du client (`loadClientData`) sans écraser `agent_id` restauré s’il est encore valide. |
| `devis.edit.{id}` (`devisForm()`) | Mêmes champs que `devis.create`. | Idem ; le statut modifiable est déjà vérifié par le serveur/contrôleur. |
| `invoices.create` (`invoiceForm()`) | `selectedClientId`, `clientSearch`, `isWalkIn`, `walkInName`, `items`, `catFilter`, `invoiceType`, `discount_type`, `discount_value`, `tax_rate`, `selectedContractId` ; champs : `agent_id`, `recipient_type`, `date`, `due_date`, `currency`, `payment_status`, `subject`, `sample_nature`, `company_site`, `pec_number`, `notes`. | `loadClientData()` réinitialise `selectedContractId` sur le contrat actif : l’adaptateur doit mémoriser le contrat restauré et le réappliquer après le chargement s’il existe encore. Conserver `source_visit_id` des lignes issues d’une visite. |
| `invoices.edit.{id}` (`invoiceForm()`) | Mêmes champs que `invoices.create`. | Même précaution `loadClientData()`/`selectedContractId` ; ne pas restaurer les champs de certification/paiements. |
| `clients.create` (`clientForm()`) | `clientType`, `recipientType`, `covered`, `showFiscal` + champs : `name`, `phone`, `email`, `city`, `address`, `contact_name`, `contact_phone`, `assureur_id`, `coverage_rate`, `company_name`, `company_nif`, `company_rcs`, `niu`, `rccm`, `is_taxable`, `notes`. | Réappliquer `onTypeChange()`/visibilité des blocs sans écraser les valeurs restaurées ; ne pas restaurer l’état `submitting`. |
| `clients.edit.{id}` (`clientForm()`) | `clientType`, `recipientType`, `covered`, `showFiscal` + champs du client (hors agents/sites/contrats gérés par leurs propres formulaires). | Même logique ; les sous-formulaires (agents, sites, contrats) ont leurs requêtes propres et ne sont pas inclus en phase 1. |

Règles communes de sérialisation :

- Ne jamais inclure `_token`, mots de passe, `submitting`, identifiants de
  requête éphémères, ni données d’autres formulaires/modales.
- Ne restaurer que des clés connues de l’adaptateur (liste blanche côté client) :
  un payload altéré ne peut pas injecter de HTML ; les valeurs passent par
  `x-model`, attributs/valeurs d’inputs, jamais par `innerHTML`.
- Les identifiants référentiels (client, contrat, agent, service) sont réappliqués
  seulement s’ils existent encore dans les listes chargées ; sinon la valeur est
  ignorée proprement (pas de plantage).
- Les champs date mettent à jour à la fois la valeur ISO et l’affichage français
  flatpickr via le setter existant (`resources/js/app.js`).
- Les valeurs monétaires/numériques restaurées sont converties en nombres quand
  les composants utilisent `x-model.number`, sans `NaN`.

---

## 9. Intégration views / contrôleurs

- Les 9 vues : `<form ... data-draft-key="{{ $formKey }}" data-draft-server="{{ $draftMeta ? '1' : '0' }}" data-draft-saved-at="{{ $draftMeta?->updated_at?->toIso8601String() }}">`
  (ou valeur équivalente), ajout de `...autoDraft({...})`, appel de
  `initAutoDraft()` dans le `init()` Alpine existant (ou via `initAutoDraft`
  nommé par le mixin si Alpine fusionne les `init`), et inclusion du bandeau
  dans le `<form>`.
- Clé d’édition : `visits.edit.{id}`, etc., calculée dans la vue à partir du
  modèle.
- Métadonnées serveur : chaque contrôleur `create`/`edit` concerné peut passer
  `$draftMeta = app(FormDraftService::class)->metaFor($request->user(), $formKey)`
  (lecture légère `updated_at`, `expires_at`, sans déchiffrer le payload), ou le
  bandeau demande la métadonnée via une méthode de service appelée depuis la vue.
  Choix d’implémentation : privilégier une donnée explicite passée par le
  contrôleur, testable, sans requête cachée dans Blade.
- Les contrôleurs `store`/`update` des 4 ressources :
  - après succès uniquement, `FormDraftService::deleteFor($user, $formKey)` et
    redirection avec flash `draft_cleared` = `$formKey` ;
  - aucune modification de la validation métier ni des transactions existantes
    (la suppression du brouillon intervient après la sauvegarde réussie).
- La vue layout lit `session('draft_cleared')` pour supprimer la clé locale
  correspondante de l’utilisateur courant.

---

## 10. Tests prévus

### 10.1 Tests feature serveur (`tests/Feature/FormDraftTest.php`)

- Invité → `401` JSON sur GET/PUT/DELETE (et redirection HTML hors JSON).
- Authentifié sans permission requise → `403` pour une clé de création/édition
  correspondante.
- Clé inconnue (`foo.bar`, `visits.edit.abc`, id négatif) → `422`.
- `PUT` crée puis met à jour le même brouillon (upsert, un seul enregistrement
  pour `user_id + form_key`), `expires_at` repoussé à +7 jours.
- Le payload est chiffré en base : la valeur brute en base ne contient pas le
  texte en clair, mais le modèle le restitue via `encrypted:array`.
- `GET` retourne le payload au propriétaire ; un autre utilisateur reçoit `404`
  et ne peut ni lire, ni écraser, ni supprimer le brouillon.
- `DELETE` supprime uniquement le brouillon de l’utilisateur, `204` idempotent.
- Payload non-objet, trop volumineux (> `max_payload_bytes`) → `422`.
- Cible non modifiable : devis non `brouillon`, facture non `brouillon`, visite
  facturée, client supprimé → refus à l’enregistrement et `409` + suppression à
  la lecture.
- Expiration : avec `travel(8)->days()`, `GET` → `404` et ligne supprimée ;
  `expires_at` expiré n’apparaît plus dans les métadonnées.
- Purge : `php artisan form-drafts:purge` supprime les expirés, conserve les
  actifs, retourne le compteur ; test de la commande.
- Limite `max_per_user` : le plus ancien brouillon actif est évincé.
- Aucune création/modification de modèle métier (`Visit`, `Devis`, `Invoice`,
  `Client`) lors d’un `PUT` de brouillon.
- Rate limiting : au-delà de 120 requêtes/minute → `429`.

### 10.2 Tests de rendu / non-régression

- Les 9 pages de formulaire répondent `200` et contiennent : la clé attendue, les
  attributs `data-draft-*`, le bandeau « Vous avez une saisie en cours » et le
  bouton « Reprendre ma saisie ».
- Sans brouillon : le formulaire reste identique (valeurs par défaut / modèle) et
  le bandeau est présent mais masqué (`x-cloak`) ; avec brouillon actif, la
  métadonnée serveur est fournie à la vue.
- Après `store`/`update` réussi, le brouillon correspondant est supprimé et le
  flash `draft_cleared` est présent ; après échec de validation, le brouillon est
  conservé.
- Non-régression : la suite existante complète (`php artisan test`) reste verte.

### 10.3 Vérifications manuelles navigateur (sandbox)

- Saisie partielle → attendre 3 s → indicateur « Brouillon enregistré » → refresh →
  bandeau affiché, formulaire non auto-rempli → « Reprendre ma saisie » →
  valeurs, lignes, dates, client/contrats/agents, totaux restaurés.
- Fermeture immédiate d’onglet après frappe (< 3 s) → `pagehide` envoie le
  brouillon (ou copie locale conservée) → réouverture → reprise OK.
- Deux comptes différents sur le même navigateur : aucun mélange de brouillons.
- Connexion sur un autre navigateur/poste → bandeau présent via serveur → reprise.
- Session expirée pendant la saisie → bascule « Enregistré sur cet appareil
  uniquement », pas de perte, message non bloquant.
- Soumission réussie → plus de bandeau à la prochaine ouverture ; « Annuler » →
  brouillon toujours proposé.
- Comportement sur mobile (ergonomie du bandeau, boutons accessibles).

---

## 11. Critères d’acceptation

1. Une saisie interrompue par refresh, fermeture d’onglet, expiration de session
   ou changement de poste est proposée à la reprise pendant 7 jours.
2. Aucune donnée n’est restaurée automatiquement ; l’utilisateur voit
   « Vous avez une saisie en cours » et déclenche « Reprendre ma saisie ».
3. Les 9 formulaires du périmètre restaurent correctement champs simples, listes
   dynamiques, dates (flatpickr), client/contrats/agents et totaux, sans erreur JS.
4. Les brouillons sont chiffrés en base, strictement privés à leur utilisateur,
   limités en taille/nombre et purgés à 7 jours (commande planifiée + purge
   opportuniste).
5. Les droits et statuts modifiables sont revérifiés côté serveur ; un brouillon
   rattaché à un document verrouillé n’est plus proposé.
6. Une soumission réussie nettoie le brouillon serveur et local ; un échec de
   validation conserve le brouillon et n’affiche pas le bandeau.
7. Aucun changement de comportement métier (statuts `brouillon`, totaux, SFEC,
   numérotation) et aucun modèle métier créé par le brouillon.
8. Tests complets verts, Pint OK, `php -l` OK, build Vite mis à jour si
   `resources/js/app.js` modifié, validation sur le sandbox avant toute
   production.

---

## 12. Déploiement et exploitation

1. Développer sur une branche `feature/brouillons-formulaires` depuis `develop`.
2. Tests : `php artisan test`, `php -l`, `vendor/bin/pint --test <fichiers touchés>`.
3. `npm run build` (car `resources/js/app.js` change), puis `git add -f public/build`.
4. Fusionner dans `develop` (`--no-ff`), pousser et déployer sur le **sandbox** :
   `composer install --no-dev --optimize-autoloader`, `migrate --force`,
   copie `public/build`, `optimize:clear`, `config:cache`, `view:cache`.
   Jamais `route:cache`, `migrate:fresh` ni `db:seed`.
5. Vérifier sur le sandbox : migration `form_drafts` créée, endpoints (auth/CSRF,
   401/403/404/422), reprise sur les 9 formulaires, logs `storage/logs/laravel.log`.
6. Vérifier/mettre en place le cron `schedule:run` si absent (la purge
   opportuniste couvre le cas contraire ; la commande `form-drafts:purge` reste
   disponible manuellement).
7. **Production uniquement après validation explicite** de l’utilisateur.

Rollback : désactiver l’appel frontend (ou retirer `autoDraft` des vues) sans
perte de données métier ; la table `form_drafts` est isolée et peut être laissée
en place ou supprimée par migration dédiée après décision.

---

## 13. Risques et limites connus

| Risque / limite | Traitement |
|---|---|
| Perte de `APP_KEY` → brouillons illisibles | Brouillons éphémères (7 jours) supprimés à expiration ; aucune donnée métier affectée. |
| `keepalive` limité (~64 Ko) pour l’envoi à la fermeture | Debounce 3 s + copie locale + resynchronisation au prochain chargement ; flush immédiat pour les payloads courants. |
| Deux onglets/postes modifient le même brouillon | Dernière écriture gagnante, pas de fusion ; bannière unique par formulaire. |
| Groupe de visite très volumineux | Limite 512 Kio documentée ; au-delà, l’autosave serveur répond `422` et la copie locale reste disponible ; message indicateur `error`. |
| Brouillon d’un modèle en édition devenu invalide | Statut/droits revérifiés au `GET` → `409` et suppression du brouillon obsolète. |
| Données personnelles dans les brouillons | Chiffrement au repos, accès strictement propriétaire, pas de journalisation du contenu, rétention 7 jours. |
| Cron serveur absent | Purge opportuniste à chaque écriture + commande manuelle ; documenter le cron dans le guide de déploiement. |

---

## 14. Plan d’implémentation (après validation de ce document)

1. Migration `form_drafts`, modèle `FormDraft`, `config/form-drafts.php`.
2. `FormDraftRegistry`, `FormDraftService`, `FormDraftController`, routes + throttle.
3. Commande `form-drafts:purge` + planification `routes/console.php`.
4. Mixin JS `autoDraft` (`resources/js/form-drafts.js`), bandeau Blade, script de
   nettoyage layout, import dans `app.js`.
5. Intégration des 9 adaptateurs de formulaire + métadonnées contrôleurs +
   suppression après `store`/`update` réussi.
6. Tests feature (`FormDraftTest`, rendu des formulaires, non-régression),
   `php artisan test`, Pint, `php -l`, `npm run build`.
7. Fusion `develop`, déploiement sandbox, vérifications manuelles et logs.
8. Rapport de recette sandbox ; production sur validation explicite.
