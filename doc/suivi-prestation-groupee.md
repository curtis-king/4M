# Suivi — Prestation groupée par société et visite par assuré

> Branche : `feature/visites-par-assure`
> Dernière mise à jour : 17 décembre 2026
> Spécification technique : `doc/prestation-groupee-technique.md`
> Plan fonctionnel : `doc/prestations-par-assure.md`

---

## 1. Décisions actées

- [x] Prestation groupée **réservée aux sociétés** (`clients.type = entreprise`).
- [x] **1 visite = 1 assuré** : une prestation groupée est un **lot de visites**
      reliées par `visites.collective_batch_id`.
- [x] Zone de saisie **séparée par employé** (carte par employé : identité, date,
      statut, examens, contrôle alimentaire, totaux).
- [x] **Date propre à chaque employé** (les consultations peuvent être espacées et
      un lot peut chevaucher deux mois).
- [x] Aucune modification de `visit_exams` ; `visit_agents` conservé avec un seul
      agent par nouvelle visite.
- [x] Facturation : `StatementService` inchangé (un item par visite = un item par
      employé pour les nouveaux lots) ; le fallback multi-agents historique reste
      en place pour les anciennes visites.
- [x] Anciennes visites multi-agents conservées en l’état (pas d’éclatement
      automatique dans cette itération).

### Choix par défaut appliqués en v1 (à confirmer avec le client)

- [x] Heure de consultation : non ajoutée (date seule en v1).
- [x] Statut par défaut d’une carte : `realisee`.
- [x] En-tête commun : société + contrat + date par défaut ; objet, notes, remise,
      contrôle alimentaire sont par employé.
- [x] Aucune analyse partagée entre deux employés.
- [x] Encaissement patient par employé (`patient_paid` par visite, sans plafond
      `max:patient_amount` pour l’instant).
- [x] Affichage : lot signalé sur la fiche visite, index = une ligne par visite.
- [x] Ajout d’un agent de la société directement depuis l’écran groupé, sans
      quitter la saisie (bouton après la dernière carte).

---

## 2. Avancement par phase

| Phase | Contenu | Statut |
|---|---|---|
| 0 | Documentation technique et suivi | ✅ Fait |
| 1 | Migration `collective_batch_id` + modèle `Visit` | ✅ Fait |
| 2 | Contrôleur : routes, validation imbriquée, transaction de création | ✅ Fait |
| 3 | Vue `visits/grouped-create.blade.php` + lien dans l’index | ✅ Fait |
| 4 | Affichage détail (encart lot + autres employés) | ✅ Fait |
| 5 | Création inline d’un agent de la société + bouton d’ajout après la dernière carte | ✅ Fait |
| 6 | Tests `GroupedVisitTest` + non-régression | ✅ Fait |
| 7 | Vérifications finales (`php artisan test`, lint ciblé, `migrate --pretend`) | ✅ Fait |

Légende : ⏳ à faire · 🔄 en cours · ✅ fait · ⚠️ bloqué / à trancher

---

## 3. Journal des modifications

### 16/12/2026 — Cadrage

- Création de la branche `feature/visites-par-assure` depuis `main`.
- Rédaction de `doc/prestations-par-assure.md` (analyse + plan révisé).
- Rédaction de `doc/refonte-creation-prestation.md` (remarque UX).
- Rédaction de `doc/prestation-groupee-technique.md` (spécification technique).
- Création de ce document de suivi.

### 16/12/2026 — Implémentation

- **Base de données**
  - Nouvelle migration `2026_12_16_000001_add_collective_batch_id_to_visites_table`
    ajoutant `visites.collective_batch_id` (`string(36)`, nullable, indexé).
  - `Visit` : `collective_batch_id` dans `$fillable` ; méthode `batchSiblings()`
    (autres visites du même lot, triées par date puis id, avec `agent` et `agents`
    préchargés).
- **Routes**
  - `GET /visits/grouped/create` (`visits.grouped.create`) →
    `VisitController@groupedCreate`.
  - `POST /visits/grouped` (`visits.grouped.store`) →
    `VisitController@groupedStore`.
  - `POST /visits/grouped/agents` (`visits.grouped.agents.store`) →
    `VisitController@groupedStoreAgent` (permission supplémentaire
    `edit client`).
  - Placées avant `GET /visits/{visit}`, sous `permission:view visits` +
    `permission:create visit`.
- **Contrôleur**
  - `groupedCreate()` : ne charge que les clients `entreprise` et les services
    actifs.
  - `groupedStore()` :
    - normalise les lignes d’examens imbriquées (`normalizeGroupedExamItems`) et
      ignore les lignes entièrement vides ;
    - valide le client `entreprise`, le contrat cohérent, chaque carte
      (`visit_date`, `status`, champs alimentaires, remise, `patient_paid`,
      `exam_items`) ;
    - refuse un assuré non identifiable, un agent hors société, un doublon
      d’agent, ou un agent et un nom libre simultanément ;
    - crée toutes les visites dans une `DB::transaction` avec un
      `collective_batch_id = Str::uuid()`, un pivot `visit_agents` à une ligne
      pour les agents référencés, les lignes d’examens propres et
      `recalculate()` par visite ;
    - redirige vers la première visite créée avec un message de confirmation.
  - `groupedStoreAgent()` : crée un agent rattaché à une société `entreprise`
    (validation `client_id`, `name`, `email`, `phone`, `matricule`), renvoie le
    JSON `201 { agent: { id, name, matricule, phone } }` pour l’appel fetch de la
    vue, ou `back()` avec message pour un appel non JSON.
  - Refactorisation interne : `examItemRules($prefix)` et `normalizeExamItem()`
    partagés avec le formulaire simple, sans changer son comportement
    (`validateVisit()` fusionne bien les règles via `array_merge`).
- **Interface**
  - Nouvelle vue `resources/views/visits/grouped-create.blade.php` :
    - en-tête société / contrat / date par défaut avec « Appliquer cette date à
      tous les employés » ;
    - cartes employés séparées (agent de la société ou nom libre), date et
      statut propres, tableau de prestations avec recherche de service et saisie
      libre, contrôle alimentaire par employé, remise/patient_paid/notes par
      employé, totaux et part assurance par carte, total du lot ;
    - réinitialisation des cartes et du contrat au changement de société ;
    - reconstruction des cartes depuis `old('assureds')` après erreur.
  - Libellés : « Agents / employés de la prestation »,
    « + Ajouter un agent/employé », « Retirer cet agent/employé ».
  - Le bouton « + Ajouter un agent/employé » est placé **juste après la dernière
    carte** (et non plus dans l’en-tête), pour éviter de remonter en haut du
    formulaire.
  - Création inline d’un agent de la société depuis une carte (« + Créer un
    agent de la société », visible avec `@can('edit client')`) : mini-formulaire
    nom / matricule / téléphone (pas de `<form>` imbriqué, ajout par fetch JSON
    vers `visits.grouped.agents.store` avec jeton CSRF), ajout à
    `companyAgents`, sélection immédiate sur la carte, gestion des erreurs
    422/réseau, conservation des autres cartes et lignes déjà saisies.
  - `visits/index.blade.php` : bouton « + Prestation groupée » visible avec
    `@can('create visit')`.
  - `visits/show.blade.php` : encart bleu « Prestation groupée » avec liens vers
    les autres visites du lot.
  - Aucun asset compilé ni build Vite lancé sur cette branche ; classes Tailwind
    vérifiées comme déjà présentes dans le CSS compilé existant.
- **Tests**
  - Nouveau fichier `tests/Feature/GroupedVisitTest.php` (20 tests, 108
    assertions) couvrant : rendu et permission de l’écran, affichage conditionné
    du bouton de création inline d’agent, création JSON d’un agent de la société
    et utilisation immédiate dans un lot, refus d’un particulier, validation du
    nom, permissions `create visit` + `edit client`, création de 2 visites en
    lot, dates distinctes et périodes de relevé, refus d’un particulier, agent
    hors société, doublon, contrat incohérent, assuré manquant ou double
    identité, agent + nom libre, contrôle alimentaire par employé, relevé
    mensuel avec un item par employé, facture directe sans assurance, rollback
    sur entrée invalide en 2e position, affichage des sœurs sur la fiche détail.
  - Suite historique conservée (`CollectiveVisitSmokeTest`,
    `StatementAssuredGroupingTest`, etc.) : tous les tests passent.

### 17/12/2026 — Correctif : bouton « Enregistrer la prestation groupée » inactif

- **Symptôme** : formulaire entièrement rempli, clic sur « Enregistrer la
  prestation groupée » sans effet et sans message d’erreur visible. Console
  navigateur : `An invalid form control with name='' is not focusable.`
- **Cause racine** : le champ caché `entry.newAgent.name` du mini-formulaire
  « + Créer un agent de la société » portait un attribut HTML `required` alors
  que son conteneur est masqué par `x-show="clientId && entry.newAgentOpen"`.
  La validation HTML5 bloquait la soumission sur ce champ requis vide et
  invisible ; le serveur n’était donc jamais appelé.
- **Correction** : suppression de l’attribut `required` sur ce seul champ dans
  `resources/views/visits/grouped-create.blade.php`. Le nom reste validé côté
  JS par `createAgent()` (message affiché dans `entry.newAgentError`) et côté
  serveur par `groupedStoreAgent` (`name => required`). Les champs visibles
  obligatoires (date, statut) conservent leur validation HTML5 native et les
  erreurs serveur continuent d’être listées en haut du formulaire.
- **Test de non-régression** : ajout de
  `GroupedVisitTest::test_grouped_create_page_does_not_require_hidden_inline_agent_name`
  vérifiant que le champ `entry.newAgent.name` reste présent sans attribut
  `required` statique.
- **Vérifications** :
  - `php artisan test --filter=GroupedVisitTest` : ✅ 21 tests, 111 assertions, 0 échec ;
  - `php artisan test` : ✅ 135 tests, 668 assertions, 0 échec ;
  - `git diff --check` : ✅ aucun problème d’espaces.

### 17/12/2026 — Page du lot, facturation groupée et proposition de facture périodique

- **Constat** : après création d’une prestation groupée, `groupedStore`
  redirigeait vers `visits.show` de la première visite uniquement ; aucune
  action ne permettait de facturer les N prestations créées en une fois.
- **Routes ajoutées** (avant le wildcard `GET /visits/{visit}`) :
  - `GET /visits/batch/{batch}` (`visits.batch.show`, `VisitController@batchShow`,
    permission `view visits`) ;
  - `POST /visits/batch/{batch}/invoice` (`visits.batch.invoice`,
    `VisitInvoiceController@storeBatch`, permission `view visits` +
    `create invoice`).
- **Redirection** : `VisitController@groupedStore` redirige désormais vers
  `visits.batch.show` du lot créé au lieu de la fiche de la première visite.
- **Page du lot** (`resources/views/visits/batch-show.blade.php`) :
  - en-tête société, nombre d’employés, plage de dates, contrat d’assurance ;
  - cartes montant du lot et nombre de prestations à facturer (masquées sans
    `view financial data`) ;
  - tableau des N visites : date, employé/assuré, statut, montant, état de
    facturation (à facturer / facturée / incluse dans une facture périodique),
    lien fiche visite et lien facture ;
  - bouton « Facturer toutes les prestations réalisées (N) » ;
  - encart « Facturation périodique » proposant un bouton « Créer la facture
    périodique du lot » **sans redirection automatique** après facturation,
    pré-rempli avec le destinataire (assureur du contrat sinon client), la période
    couvrant les dates du lot et les factures de visite du lot
    (`visit_invoice_ids[]`).
- **Facturation du lot** (`VisitInvoiceController@storeBatch`) : transaction
  avec verrouillage des visites du lot ; ignore statuts non `realisee` et visites
  déjà facturées ; appelle `VisitInvoiceService::createFromVisit()` pour les
  autres ; crée N factures de visite individuelles (aucune facture de lot) ;
  message avec nombre de factures générées et prestations ignorées ; anti-double
  facturation.
- **Assistant période libre** (`StatementController@create` +
  `statement-create.blade.php`) : accepte `visit_invoice_ids[]` pour
  pré-sélectionner plusieurs factures du lot, en conservant `visit_id` unitaire.
- **Fiche visite** (`visits.show`) : l’encart « Prestation groupée » ajoute le
  lien « Voir tout le lot ».
- **Tests** (`tests/Feature/GroupedVisitTest.php`) : redirection vers le lot,
  rendu de la page et bouton groupé, génération de N factures avec skip déjà
  facturées/non réalisées, anti-double facturation, permissions, 404 lot inconnu,
  CTA périodique pré-rempli et pré-sélection dans l’assistant.
- **Vérifications** :
  - `php artisan test --filter=GroupedVisitTest` : ✅ 25 tests, 155 assertions, 0 échec ;
  - `php artisan test` : ✅ 139 tests, 712 assertions, 0 échec.

### 17/12/2026 — Création rapide inline (client, assureur, contrat)

- **Objectif UX** : réduire les allers-retours entre onglets lors de la saisie
  d’une visite, d’une prestation groupée ou d’une facture périodique. Le client
  peut désormais créer un destinataire, un client et/ou un contrat d’assurance
  depuis l’écran courant, sans quitter le formulaire.
- **Endpoints JSON ajoutés** :
  - `POST /clients/quick` (`clients.quick.store`, `ClientController@quickStore`) :
    création rapide `assureur`, `entreprise` ou `particulier` ;
    champs `type`, `name`, `phone` obligatoires, `email`, `city`, `address`,
    `niu`, `rccm`, `discount_rate` facultatifs ; `recipient_type`, `is_taxable`,
    `niu`/`rccm` et `discount_rate` normalisés côté serveur selon le type ;
    réponse `201 { client: { id, name, type, recipient_type, display_type,
    discount_rate } }`. Permissions : `view clients` + `create client`
    (entreprise/particulier/assureur) ou `manage insurers` (assureur
    uniquement) ; un rôle sans `create client` ne peut pas créer
    d’entreprise ni de particulier.
  - `POST /clients/{client}/contracts/quick`
    (`clients.contracts.quick.store`, `ClientController@quickStoreContract`) :
    crée un contrat pour une entreprise ou un particulier, avec un assureur
    existant (`insurer_id`) **ou** un nouvel assureur créé dans la même
    transaction (`new_insurer_name`, `new_insurer_phone`, email/remise
    facultatifs) ; champs `coverage_rate`, `start_date`, `end_date`,
    `is_active` ; réponse `201 { contract: {...}, insurer: { id, name } }`.
    Permissions : `view clients` + `edit client` ; la création d’un nouvel
    assureur exige en plus `create client` ou `manage insurers`. Refuse en
    `422` une cible qui n’est pas une entreprise/un particulier, un doublon
    client + assureur ou des dates incohérentes.
- **Composants Alpine réutilisables** :
  - `resources/views/components/quick-client-modal.blade.php` : modale
    `quickClientModal()` (types filtrés selon permissions, champs adaptés au
    type, validation et erreurs `422`, fetch JSON avec jeton CSRF, événement
    fenêtre `quick-client-created` avec `scope`).
  - `resources/views/components/quick-contract-modal.blade.php` : modale
    `quickContractModal()` (assureur existant ou option « Nouvel assureur… »,
    taux de couverture, dates, actif, événement `quick-contract-created`).
- **Intégrations** :
  - Assistant de facture périodique (`statement-create.blade.php`) : bouton
    « ＋ Nouveau destinataire » visible avec `create client` ou
    `manage insurers` ; le client créé est ajouté dans le bon `<optgroup>`,
    sélectionné, sa remise par défaut appliquée et les options de la période
    rechargées automatiquement.
  - Formulaire de visite simple (`visits/create.blade.php`) et formulaire
    groupé (`visits/grouped-create.blade.php`) : boutons « ＋ Nouveau
    client »/« ＋ Nouvelle société » (permission `create client`) et
    « ＋ Nouveau contrat » (permission `edit client`) ; le client créé est
    sélectionné et ses agents/contrats chargés ; le contrat créé est ajouté et
    sélectionné immédiatement. `loadClientData()` fusionne les contrats créés
    entre-temps pour éviter qu’une réponse réseau antérieure ne les écrase.
  - `VisitController@create` et `groupedCreate` transmettent désormais la liste
    des assureurs aux vues pour alimenter la modale de contrat.
  - Page assureur (`insurers/assures.blade.php`) : le lien « Nouveau client »
    en nouvel onglet est remplacé par le bouton modal inline ; le client créé
    est ajouté aux candidats, sélectionné et le panneau « Ajouter » s’ouvre
    pour finaliser le rattachement à l’assureur.
- **Tests** (`tests/Feature/QuickCreateUxTest.php`, 12 tests, 135 assertions) :
  création JSON des 3 types de client + normalisations ; validation type,
  champs et NIU ; permissions `create client` / `manage insurers` / `edit
  client` ; contrat avec assureur existant et anti-doublon ; création d’un
  nouvel assureur + contrat ; refus des cibles non éligibles ; rendu des
  boutons et modales dans l’assistant périodique, les deux formulaires de
  visite et la page assureur, avec masquage sans permission.
- **Vérifications** :
  - `php artisan test --filter=QuickCreateUxTest` : ✅ 12 tests, 135 assertions, 0 échec ;
  - `php artisan test` : ✅ 151 tests, 847 assertions, 0 échec ;
  - `php -l` sur `ClientController`, `VisitController` et le test : ✅ aucune erreur ;
  - `php artisan route:list --path=clients/quick` et `--path=contracts/quick` : ✅ 2 routes trouvées ;
  - `php vendor/bin/pint --test app/Http/Controllers/ClientController.php routes/web.php tests/Feature/QuickCreateUxTest.php` : ✅ conforme ;
  - `git diff --check` : ✅ aucun problème d’espaces ;
  - contrôle des classes Tailwind des 6 vues concernées contre `public/build/assets/*.css` : ✅ 185 classes statiques, 0 manquante (dynamiques vérifiées aussi ; `max-w-lg` absent du CSS compilé a été remplacé par `max-w-xl`).

---

## 4. Fichiers touchés / créés

### Nouveaux fichiers

- `doc/prestation-groupee-technique.md`
- `doc/suivi-prestation-groupee.md`
- `database/migrations/2026_12_16_000001_add_collective_batch_id_to_visites_table.php`
- `resources/views/visits/grouped-create.blade.php`
- `resources/views/visits/batch-show.blade.php`
- `resources/views/components/quick-client-modal.blade.php`
- `resources/views/components/quick-contract-modal.blade.php`
- `tests/Feature/GroupedVisitTest.php`
- `tests/Feature/QuickCreateUxTest.php`

### Fichiers modifiés

- `app/Models/Visit.php`
- `app/Http/Controllers/VisitController.php`
- `app/Http/Controllers/VisitInvoiceController.php`
- `app/Http/Controllers/StatementController.php`
- `app/Http/Controllers/ClientController.php`
- `routes/web.php`
- `resources/views/visits/index.blade.php`
- `resources/views/visits/show.blade.php`
- `resources/views/visits/create.blade.php`
- `resources/views/insurers/assures.blade.php`
- `resources/views/invoices/statement-create.blade.php`
- `doc/refonte-facturation-periodique.md`

### Fichiers non touchés (travaux non liés / non suivis)

- `Mail_Prestataire_Clinique.docx` (suppression non indexée conservée)
- `README.md`, `doc/guide-deploiement.md`
- `PENTEST_*.md`, `gitleaks.tar.gz`, `nuclei.zip`

---

## 5. Commandes de vérification exécutées

| Commande | Résultat |
|---|---|
| `php artisan test --filter=GroupedVisitTest` | ✅ 20 tests, 108 assertions, 0 échec |
| `php artisan test` | ✅ 125 tests, 591 assertions, 0 échec |
| `php vendor/bin/pint --test tests/Feature/GroupedVisitTest.php database/migrations/2026_12_16_000001_add_collective_batch_id_to_visites_table.php` | ✅ conforme |
| `php artisan route:list --path=visits/grouped` | ✅ 3 routes trouvées (`GET visits/grouped/create`, `POST visits/grouped`, `POST visits/grouped/agents`) |
| `php artisan migrate --pretend` | ✅ SQL généré : `alter table visites add collective_batch_id varchar(36) null` + index |
| `git diff --check` | ✅ aucun problème d’espaces |
| `php vendor/bin/pint --test` (dépôt entier) | ⚠️ échec préexistant sur de nombreux fichiers du dépôt, dont `Visit.php` / `VisitController.php` déjà non conformes sur `main` ; les nouveaux fichiers sont conformes, aucun reformatage global effectué |
| `php artisan test --filter=GroupedVisitTest` (après page du lot) | ✅ 25 tests, 155 assertions, 0 échec |
| `php artisan test` (après page du lot) | ✅ 139 tests, 712 assertions, 0 échec |
| `php artisan test --filter=QuickCreateUxTest` | ✅ 12 tests, 135 assertions, 0 échec |
| `php artisan test` (après création inline) | ✅ 151 tests, 847 assertions, 0 échec |
| `php artisan route:list --path=clients/quick` / `--path=contracts/quick` | ✅ 2 routes trouvées (`POST clients/quick`, `POST clients/{client}/contracts/quick`) |
| `php -l app/Http/Controllers/ClientController.php app/Http/Controllers/VisitController.php tests/Feature/QuickCreateUxTest.php` | ✅ aucune erreur de syntaxe |
| `php vendor/bin/pint --test app/Http/Controllers/ClientController.php routes/web.php tests/Feature/QuickCreateUxTest.php` | ✅ conforme |
| `php vendor/bin/pint --test app/Http/Controllers/VisitController.php` | ⚠️ échec préexistant (mêmes règles que la version `HEAD` du fichier) ; pas de reformatage global |
| `git diff --check` | ✅ aucun problème d’espaces |

### Limites de vérification

- La migration n’a pas été appliquée sur la base MySQL locale (seulement
  `migrate --pretend` et migrations SQLite des tests).
- Les interactions Alpine/JS de la nouvelle vue (dont le mini-formulaire de
  création d’agent) n’ont pas été testées dans un navigateur ; le rendu serveur,
  l’endpoint JSON et la syntaxe JS sont couverts, pas le parcours DOM réel.
- Aucun build Vite n’a été lancé, conformément à la règle de la branche ; les
  185 classes statiques des vues concernées (dont les 2 nouveaux composants)
  sont présentes dans le CSS compilé existant, 0 manquante.
- Les interactions Alpine/JS des modales de création inline (ouverture,
  fermeture, création, sélection, gestion d’erreurs) n’ont pas été jouées dans
  un navigateur ; les endpoints JSON, les permissions, le rendu serveur et la
  présence des modales/boutons sont couverts par `QuickCreateUxTest`, pas le
  parcours DOM réel.

---

## 6. Questions restant ouvertes (hors périmètre v1)

- Heure de consultation par employé (`visit_time`) : à ajouter si le client en
  ressent le besoin.
- Éclatement des anciennes visites multi-agents en production (requête de
  recensement dans la doc technique).
- Encadrement du `patient_paid` par le montant patient dû (`max:patient_amount`).
- Refonte du formulaire simple (1 assuré par visite) et de l’UX
  (`doc/refonte-creation-prestation.md`).
- Édition groupée de tout un lot en une seule fois (v1 = édition par visite).
- L’écran d’édition historique d’une visite accepte encore plusieurs agents :
  éditer une visite issue d’un lot avec ce formulaire peut casser l’invariant
  « 1 visite = 1 assuré ». À restreindre dans une itération ultérieure (ou lors
  de la refonte du formulaire d’édition).
- Outil manuel d’éclatement des anciennes visites multi-agents si la production
  en contient.

---

## 7. Prochaines étapes recommandées

1. Relire et committer les changements sur `feature/visites-par-assure` (sans
   inclure les fichiers non liés).
2. Après déploiement : sauvegarder la base, exécuter
   `php artisan migrate --force`, puis recenser les anciennes visites
   multi-agents avec la requête SQL de la doc technique.
3. Faire un test manuel navigateur de la saisie groupée (ajout/suppression de
   cartes, sélection de service, calculs, erreurs de validation) sur un
   environnement de recette avec les assets compilés de `main`.
