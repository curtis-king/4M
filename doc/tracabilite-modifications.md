# Plan — Traçabilité des connexions et des modifications

> Statut : plan validé pour exécution — 28/12/2026
> Branche de travail : `feature/tracabilite-connexion` (à partir de `develop` `4ad58ae`)
> Objectif : pouvoir voir, depuis l'interface, **qui a fait quoi, quand et sur quoi** —
> connexions, créations, modifications et suppressions — pour un maximum d'entités
> métier (factures, devis, visites, clients, catalogues, stock, paramètres, comptes).

---

## 1. Constat de départ (VÉRIFIÉ)

Audit du schéma de production (33 tables) :

- **22 tables métier** ont `created_at` et `updated_at` : `agents`, `client_sites`,
  `clients`, `company_settings`, `devis`, `devis_items`, `form_drafts`,
  `insurance_contracts`, `invoice_items`, `invoice_period_items`,
  `invoice_sequences`, `invoices`, `payments`, `permissions`, `reagents`, `roles`,
  `service_categories`, `services`, `users`, `visit_agents`, `visit_exams`, `visites`.
- **11 tables techniques / pivots** sans le duo de timestamps : `cache`,
  `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`,
  `model_has_permissions`, `model_has_roles`, `password_reset_tokens`,
  `role_has_permissions`, `sessions`.
- **Auteur** : `created_by` n'existe que sur `devis` et `invoices`. Aucune table
  n'a de `updated_by`, aucune n'a de `deleted_at`.
- **Connexions** : `users.last_login_at` est ajouté localement (commit `2a5c12f`,
  migration `2026_12_28_000001_add_last_login_at_to_users_table.php`) avec
  affichage dans `/settings/users`, mais rien n'historise les connexions/déconnexions.
- **Historique facture** : `resources/views/invoices/_history.blade.php` reconstruit
  un historique à partir des données existantes ; le commentaire indique
  explicitement « aucune table d'audit ». Il ne voit ni les modifications de
  montants/lignes, ni les auteurs des changements.
- **Point de vigilance** : `form_drafts` est enregistré fréquemment en arrière-plan ;
  il ne doit pas polluer le journal.

Conclusion : ajouter `updated_by` sur chaque table ne suffirait pas (pas
d'historique, pas de détail avant/après, pas de suppression, pas de connexions).
Il faut un **journal d'audit centralisé et immuable**, complété par
`users.last_login_at` pour l'affichage rapide.

---

## 2. Architecture retenue

### 2.1 Table `audit_logs` (migration additive)

Une seule nouvelle table, sans modifier les migrations versionnées existantes.

| Colonne | Type | Rôle |
|---|---|---|
| `id` | bigint PK | |
| `event` | string | `created`, `updated`, `deleted`, `login`, `logout`, `login_failed`, `action` (action métier explicite : certification SFEC, conversion devis, import, etc.) |
| `auditable_type` | string nullable | Classe du modèle concerné (ex. `App\Models\Invoice`) |
| `auditable_id` | unsignedBigInteger nullable | Identifiant de l'entité |
| `auditable_label` | string nullable | Libellé figé au moment de l'événement (ex. `Facture F-4M-2026-000037`, `Client MBEMBA Pierre`) pour rester lisible après suppression/renommage |
| `causer_id` | FK `users.id` nullable, `nullOnDelete` | Utilisateur auteur de l'action ; `null` pour système / console / import |
| `causer_name` | string nullable | Nom figé de l'auteur (ou `Système`) pour survivre à la suppression du compte |
| `changes` | json nullable | Différentiel lisible : `{"champ": {"old": ..., "new": ...}}` ; pour `created`/`deleted`, instantané des champs significatifs ; pour une action, métadonnées utiles |
| `ip_address` | string nullable | Adresse IP de la requête (connexions, actions web) |
| `created_at` | timestamp | Horodatage de l'événement (pas de `updated_at` : journal immuable) |

Index : `(auditable_type, auditable_id)`, `created_at`, `causer_id`, `event`.

Règles :

- **Journal append-only** : aucune modification ni suppression depuis l'interface.
- **Aucun secret stocké** : liste d'exclusion/masquage avant écriture (`password`,
  `remember_token`, `sfec_api_key`, `sfec_api_key_sandbox`, clés/tokens, secrets
  de `company_settings`, grosses colonnes binaires `sfec_qr_code`/`sfec_signature`).
  Les champs sensibles sont remplacés par `••••` ou omis, jamais en clair.
- **Transaction** : l'écriture du journal partage la transaction de l'action
  métier ; un rollback annule aussi l'entrée d'audit.
- **Performance** : insertion synchrone et indexée ; prévoir un mode
  `Audit::withoutAuditing()` pour les seeds, migrations et imports massifs
  (avec une entrée de synthèse explicite pour l'import).

### 2.2 Capture des événements

- **Trait `Auditable`** sur les modèles Eloquent métier :
  - écoute `created`, `updated`, `deleted` ;
  - ignore les sauvegardes sans changement réel (ex. `updated_at` seul) ;
  - calcule le diff des champs modifiés, hors champs exclus/masqués ;
  - fournit `auditLabel()` par modèle (n° facture, nom client, libellé examen…),
    avec repli `Classe #id`.
- **Service `AuditLogger` / façade `Audit`** :
  - `Audit::log($event, $subject, $changes, $label)` pour les actions non
    capturées par les événements Eloquent (permissions Spatie, imports,
    certification SFEC, génération de relevé, etc.) ;
  - détermination de l'auteur (`auth()->id()`), du nom figé, de l'IP.
- **Authentification** (listeners sur `Login`, `Logout`, `FailedLogin`) :
  - succès : mise à jour `last_login_at` (déjà en place) + entrée `login` ;
  - déconnexion : entrée `logout` ;
  - échec : entrée `login_failed` avec e-mail tenté (jamais le mot de passe)
    et IP ;
  - pas de journalisation des réinitialisations de mot de passe au-delà de
    l'événement générique.
- **Événements métier explicites** là où les événements Eloquent ne suffisent pas :
  - rôles/permissions (`syncPermissions`, `detach` ne déclenchent pas de
    `updated` sur `Role`) ;
  - certification SFEC et changement de statut facture ;
  - conversion devis → facture ;
  - génération de facture périodique / relevé ;
  - imports Excel (fichier, type, nombre d'éléments, résultat) ;
  - apparence/menu et champs clients (stockés dans `company_settings`).
- **Événements exclus du journal** :
  - `FormDraft` (saisie automatique trop bruyante) ;
  - tables techniques `cache`, `cache_locks`, `jobs`, `failed_jobs`,
    `job_batches`, `sessions`, `migrations`, `password_reset_tokens` ;
  - pivots Spatie directs (couverts par les actions explicites sur les rôles) ;
  - `AuditLog` lui-même (pas de récursion).

### 2.3 Périmètre des entités

| Domaine | Entités auditées | Événements |
|---|---|---|
| Facturation | `Invoice`, `InvoiceItem`, `InvoicePeriodItem`, `Payment`, `Devis`, `DevisItem` | création, modification, suppression, actions métier |
| Visites & clients | `Visit`, `VisitExam`, `visit_agents` (via action explicite), `Client`, `Insurer`, `ClientSite`, `Agent`, `InsuranceContract` | création, modification, suppression |
| Catalogues & stock | `Service`, `ServiceCategory`, `Reagent` | création, modification, suppression |
| Administration | `User` (profil, rôles), `Role`, permissions, `CompanySetting` (coordonnées, SFEC, apparence, menu, champs clients) | création, modification, suppression, attribution de rôle |
| Authentification | `User` | connexion, déconnexion, échec de connexion |
| Hors journal | `FormDraft`, tables techniques | — |

---

## 3. Consultation depuis le frontend

### 3.1 Page « Journal d'activité »

- Route protégée (ex. `GET /settings/activity`, nom `activity.index`) ;
  nouvelle permission `view audit log` ajoutée au catalogue
  `config/permissions.php` et à `PermissionSyncService` (accordée par défaut
  à l'administrateur, attribuable aux autres rôles depuis Rôles & permissions).
- Entrée dans `PageCatalog` / `Navigation` (groupe Administration), donc
  personnalisable comme les autres pages du menu.
- Liste antéchronologique paginée (25–30 lignes) :
  - date et heure (`18/12/2026 à 13:40`), auteur, action (badge Créé / Modifié /
    Supprimé / Connexion…), entité (type + libellé cliquable si l'utilisateur a
    le droit de voir la fiche), résumé du ou des champs modifiés.
- Filtres **GET** (cohérents avec `/invoices/releve`) : période du/au, auteur,
  type d'entité, type d'événement, recherche sur le libellé. Pagination avec
  conservation des filtres.
- Vue détaillée (ligne dépliable ou page dédiée) : tableau avant → après champ
  par champ, valeurs formatées (montants FCFA, dates, pourcentages, libellés
  métier), jamais de JSON brut illisible.
- Aucun bouton de suppression/modification du journal.

### 3.2 Historique par fiche

- Composant Blade réutilisable (timeline alignée sur `Design.md` § 5.8) affichant
  les N dernières entrées d'une entité : date, auteur, action, résumé du diff.
- Intégré sur les fiches principales : **facture, devis, visite, client,
  examen (catalogue), réactif, utilisateur** ; lien « Tout l'historique » vers
  le journal filtré sur l'entité.
- Facture : conserver l'historique fonctionnel existant (`_history.blade.php`)
  et y ajouter les modifications d'audit sans doublon (ou fusionner les deux
  présentations si le rendu reste clair).
- Listes catalogues (`/services`, `/reagents`) : colonne ou mention
  « Modifié le … par … » en complément de l'historique de fiche.
- Utilisateurs : colonne « Dernière connexion » (déjà faite) + historique
  connexions/déconnexions sur la fiche.

### 3.3 Tableau de bord

- Pour les utilisateurs ayant `view audit log` : encart « Dernières
  modifications » (5 à 10 événements récents) avec lien vers le journal.
- Aucune donnée d'audit affichée aux rôles sans permission ; les liens vers
  une fiche sont masqués si l'utilisateur n'a pas la permission de la consulter.

---

## 4. Phases d'exécution

### Phase 0 — Dernière connexion (FAIT localement, commit `2a5c12f`)

- [x] Migration `users.last_login_at`, cast, listener `Login`, colonne
  « Dernière connexion » dans `/settings/users`.
- [x] Tests `AuthenticationTest` (4/4, 10 assertions), suite complète
  334/334 (2 636 assertions).
- [ ] Fusion dans `develop` et déploiement (à grouper avec la Phase 1 ou
  déployer séparément sur le sandbox).

### Phase 1 — Socle du journal d'audit

- [ ] Migration additive `audit_logs` + modèle `AuditLog` immuable.
- [ ] Service `AuditLogger` + façade/helper `Audit`, trait `Auditable`,
  liste d'exclusion et masquage des champs sensibles.
- [ ] Listeners `Login`, `Logout`, `FailedLogin` (en complément de
  `last_login_at`).
- [ ] Tests : création/modification/suppression, auteur et libellé figé,
  diff avant/après, rollback transactionnel, absence de secrets en base,
  aucun audit sur `FormDraft`/tables techniques, `withoutAuditing`.

### Phase 2 — Couverture des entités et actions métier

- [ ] Appliquer `Auditable` aux modèles du § 2.3 et définir `auditLabel()`
  pour chacun.
- [ ] Journaliser explicitement : rôles/permissions, certification SFEC,
  statuts facture, conversion devis, génération de facture périodique/relevé,
  imports Excel, apparence/menu, champs clients.
- [ ] Tests de couverture par domaine (facturation, visites, catalogues,
  administration, auth) + test de non-régression des événements Eloquent.
- [ ] Vérifier qu'aucune donnée sensible (clé SFEC, mot de passe, token) ne
  peut entrer dans `changes`.

### Phase 3 — Page « Journal d'activité »

- [ ] Permission `view audit log` (config, service de permissions, migration
  d'attribution au rôle administrateur) + route + contrôleur + filtres GET.
- [ ] Vues index + détail du diff, composant de formatage des valeurs,
  pagination, états vides et accès refusé (403).
- [ ] Entrée `PageCatalog` / navigation et tests de permissions/catalogue.

### Phase 4 — Historiques par fiche et tableau de bord

- [ ] Composant timeline d'entité et intégration sur facture, devis, visite,
  client, service, réactif, utilisateur.
- [ ] Encart « Dernières modifications » sur le tableau de bord.
- [ ] Alignement de `_history.blade.php` (sans doublon) et de la colonne
  « Dernière connexion ».
- [ ] Tests HTTP/rendu et vérification visuelle sur le sandbox (Chromium),
  y compris à 1366 px.

### Phase 5 — Vérifications et déploiement

- [ ] `php artisan test` complet + Pint sur les fichiers touchés uniquement.
- [ ] Documentation : mettre à jour ce document (état réel) et les tests de
  régression.
- [ ] Déployer d'abord sur le **sandbox** : migration `last_login_at` +
  `audit_logs`, permission, vérification des pages et de `laravel.log`.
- [ ] **Production après validation explicite seulement**, avec sauvegarde
  préalable de la base et procédure habituelle (`migrate --force`, caches,
  jamais `db:seed` ni `migrate:fresh`).

---

## 5. Critères d'acceptation

1. Une connexion réussie alimente `users.last_login_at` et crée une entrée
   `login` ; une déconnexion crée `logout` ; un échec crée `login_failed`
   sans mot de passe.
2. Toute création, modification significative ou suppression sur les entités
   du § 2.3 crée une entrée avec auteur, date, libellé et diff des champs.
3. Les champs sensibles n'apparaissent jamais dans `audit_logs` (test dédié).
4. La page « Journal d'activité » est inaccessible sans la permission dédiée,
   filtrable par période/auteur/type d'entité/action et affiche les diffs
   lisibles.
5. Chaque fiche principale montre ses dernières modifications et un lien vers
   le journal filtré.
6. Les 334 tests existants restent au vert ; les nouveaux tests couvrent
   journal, permissions, masquage et rendu.
7. Aucune migration versionnée n'est modifiée ; les nouvelles migrations sont
   additives et réversibles.

---

## 6. Choix par défaut (à ajuster si besoin)

- **Accès** : administrateur par défaut ; permission `view audit log`
  attribuable aux autres rôles depuis l'écran Rôles & permissions.
- **Rétention** : pas de purge automatique en v1 ; le journal est conservé
  (option ultérieure : commande `audit:purge --days=...`, sans suppression
  manuelle depuis l'interface).
- **Imports Excel** : une entrée de synthèse explicite (fichier, type, volumes)
  et journalisation des entités créées/modifiées ; possibilité de désactiver le
  détail par entité pour les imports très volumineux.
- **Historique antérieur** : aucune reconstitution inventée ; le journal
  commence au déploiement. Les données existantes (`created_at`, `created_by`,
  `last_login_at` null) restent affichées comme aujourd'hui.
- **Dépendances** : aucune nouvelle dépendance (pas de package d'audit externe) ;
  implémentation Laravel native.

---

## 7. Avancement

### Lot 1 — Socle du journal d'audit (28/12/2026) — FAIT

- Migration `2026_12_28_000002_create_audit_logs_table.php`, modèle `AuditLog`
  immuable, service `AuditLogger`, helper `Audit`, trait `Auditable`,
  catalogue `AuditCatalog` et formateur `AuditFormatter`.
- Écouteurs `Login`, `Logout`, `Failed` dans `AppServiceProvider` : la
  connexion met à jour `last_login_at` et journalise `login`, la déconnexion
  `logout`, un échec `login_failed` (e-mail tenté uniquement, jamais le mot de
  passe).
- Masquage des champs sensibles (`password`, tokens, clés API SFEC, signatures
  et QR SFEC) vérifié par test.
- Tests : `AuditLogTest` 8/8 (39 assertions) : création, modification,
  suppression, champs sensibles, `withoutAuditing`, action explicite,
  connexion/déconnexion/échec, rollback transactionnel.
- Reste : généraliser le trait aux autres modèles (lot 2), page et historiques
  (lots 3 et 4), vérifications et déploiement (lot 5).

### Lot 2 — Couverture des entités et actions métier (28/12/2026) — FAIT

- Trait `Auditable` généralisé à tous les modèles métier : clients, agents,
  sites, prises en charge, factures et lignes, factures assureur, encaissements,
  devis et lignes, visites et examens, catalogue, catégories, réactifs,
  utilisateurs et paramètres du centre. `FormDraft` reste exclu.
- Actions explicites ajoutées : création/modification/suppression de rôle et de
  permissions (`RoleController`), attribution de rôle utilisateur
  (`UserController`), agents d'une visite (`visit_agents`), certification SFEC
  (`InvoiceController`), conversion devis → facture (`DevisController`),
  génération depuis le relevé (`VisitReportController`), imports Excel
  (`FinanceController`).
- Masquage vérifié sur `company_settings` (clés SFEC) en plus des mots de passe.
- Tests : `AuditCoverageTest` 4/4 ; suite complète **371/371** (3 115 assertions).

### Lot 3 — Page « Journal d'activité » (28/12/2026) — FAIT

- Permission `view audit log` ajoutée à `config/permissions.php` et accordée
  au rôle `administrateur` par la migration additive
  `2026_12_28_000003_add_view_audit_log_permission.php` (réversible).
- Route `GET /settings/activity` (`activity.index`) protégée par
  `permission:view audit log`, `ActivityController`, vue
  `resources/views/activity/index.blade.php` en lecture seule.
- Filtres GET : période (`from`/`to`), auteur (`causer_id`), entité (`type`),
  action (`event`), recherche (`search`) et fiche (`entity_id`) ; pagination
  25 lignes avec conservation des filtres ; tableau avant/après formaté via
  `AuditFormatter` ; états vides ; aucun bouton de modification/suppression.
- Entrée `activity.index` dans `PageCatalog` et icône `activity` dans
  `Navigation` (groupe Administration, menu personnalisable).
- Tests : `ActivityPageTest` 4/4 (permission 403/200, filtres, diffs formatés,
  lecture seule, catalogue et attribution admin).

### Lot 4 — Historiques par fiche, tableau de bord et catalogues (28/12/2026) — FAIT

- Composant `resources/views/components/audit-timeline.blade.php` : N derniers
  événements d'une entité avec auteur, date, résumé du diff et lien
  « Tout l'historique » filtré sur la fiche, affiché uniquement avec
  `view audit log`.
- Intégré sur les fiches facture (fusionné dans `invoices/_history.blade.php`
  sans doublon et avec lien vers le journal), devis, visite, client, examen
  (`services/edit`), réactif (`reagents/edit`) et utilisateur
  (« Connexions et modifications »).
- Encart « Dernières modifications » ajouté aux tableaux de bord
  administrateur, comptabilité et accueil, conditionné par `view audit log`.
- Colonne « Dernière modification » ajoutée aux listes `/services` et
  `/reagents` (création/modification, date et auteur).
- Tests : `AuditHistoryTest` 5/5 ; suite complète **380/380**
  (3 200 assertions).
- Fichiers PHP touchés vérifiés par Pint ; aucune migration versionnée
  modifiée ; `resources/css/app.css` et `resources/js/app.js` inchangés,
  `public/build` non reconstruit.

