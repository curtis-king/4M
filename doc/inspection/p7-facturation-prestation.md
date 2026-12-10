# P7 — Bouton « Facturer dans une facture mensuelle » inopérant depuis une prestation

> **Statut : CORRIGÉ (2026-12-10).**
>
> Corrections appliquées :
> - `visits/show.blade.php` : bouton contextuel (mensuel si contrat, sinon facture directe) + bandeau « Déjà facturée » compatible avec les deux types de facture ;
> - `VisitController@show` : chargement de `statementItems.invoice` sans filtre `is_statement` ;
> - `StatementController@create` : accepte `company_id`, `month`, `visit_id` et précharge l'assistant ;
> - `statement-create.blade.php` : assureur, société, mois et prestation précochée ;
> - `InvoiceController@create/store/update` : préremplissage depuis une visite, validation serveur des liens `source_visit_id` (client, statut, non-facturation) ;
> - `invoices/create.blade.php` : présélection du client et des lignes de la visite.
>
> Vérifications : visite 28 (sans contrat) → « Créer une facture » préchargée (3 lignes, 106 500 XAF) ; visite 15 (contrat 5) → assistant NASSIMA / M. MBEMBA / 2026-11 avec la seule visite 15 cochée ; tentative de lier une visite d'un autre client → rejet `ValidationException`. `php artisan test` : 80 tests OK.
>
> Un blocage annexe de numérotation a été découvert et corrigé pendant la vérification : voir **P8**.

## Résumé

Sur la fiche d'une prestation (`/visits/{id}`), le bouton **« Facturer dans une facture mensuelle »** ne fonctionne pas correctement pour les prestations sans contrat d'assurance (ex. visite 28 / AIRTEL CONGO). Il s'affiche alors qu'il ne devrait pas, et pointe vers un assistant vide dans lequel la prestation ne pourra jamais apparaître.

## Ce que la fonctionnalité est censée faire

Le bouton est un raccourci vers la **facturation mensuelle d'assurance** (`/invoices/statement/create`) :

1. prendre une prestation réalisée et non encore facturée ;
2. ouvrir l'assistant sur le **bon assureur** (celui du contrat lié à la prestation) ;
3. retrouver la **société assurée** et le **mois** de la prestation ;
4. générer une facture groupée (`invoices.is_statement = true`) qui marque la prestation comme facturée via `invoice_items.source_visit_id`.

## Diagnostic

### Preuve en base — visite 28

| Champ | Valeur |
|-------|--------|
| Client | **AIRTEL CONGO** (`type = entreprise`) |
| `insurance_contract_id` | **NULL** |
| Statut | `realisee` |
| Date | `2026-12-24` |
| Déjà facturée | non (`0` ligne `invoice_items` avec `source_visit_id = 28`) |

### Causes

1. **Condition d'affichage trop large** — `resources/views/visits/show.blade.php:263` :
   ```blade
   @if ($visit->status === 'realisee' && !$visit->isBilled())
   ```
   La condition ignore l'absence de contrat d'assurance.

2. **Lien incomplet** — `resources/views/visits/show.blade.php:265` :
   ```blade
   route('invoices.statement.create', ['insurer_id' => $visit->insuranceContract?->insurer_id])
   ```
   - `insurer_id` vaut `NULL` pour la visite 28 → l'assistant s'ouvre sans assureur ;
   - même avec un contrat, ni la société, ni le mois, ni la prestation ne sont transmis.

3. **La facture mensuelle exige un contrat d'assurance** — `app/Services/StatementService.php` :
   - `options()` filtre les visites sur `insurance_contract_id` du contrat de l'assureur ;
   - `create()` applique `whereHas('insuranceContract', fn ($q) => $q->where('insurer_id', ...))`.
   Une prestation sans contrat (AIRTEL) ne peut donc **jamais** être incluse, quel que soit l'assureur sélectionné.

4. **Aucun parcours de facturation directe depuis la prestation** — le formulaire standard `invoices.create` n'accepte pas de `visit_id` et ne précharge ni le client ni les lignes. Une prestation d'entreprise sans contrat reste donc définitivement « non facturée ».

### Comportement observé

1. Ouvrir `/visits/28`.
2. Cliquer sur « Facturer dans une facture mensuelle ».
3. L'assistant s'ouvre sur `/invoices/statement/create` sans assureur.
4. Sélectionner n'importe quel assureur : AIRTEL n'apparaît pas dans « Société assurée » (aucun contrat) → impasse.

## Correctif proposé

### Comportement cible

| Cas | Action affichée | Destination |
|-----|-----------------|-------------|
| Réalisée, non facturée, **avec contrat** | « Facturer dans une facture mensuelle » | Assistant préchargé : assureur + société + mois + prestation cochée |
| Réalisée, non facturée, **sans contrat** | « Créer une facture » | Facture directe préchargée : client + lignes d'examen |
| Déjà facturée (mensuelle ou directe) | Aucun bouton | Bandeau « Déjà facturée dans la facture N°… » |

Décisions validées avec l'utilisateur :
- prestation sans contrat → **facture directe à l'entreprise** ;
- prestation avec contrat → **seule la prestation d'origine est cochée** dans l'assistant (l'utilisateur peut en ajouter d'autres).

### 1. `resources/views/visits/show.blade.php`

- Conditionner le bouton sur la présence d'un contrat :
  ```blade
  @if ($visit->status === 'realisee' && !$visit->isBilled())
      @if ($visit->insuranceContract)
          {{-- lien facture mensuelle avec insurer_id, company_id, month, visit_id --}}
      @else
          {{-- lien facture directe avec client_id, visit_id --}}
      @endif
  @endif
  ```
- Lien mensuel : `invoices.statement.create` avec
  - `insurer_id` = `$visit->insuranceContract->insurer_id`
  - `company_id` = `$visit->client_id`
  - `month` = `$visit->visit_date->format('Y-m')`
  - `visit_id` = `$visit->id`
- Lien direct : `invoices.create` avec `client_id` + `visit_id`.
- Adapter le bandeau « Déjà facturée » pour afficher aussi une facture directe (et préciser « mensuelle » uniquement si `is_statement`).

### 2. `app/Http/Controllers/StatementController.php`

- `create()` accepte `company_id`, `month`, `visit_id`.
- Si `visit_id` est fourni :
  - charger la visite avec son contrat ;
  - si contrat absent, statut ≠ `realisee` ou déjà facturée → retour avec message d'erreur explicite ;
  - sinon dériver l'assureur, la société et le mois depuis la visite.
- Passer `selectedCompanyId`, `selectedMonth`, `selectedVisitId` à la vue.

### 3. `resources/views/invoices/statement-create.blade.php`

- Initialiser `month`, `companyId` et `selectedIds` depuis les valeurs serveur.
- Dans `loadCompanies()`, après chargement, déclencher `loadTree()` si une société est préchargée.
- Dans `loadTree()`, si `selectedVisitId` figure dans les visites, faire `selectedIds = [selectedVisitId]`.
- Éviter le double chargement au démarrage (`init()`).

### 4. `app/Http/Controllers/InvoiceController.php`

- `create()` accepte `visit_id` :
  - vérifier que la visite appartient au client, est `realisee` et non facturée ;
  - construire les lignes préremplies depuis `examLines` : `service_id`, `description`, `quantity`, `unit_price`, `discount_*`, `type = analyse`, `item_type = service`, `source_visit_id`.
- Corriger la présélection du client : `$selectedClient` est chargé mais **jamais utilisé par la vue** ; `invoices.create?client_id=28` n'affiche donc pas le client aujourd'hui.
- `store()` : accepter `items.*.source_visit_id` et vérifier côté serveur que la visite appartient au client de la facture et n'est pas déjà facturée (anti-double facturation).

### 5. `resources/views/invoices/create.blade.php`

- Initialiser `selectedClientId` depuis `old('client_id', $selectedClient?->id)` et `clientSearch` avec le nom du client.
- Utiliser `$prefillItems` comme lignes par défaut si `visit_id` est fourni.
- Conserver `source_visit_id` dans le JSON des lignes (`items`).
- Les lignes ajoutées manuellement n'ont pas de `source_visit_id`.

### 6. `app/Http/Controllers/VisitController.php`

- Charger `statementItems.invoice` **sans** le filtre `is_statement = true` pour reconnaître aussi les factures directes.
- `isBilled()`, `update()` et `destroy()` fonctionnent déjà via `source_visit_id` : aucun changement de logique nécessaire.

## Vérifications prévues

1. `/visits/28` → « Créer une facture » → formulaire prérempli AIRTEL + lignes → enregistrement → bandeau « Déjà facturée », bouton disparaît, modification/suppression bloquées.
2. Visite assurée (client 30, contrat 5) → assistant sur NASSIMA / M. MBEMBA / `2026-12`, seule la visite concernée cochée → génération OK.
3. Une visite facturée en direct n'apparaît plus dans les options de facture mensuelle (`whereDoesntHave('statementItems')`).
4. Visite déjà facturée → aucun bouton.
5. `php artisan test` (notamment `StatementWithoutAdvanceTest`, `VisitDesignationTest`, `CollectiveVisitSmokeTest`).

## Risques et points d'attention

- **Sécurité** : `source_visit_id` doit être validé côté serveur (appartenance au client, statut, non-facturation), sinon une visite d'un autre client pourrait être marquée facturée.
- **Rétroactivité** : les factures directes déjà existantes ne marquent pas leurs visites ; le correctif ne s'applique qu'aux nouvelles factures.
- **Mois** : le mois préchargé est celui de la visite, pas le mois courant.
- **Facture directe** : si l'utilisateur retire les lignes préremplies, la visite reste non facturée (comportement attendu).
