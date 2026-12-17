# Prestation groupée par société — documentation technique

> Statut : **implémenté sur la branche `feature/visites-par-assure` — vérifié par tests**
> Date : 16 décembre 2026
> Branche : `feature/visites-par-assure`
> Documents liés :
> - `doc/prestations-par-assure.md` (analyse et plan fonctionnel)
> - `doc/suivi-prestation-groupee.md` (suivi d’implémentation)
> - `doc/refonte-creation-prestation.md` (refonte UX ultérieure)

---

## 1. Objectif technique

Permettre à un utilisateur autorisé de saisir en une seule fois une **prestation
groupée pour une société** (`clients.type = entreprise`), en créant **une `Visit`
distincte par employé**, reliées par un identifiant de lot `collective_batch_id`.

Invariant appliqué à tout le nouveau parcours :

> **1 `Visit` = 1 assuré** → 1 agent de la société (`agent_id` + pivot
> `visit_agents` à une ligne) **ou** 1 nom libre (`beneficiary_name`).

Le formulaire de visite simple existant (`visits.create/store`) n’est pas modifié
dans cette itération (compatibilité des anciennes visites multi-agents et de la
refonte UX à venir). Le parcours groupé est le parcours cible pour les sociétés.

---

## 2. Choix d’implémentation retenus

Ces choix complètent les questions restées ouvertes du plan fonctionnel. Ils sont
appliqués par défaut et révisables :

| Sujet | Décision | Statut |
|---|---|---|
| Heure de consultation | Date seule (`visit_date`), pas de colonne `visit_time` en v1. | CHOIX v1 |
| En-tête commun du lot | Société, contrat d’assurance, date par défaut (préremplissage + bouton « appliquer à tous »). | CHOIX v1 |
| Champs par employé | Agent ou nom libre, date de prestation, statut, lignes d’examens, contrôle alimentaire, objet, notes, remise globale (%), montant reçu du patient. | CHOIX v1 |
| Statut par défaut d’une carte | `realisee` (saisie majoritairement rétrospective), modifiable (planifiée / réalisée / annulée / absent). | CHOIX v1 |
| Contrat d’assurance | Sélectionné au niveau du lot, copié dans `insurance_contract_id` de chaque visite. | CHOIX v1 |
| Lignes partagées | Aucune : une ligne d’examen appartient à la visite d’un seul employé. | CHOIX v1 |
| Contrôle alimentaire | Champs propres à chaque carte (donc à chaque visite). | CHOIX v1 |
| Paiement patient | Par visite (champ `patient_paid` dans chaque carte). | CHOIX v1 |
| Anciennes visites multi-agents | Conservées telles quelles (lecture, édition, facturation existantes). Pas d’outil d’éclatement dans cette itération. | CHOIX v1 |
| Facturation | Aucune modification nécessaire de `StatementService` : une visite = un item, donc un item par employé ; le fallback multi-agents historique reste en place. | VÉRIFIÉ dans le code |
| Lot visible | Badge « Lot groupé » sur le détail + liste des autres employés du lot ; l’index continue d’afficher une ligne par visite. | CHOIX v1 |

---

## 3. Base de données

### Migration

Fichier :
`database/migrations/2026_12_16_000001_add_collective_batch_id_to_visites_table.php`

```php
Schema::table('visites', function (Blueprint $table) {
    $table->string('collective_batch_id', 36)->nullable()->index();
});
```

- Nullable : les visites existantes et les visites simples n’ont pas de lot.
- 36 caractères : UUID v4 généré par `Str::uuid()`.
- Aucune modification de `visit_exams`, `visit_agents`, `invoices` ou
  `invoice_items`.

### Modèle `Visit`

- `collective_batch_id` ajouté à `$fillable`.
- Méthode `batchSiblings()` : renvoie les autres visites ayant le même
  `collective_batch_id` (collection vide si aucun lot), triées par date puis id.

---

## 4. Routes et permissions

Dans `routes/web.php`, groupe `visits` (`permission:view visits`) et sous-groupe
`permission:create visit` :

| Méthode | URI | Nom | Action | Permissions |
|---|---|---|---|---|
| GET | `/visits/grouped/create` | `visits.grouped.create` | `VisitController@groupedCreate` | `view visits` + `create visit` |
| POST | `/visits/grouped` | `visits.grouped.store` | `VisitController@groupedStore` | `view visits` + `create visit` |
| POST | `/visits/grouped/agents` | `visits.grouped.agents.store` | `VisitController@groupedStoreAgent` | `view visits` + `create visit` + `edit client` |
| GET | `/visits/batch/{batch}` | `visits.batch.show` | `VisitController@batchShow` | `view visits` |
| POST | `/visits/batch/{batch}/invoice` | `visits.batch.invoice` | `VisitInvoiceController@storeBatch` | `view visits` + `create invoice` |

Création rapide associée (hors préfixe `/visits`, utilisée par les écrans de
visite et de facturation) :

| Méthode | URI | Nom | Action | Permissions |
|---|---|---|---|---|
| POST | `/clients/quick` | `clients.quick.store` | `ClientController@quickStore` | `view clients` + `create client` (entreprise/particulier/assureur) ou `manage insurers` (assureur seulement) |
| POST | `/clients/{client}/contracts/quick` | `clients.contracts.quick.store` | `ClientController@quickStoreContract` | `view clients` + `edit client` ; création d’un nouvel assureur : + `create client` ou `manage insurers` |

Les routes sont déclarées **avant** le wildcard `GET /visits/{visit}`.

- `groupedCreate` ne liste que les clients `entreprise` (et les services actifs
  pour le sélecteur de prestation).
- `batchShow` charge toutes les visites du `collective_batch_id` (404 si le lot
  est inconnu), triées par date puis id, avec client, agents, contrat, factures
  de visite et inclusions périodiques ; il calcule le montant du lot, le nombre
  de prestations réalisées à facturer et prépare le lien de facturation
  périodique pré-rempli.
- `storeBatch` facture en une transaction toutes les visites `realisee` non
  facturées du lot via `VisitInvoiceService::createFromVisit()` (une facture de
  visite par visite), ignore les visites non réalisées ou déjà facturées, puis
  redirige vers la page du lot. Aucune facture de lot n’est créée.
- Le serveur refuse un lot dont le `client_id` n’est pas une société.
- `groupedStoreAgent` crée un agent rattaché à la société depuis l’écran groupé,
  sans quitter la saisie en cours :
  - validation : `client_id` requis et de type `entreprise`, `name` requis,
    `email` / `phone` / `matricule` facultatifs (mêmes règles que
    `ClientController@storeAgent`) ;
  - réponse JSON `201` : `{ "agent": { "id", "name", "matricule", "phone" } }` ;
  - le bouton « + Créer un agent de la société » n’est affiché qu’avec
    `@can('edit client')`, et la route exige aussi cette permission côté serveur.

---

## 5. Contrat de données (POST `/visits/grouped`)

```php
[
    'client_id' => 12,                     // requis, existe, type = entreprise
    'insurance_contract_id' => 4,          // nullable, cohérent avec le client
    'default_date' => '2026-12-16',        // nullable, date d'aide à la saisie
    'assureds' => [                        // requis, min 1
        [
            'agent_id' => 21,              // nullable, existe, appartient au client
            'beneficiary_name' => null,    // nullable, requis si agent_id absent
            'visit_date' => '2026-12-10',  // requis, date
            'status' => 'realisee',        // requis, planifiee|realisee|annulee|absent
            'objet' => 'Bilan annuel',     // nullable
            'notes' => null,               // nullable
            'discount_value' => 0,         // nullable, 0..100 (remise globale %)
            'patient_paid' => 0,           // nullable, >= 0
            'produit_alimentaire' => null, // nullable
            'numero_lot' => null,          // nullable
            'origine_produit' => null,     // nullable
            'date_prelevement' => null,    // nullable, date
            'type_controle' => null,       // nullable, routine|surveillance|plainte|certification
            'statut_resultat' => null,     // nullable, en_attente|conforme|non_conforme
            'exam_items' => [              // nullable, tableau
                [
                    'designation_mode' => 'service', // service|libre
                    'service_id' => 5,        // requis si mode service
                    'description' => 'NFS',   // requis (auto-rempli avec le nom du service)
                    'quantity' => 1,          // requis, >= 0.01
                    'unit_price' => 5000,     // requis, >= 0
                    'discount_type' => 'pourcentage', // aucun|pourcentage|montant
                    'discount_value' => 0,    // requis, >= 0
                    'resultat_valeur' => null,
                    'unite_mesure' => null,
                    'valeur_limite' => null,
                    'est_conforme' => null,
                ],
            ],
        ],
    ],
]
```

### Règles de validation spécifiques

- `client_id` : `required`, existe dans `clients`, **type = `entreprise`**
  (`Rule::exists('clients', 'id')->where('type', 'entreprise')`).
- `insurance_contract_id` : cohérent avec le client et l’assureur (même contrôle que
  `VisitController@store`).
- Chaque entrée `assureds.*` :
  - `agent_id` **xor** `beneficiary_name` non vide (un assuré identifiable) ;
  - si `agent_id` : l’agent doit appartenir au `client_id` ;
  - pas de doublon d’`agent_id` dans le même lot ;
- `exam_items` : mêmes règles que le formulaire simple ; une ligne vide sans service
  et sans description est ignorée avant validation ; en mode `service`, la
  description vide est initialisée avec le nom du service ; en mode `libre`,
  `service_id` est mis à `null`.
- En cas d’erreur : redirection avec `errors` et `old input`, aucune visite créée
  (transaction).

---

## 6. Création côté serveur

Méthode `VisitController@groupedStore` :

1. Normalisation des lignes d’examens imbriquées
   (`normalizeGroupedExamItems`) via un helper commun avec `normalizeExamItems`.
2. Validation (`groupedStore` + `examItemRules('assureds.*.exam_items')`).
3. Contrôles métier (contrat, appartenance des agents, doublons, xor agent/nom
   libre) ; erreurs agrégées et renvoyées via `back()->withErrors()->withInput()`.
4. Génération de `$batchId = (string) Str::uuid()`.
5. `DB::transaction` : pour chaque entrée `assureds` :
   - construit les attributs de visite : `client_id`, `insurance_contract_id`,
     `collective_batch_id`, `agent_id` / `beneficiary_name`, `visit_date`, `status`,
     `objet`, `notes`, contrôle alimentaire, `discount_type` (`pourcentage` si
     remise > 0, sinon `aucun`), `discount_value`, `patient_paid` ;
   - `Visit::create(...)` ;
   - si `agent_id` : `$visit->agents()->sync([$agentId])` (une seule ligne pivot) ;
   - `syncExamLines($visit, $examItems)` ;
   - `$visit->recalculate()`.
6. Redirection vers la page du lot `visits.batch.show` (`/visits/batch/{batchId}`)
   avec le message « Prestation groupée enregistrée : N employé(s). ». La page
   liste les N visites et propose la facturation de toutes les prestations
   réalisées en un clic.

> `patient_paid` reste borné à `>= 0` comme dans le formulaire simple. La règle
> `max:patient_amount` évoquée dans la refonte UX n’est pas appliquée ici (hors
> périmètre).

---

## 7. Interface (`resources/views/visits/grouped-create.blade.php`)

Un composant Alpine `groupedVisitForm()` :

- **En-tête du lot** :
  - sélection de la société (`clients` limités aux entreprises) avec recherche ;
  - contrat d’assurance chargé via `GET /invoices/api/client/{client}` (mêmes
    données que le formulaire simple) ;
  - date par défaut + bouton « Appliquer cette date à tous ».
- **Carte agent / employé** (répétée pour chaque `entries[i]`) :
  - sélecteur d’agent/employé : liste des agents de la société + option « Nom
    libre (hors référentiel) » qui révèle le champ texte `beneficiary_name` ;
  - création d’un agent de la société directement dans la carte (bouton
    « + Créer un agent de la société », visible avec `edit client`) : petit
    formulaire inline (nom, matricule, téléphone) qui appelle
    `POST /visits/grouped/agents` en JSON, ajoute l’agent à la liste de la
    société, le sélectionne sur la carte et conserve toute la saisie en cours ;
    un clic sur Entrée dans ce mini-formulaire déclenche aussi l’ajout.
    **Attention** : le champ « Nom de l’agent » ne doit pas porter d’attribut
    HTML `required`, car ce bloc est masqué par `x-show` par défaut ; un champ
    requis caché bloque silencieusement la soumission du formulaire dans
    Chrome (`An invalid form control with name='' is not focusable`). La
    validation du nom reste assurée par `createAgent()` (message
    `entry.newAgentError`) et par `groupedStoreAgent` (`name => required`) ;
  - date de prestation (par carte), statut (par défaut `realisee`) ;
  - tableau d’examens propre à la carte : sélecteur de service avec recherche et
    résultats instantanés (simplifié, état par ligne), bascule « saisie libre »,
    quantité, prix unitaire, remise %, net calculé, suppression de ligne ;
  - bloc « Contrôle alimentaire » repliable par carte (case à cocher) avec produit,
    n° de lot, origine, date de prélèvement, type de contrôle, résultat global ;
  - bloc « Options » par carte : objet, notes, remise globale (%), montant reçu du
    patient ;
  - totaux de la carte : sous-total, remise globale, total, part assurance et
    ticket modérateur d’après le taux du contrat sélectionné ;
  - bouton « Retirer cet agent/employé » (masqué s’il ne reste qu’une carte) ;
  - en-tête visuellement distinct : nom/matricule de l’agent/employé (ou « Nom
    libre ») et date.
- **Ajout d’un agent/employé** : le bouton « + Ajouter un agent/employé » est
  placé **après la dernière carte**, pour créer une nouvelle carte sans devoir
  remonter en haut du formulaire.
- **Total du lot** : somme des totaux des cartes.
- **Noms des champs** : `assureds[ei][...]`, `assureds[ei][exam_items][ri][...]`.
- **Après erreur de validation** : les cartes sont reconstruites depuis
  `old('assureds')` ; les erreurs sont listées en haut du formulaire.
- **Après changement de société** : contrat, agents et cartes sont réinitialisés
  (une seule carte vide avec la date par défaut).
- **Classes CSS** : uniquement des classes Tailwind déjà utilisées dans les vues
  existantes ; **aucun build Vite lancé sur cette branche** (cf.
  `doc/guide-deploiement.md`).

- **Création inline sans changer d’écran** (17/12/2026) :
  - `＋ Nouvelle société` (visible avec `@can('create client')`) ouvre la modale
    `x-quick-client-modal` (type `entreprise`) ; le client créé est ajouté à la
    liste locale, sélectionné, et le chargement des agents/contrats se fait via
    `invoices.api.client` sans recharger la page.
  - `＋ Nouveau contrat` (visible avec `@can('edit client')`, dès qu’une société
    est sélectionnée) ouvre `x-quick-contract-modal` : choix d’un assureur
    existant ou création inline d’un nouvel assureur, taux de couverture,
    dates et statut actif. Le contrat est ajouté à la liste et sélectionné
    immédiatement (`quick-contract-created`, scope `grouped`).
  - En cas de réponse réseau de `loadClientData()` arrivée après la création,
    les contrats déjà présents sont fusionnés au lieu d’être écrasés.
  - Le formulaire simple (`visits.create`) et l’assistant de facture
    périodique (`invoices.statement.create`) utilisent les mêmes composants
    (`scope` `visit` / `statement`) ; voir
    `doc/refonte-facturation-periodique.md` § 13.
  - La page assureur (`insurers.assures`) remplace le lien en nouvel onglet
    « Nouveau client » par le même bouton modal (scope `insurer-assure`),
    ajoute le client créé aux candidats et présélectionne sa ligne.

### Liens d’accès

- Bouton « + Prestation groupée » dans l’en-tête de `resources/views/visits/index.blade.php`
  (visible avec `@can('create visit')`), à côté de « + Nouvelle prestation ».

---

## 8. Facturation, relevés et affichage

- **Page du lot** (`resources/views/visits/batch-show.blade.php`,
  `/visits/batch/{batch}`) :
  - liste chaque employé/visite du lot avec date, statut, montant (si permission
    `view financial data`), état de facturation, liens fiche visite et facture ;
  - bouton « Facturer toutes les prestations réalisées (N) » (permission
    `create invoice`) → `POST /visits/batch/{batch}/invoice` ;
  - après génération des factures de visite, encart « Facturation périodique »
    proposant un bouton vers l’assistant existant, **sans redirection
    automatique** : destinataire pré-rempli (assureur du contrat, sinon client du
    lot), période couvrant les dates du lot et factures de visite du lot
    pré-sélectionnées (`visit_invoice_ids[]`).
- `StatementService` / `StatementController` : la période reste libre ; le
  contrôleur accepte en plus `visit_invoice_ids[]` pour pré-sélectionner
  plusieurs factures de visite du lot dans l’assistant, en conservant la
  compatibilité avec `visit_id` unitaire et `insurer_id` / `month`.
- `VisitInvoiceService` : génère une facture de visite individuelle par visite
  réalisée (assurée ou non) ; la facturation groupée crée donc **N factures de
  visite**, jamais une facture de lot.
- `visits.show` : encart bleu « Prestation groupée » si `collective_batch_id`
  renseigné, avec lien « Voir tout le lot » et liens vers les autres fiches du
  lot.
- `visits.index` : une ligne par visite (N lignes pour un lot) + bouton d’accès.

---

## 9. Sécurité et garde-fous

- Autorisations : `view visits` + `create visit` pour le formulaire et le lot ;
  `edit client` en plus pour la création inline d’un agent de la société. Aucune
  route hors middleware `auth`/`verified`.
- Validation stricte : type de client `entreprise`, agents appartenant obligatoirement
  à la société, contrat cohérent avec le client, anti-doublon d’agent.
- Création rapide : les endpoints JSON valident le type de client, imposent
  `name`/`phone`, vérifient les permissions (`create client`, `edit client`,
  `manage insurers`), limitent les types accessibles sans `create client`,
  refusent les contrats sur un assureur et les doublons client + assureur.
- Aucune donnée de formulaire injectée sans validation ; échappement Blade standard
  et `@json` pour les données Alpine.
- Transaction : pas de lot partiel en cas d’erreur.
- Ne pas créer de visite avec `agent_id` hors société ni de contrat d’un autre client.

---

## 10. Tests réalisés

Fichier : `tests/Feature/GroupedVisitTest.php` (25 tests, 155 assertions).
Résultats détaillés et vérifications : `doc/suivi-prestation-groupee.md`.

1. Création groupée de 2 employés → 2 visites, même `collective_batch_id`, 1 agent
   chacune, lignes d’examens et totaux distincts.
2. Dates distinctes par employé (ex. fin de mois / début du mois suivant), chaque
   visite dans la bonne période du relevé mensuel.
3. Refus d’un lot pour un client `particulier`.
4. Refus : agent hors société ; doublon d’agent ; contrat incohérent ; entrée sans
   assuré ; agent + nom libre simultanés.
5. Employé référencé + nom libre dans le même lot.
6. Contrôle alimentaire par employé.
7. Relevé : deux `assured_name` distincts pour un lot de deux employés.
8. Facture directe sans assurance : `agent_id` correct.
9. Rollback : erreur sur la 2e entrée → aucune visite créée.
10. Affichage des autres employés du lot sur la fiche détail.
11. Création inline d’un agent de la société : endpoint JSON, rattachement à la
    société, agent immédiatement utilisable dans le lot ; refus d’un particulier,
    validation du nom, permissions `create visit` + `edit client` exigées ; le
    bouton inline est masqué sans `edit client`.
12. Non-régression de la suite existante (`php artisan test` : 125 tests,
    591 assertions, 0 échec, dont `CollectiveVisitSmokeTest` et
    `StatementAssuredGroupingTest`).
13. Redirection après création vers la page du lot ; la page affiche tous les
    employés, dates, statuts, montants et le bouton de facturation du lot.
14. Facturation du lot : une facture de visite par prestation réalisée non
    facturée, en ignorant les déjà facturées et non réalisées,
    anti-double facturation, erreur sans doublon, permissions `create invoice`
    et 404 lot inconnu.
15. Proposition de facture périodique : CTA pré-rempli avec destinataire
    assureur, période du lot et `visit_invoice_ids[]` pré-sélectionnés dans
    l’assistant.
16. Création rapide inline (`tests/Feature/QuickCreateUxTest.php`, 12 tests,
    135 assertions) : endpoints JSON client/contrat, permissions,
    anti-doublon, nouvel assureur, validation, et rendu des boutons/modales
    dans l’assistant périodique, les formulaires de visite simple/groupée et
    la page assureur. Suite complète : 151 tests, 847 assertions, 0 échec.

---

## 11. Déploiement (rappel)

- Migration : `php artisan migrate --force` (colonne nullable + index, sans effet
  destructif sur l’existant).
- Aucun changement d’asset compilé n’est requis (pas de build sur la branche ;
  le build `main` est géré séparément selon `doc/guide-deploiement.md`).
- Recensement préalable des anciennes visites multi-agents en production :
  ```sql
  SELECT COUNT(*) AS lots_multi_agents
  FROM (
      SELECT visit_id
      FROM visit_agents
      GROUP BY visit_id
      HAVING COUNT(*) > 1
  ) t;
  ```
  Aucune donnée historique n’est modifiée par cette implémentation.
