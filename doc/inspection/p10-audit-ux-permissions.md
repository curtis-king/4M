# P10 — Audit UX, permissions et intégrité des suppressions

> Statut : **implémenté et vérifié**
> Branche : `feature/mise-a-jour-1`
> Périmètre : audit lecture seule de l'interface, puis corrections UX/permissions.
> Le flux P9 (facturation directe + file d'attente) n'est pas remis en cause.

## 1. Constat

L'application fonctionne, mais l'interface suppose implicitement le profil
`administrateur` :

- des actions sont affichées à des rôles qui n'ont pas la permission
  correspondante → clic = 403 ;
- certains formulaires n'affichent ni erreurs de validation ni valeurs
  saisies → échec silencieux et perte de saisie ;
- deux suppressions en cascade peuvent détruire des données comptables ;
- la barre supérieure et la recherche globale exposent des données ou des
  liens hors permission ;
- la localisation des messages de validation est incohérente (anglais).

## 2. Risques de perte de données (P0)

### 2.1 Suppression d'un utilisateur

`created_by` est en `cascadeOnDelete` sur `invoices` et `devis` :

- `database/migrations/2026_08_19_000008_create_invoices_table.php:36`
- `database/migrations/2026_09_17_000010_create_devis_table.php:29`

Supprimer un utilisateur efface donc toutes les factures et tous les devis
qu'il a créés. `UserController@destroy` ne protège que contre l'auto-suppression.

**Correction** : `created_by` devient nullable + `nullOnDelete`. L'historique
comptable est conservé même si le compte est supprimé.

### 2.2 Suppression d'un client

`client_id` est en `cascadeOnDelete` sur `invoices` et `visites` :

- `database/migrations/2026_08_19_000008_create_invoices_table.php:13`
- `database/migrations/2026_08_19_000011_create_visites_table.php:13`

Le dialogue `confirm('Supprimer ?')` (`clients/index.blade.php:110`) ne
prévient pas. Supprimer un client efface ses factures et ses prestations.

**Correction** :
- `ClientController@destroy` refuse la suppression si le client possède des
  factures ou des prestations, avec un message explicite ;
- les clés étrangères passent en `restrictOnDelete` (filet de sécurité) ;
- la confirmation nomme le client.

## 3. Boutons visibles sans permission (P1)

Avec les rôles livrés :

| Profil | Page | Action affichée | Permission manquante |
|---|---|---|---|
| comptable | `clients/index` | Nouveau / Modifier / Supprimer | `create/edit/delete client` |
| comptable | `clients/show` | Modifier | `edit client` |
| secrétaire | `clients/show` | + Créer une facture | `create invoice` |
| comptable | `devis/index` | Nouveau / Modifier / Convertir | `create/edit/convert devis` |
| comptable | `devis/show` | Imprimer / Modifier / statut / convertir / supprimer | `print/edit/convert/delete devis` |
| comptable | `visits/index` | Nouvelle / Modifier / Supprimer | `create/edit/delete visit` |
| comptable | `visits/show` | Modifier | `edit visit` |
| comptable | `visits/calendar` | + Nouvelle | `create visit` |
| secrétaire | `invoices/index` | Facture mensuelle / Nouvelle facture | `create invoice` |
| secrétaire | `invoices/show` | Modifier / statuts / supprimer | `edit/delete invoice` |
| profils sans `manage payments` | `invoices/show` | Enregistrer / supprimer un paiement | `manage payments` |

Cas particulier : le wizard « Facture mensuelle » s'ouvre en `view invoices`,
mais son POST exige `create invoice` → échec en fin de parcours.

**Correction** : chaque action est encadrée par `@can(...)` / `@canany(...)`,
alignée sur la permission de la route correspondante.

## 4. Formulaires sans retour d'erreur (P1)

- `resources/views/settings/edit.blade.php` : aucune `$errors`, alors que
  19 champs sont validés → enregistrement échoue sans aucun message.
- `resources/views/invoices/edit.blade.php` : aucun bloc d'erreurs et
  plusieurs champs n'utilisent pas `old()` (dates, client, lignes, notes) →
  après une erreur, la page revient à l'état base sans explication.
- `resources/views/clients/show.blade.php` : l'ajout d'agent validé n'affiche
  aucune erreur.

**Correction** : composant partagé `x-flash` (succès + erreur session +
erreurs de validation) et généralisation de `old()` sur les formulaires
concernés.

## 5. Barre supérieure et recherche (P2)

- `layouts/topbar.blade.php:2` : la requête « stock bas » tourne pour tous les
  utilisateurs et le badge pointe vers `reagents.index` sans
  `manage reagents` → 403. La requête et l'affichage sont conditionnés.
- `SearchController` : les factures sont renvoyées à tout utilisateur
  authentifié (seuls les montants sont masqués). Les résultats clients et
  factures sont désormais filtrés par `view clients` / `view invoices`.

## 6. Cohérence et finitions (P2/P3)

- **Localisation** : `APP_LOCALE=en` et pas de dossier `lang/fr` → messages de
  validation Laravel en anglais. Passage en `fr` + fichiers de traduction.
- **Calendrier** : `format('F Y')` affiche « December 2026 » et
  `subMonth()`/`addMonth()` mutent `$startOfMonth`. Passage en français et
  utilisation de `copy()`.
- **Flash `error` absent** : `clients/index`, `clients/show`,
  `services/index`, `reagents/index`, `insurers/index`, `visits/index`.
- **En-têtes mobiles** : `flex justify-between` sans `flex-wrap` sur la
  plupart des index → débordement des boutons. Ajout de `flex-wrap gap-3`.
- **Devise** : libellé « XAF (FCFA) » dans les formulaires vs « FCFA »
  ailleurs → harmonisation en « FCFA (XAF) ».
- **Confirmations** : messages génériques « Supprimer ? » remplacés par des
  messages nommant l'élément supprimé.
- **Popover agents** (`clients/show`) : parent `absolute` sans `relative`.

## 7. Implémentation

1. Migrations : `created_by` nullable + `nullOnDelete`, `client_id`
   `restrictOnDelete` (originaux + migration corrective
   `2026_12_11_000001_fix_accounting_foreign_keys` pour les bases existantes).
2. `ClientController@destroy` : garde-fou factures/prestations/devis avec
   message détaillé ; relation `Client::devis()` ajoutée.
3. Composant `resources/views/components/flash.blade.php` (`x-flash`),
   utilisé dans clients, visits, services, réactifs, assureurs, paramètres et
   édition de facture.
4. `old()` + messages d'erreur sur `invoices/edit` et `settings/edit`
   (dates, client, lignes, notes, environnement SFEC).
5. Gating `@can` des actions sur clients, devis, prestations, factures,
   calendrier, paiements et actions rapides du tableau de bord.
6. Topbar (stock bas conditionné à `manage reagents`) + `SearchController`
   filtré par `view clients` / `view invoices`.
7. Locale `fr` (`.env`, `.env.example`, `lang/fr`), calendrier en français,
   flash, responsive des en-têtes, libellés devise, confirmations nommées,
   popover agents corrigé.
8. Retours d'erreur complétés sur les formulaires restants : paiement
   (`invoices/show`, panneau réouvert et valeurs conservées), édition des
   services et réactifs, création de réactif, imports Excel, wizard mensuel,
   devis et prestations.
9. Routes durcies : wizard mensuel (`create`/`options`) réservé à
   `create invoice`, API client factures/devis filtrées par permission
   d'écriture, options de services accessibles aux profils de facturation.
10. Middleware `permission` : support de `a|b` (au moins une permission),
    sans changer le comportement « toutes les permissions » des paramètres
    séparés par des virgules.
11. En-têtes responsives complétés (devis, facture mensuelle, assureurs).

## 8. Vérification

- `php artisan test` : **98 tests / 462 assertions** (dont 5 tests
  `PermissionRouteTest` sur les routes durcies et l'affichage des erreurs de
  paiement, 4 tests `DeletionSafetyTest` et 2 tests `PermissionUiTest`).
- `php artisan migrate --force` : migration corrective appliquée sur MySQL ;
  contraintes vérifiées en base (`RESTRICT` sur `client_id`, `SET NULL` sur
  `created_by`).
- `php artisan view:cache` : compilation Blade OK.
- `php -l lang/fr/validation.php` : OK, locale chargée en `fr`.
- `vendor/bin/pint --dirty` : OK.
