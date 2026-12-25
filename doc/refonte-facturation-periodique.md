# Refonte de la facturation — factures de visite et factures périodiques

> Statut : **cadrage fonctionnel et technique — implémentation en cours depuis le 17/12/2026**
> Date : 16 décembre 2026
> Branche : `feature/visites-par-assure`
> Objet : documenter la cible proposée pour remplacer le modèle actuel
> « facture directe / facture mensuelle d’assurance » par un modèle à deux
> niveaux : **une facture numérotée par visite**, puis des **factures
> périodiques** regroupant ces factures individuelles.
>
> Mise à jour du 16/12/2026 (audit SFEC et tests sandbox) : question 9 du § 10
> tranchée d'après la documentation officielle (docs.sfec.gouv.cg/api, section
> « Prise en charge par un tiers ») ; nouveau § 12 « Alignement SFEC — travaux
> nécessaires », avec les résultats des appels réels en sandbox au § 12.5.
>
> Mise à jour du 17/12/2026 (arbitrage client) : **le tiers payant SFEC est hors
> périmètre v1** (autorisation sectorielle toujours bloquante). Nouvelle règle
> de certification retenue : une facture de visite d'un client **non assuré**
> (particulier sans contrat, hors entreprise) est certifiée **directement** ;
> pour un client **assuré ou rattaché à une entreprise**, la certification SFEC
> se fait **uniquement sur la facture périodique** (mensuelle ou période libre).
> Voir § 1 D6 et § 12.7.
>
> Mise à jour du 18/12/2026 (arbitrage client) : **remise de prise en charge par
> ligne** et certification SFEC des **deux documents** d'un parcours assuré.
> La facture de visite du client porte une remise égale à la part assureur et un
> net égal à la part patient (ticket modérateur) ; la facture périodique de
> l'assureur porte une remise égale à la part patient (`100 − couverture`) et un
> net égal à la part assureur. La somme des nets des deux documents reconstitue
> le montant complet de la visite, sans double comptage et sans
> `third_party_coverage` / `is_third_party_share`. Voir § 1 D6, § 6.6, § 10 Q9,
> § 12.7 et § 14.
>
> Documents liés :
> - `doc/workflows-parcours-utilisateurs.md` (description de l’existant)
> - `doc/inspection/p9-facturation-unifiee.md` (choix précédents, à faire évoluer)
> - `doc/prestation-groupee-technique.md` (prestation groupée = 1 visite par assuré)
> - `doc/prestations-par-assure.md`

---

## 1. Décisions utilisateur actées

Les points suivants sont la cible exprimée par l’utilisateur. Ils remplacent les
choix de la refonte P9 qui interdisaient la facture individuelle pour une visite
assurée.

- **D1 — Une visite = une facture individuelle.**
  Chaque visite doit générer sa propre facture, **imprimable et numérotée**.
  C’est la brique de base de toute la facturation.

- **D2 — La facture périodique regroupe des factures individuelles.**
  Une facture périodique n’est plus une facture qui contient directement des
  lignes de visites : elle répertorie et agrège des **factures de visite**
  déjà générées.

- **D3 — La facturation périodique n’est pas réservée aux assurés.**
  Un particulier non assuré ou une entreprise non assurée doit aussi pouvoir
  regrouper ses factures de visite sur une période.

- **D4 — Période choisie par l’utilisateur.**
  L’utilisateur doit pouvoir choisir la période de regroupement : une semaine,
  un mois, deux mois, et au-delà (trimestre, semestre, année, période
  personnalisée). La période ne doit plus être limitée au mois calendaire
  `YYYY-MM`.

- **D5 — Compatibilité avec la prestation groupée.**
  Une prestation groupée crée déjà **une visite par employé**. Chaque visite
  produira donc sa propre facture individuelle. Une facture périodique pourra
  ensuite regrouper tout ou partie de ces factures.

- **D6 — Certification SFEC (arbitrage du 17/12/2026, complété le
  18/12/2026).**
  - **Client non assuré** (particulier sans contrat d'assurance, hors
    entreprise) : la **facture de visite** est certifiée SFEC directement.
  - **Client rattaché à une entreprise sans contrat d'assurance** : la
    facture de visite n'est pas certifiée directement ; la certification se
    fait sur la **facture périodique** de l'entreprise.
  - **Visite assurée** (contrat d'assurance) : la **facture de visite** du
    client **et** la **facture périodique** de l'assureur sont **toutes deux
    certifiables SFEC** (arbitrage du 18/12/2026). La facture de visite porte
    par ligne une **remise de prise en charge** égale à la part assureur et un
    net égal à la part patient ; la facture périodique porte par ligne une
    remise de prise en charge égale à la part patient (`100 − couverture`) et
    un net égal à la part assureur. Les deux nets s'additionnent pour
    reconstituer le montant complet sans double comptage (voir § 14).
  - **Facture périodique d'un particulier non assuré** : non certifiable, les
    factures de visite ayant déjà été certifiées directement.
  - **Tiers payant SFEC mis de côté pour la v1** : pas de bloc
    `third_party_coverage`, pas de marqueur `is_third_party_share`. On ne
    dépend plus de l'autorisation sectorielle SFEC pour livrer le besoin
    client. Les travaux § 12 restent documentés pour une phase ultérieure.

> Conséquence : la mention « Facturer dans une facture mensuelle » sur une visite
> assurée n’est plus la seule action de facturation. La facture de visite devient
> le document de référence, et la facture périodique un document de regroupement.

---

## 2. Constat de l’existant — VÉRIFIÉ

### 2.1 Deux factures parallèles, pas une hiérarchie

Aujourd’hui, dans `invoices` :

| Élément | Facture normale | Facture mensuelle d’assurance |
|---|---|---|
| Marqueur | `is_statement = false` | `is_statement = true` |
| Origine | Formulaire manuel, devis, ou `VisitInvoiceService` | `StatementService` |
| Lien avec les visites | `invoice_items.source_visit_id` | `invoice_items.source_visit_id` |
| Destinataire | Client / entreprise / particulier | Assureur (`client_id` de type assureur) |
| Période | Date de facture | `statement_start_date` → `statement_end_date` |
| Modification | Possible tant que brouillon | Interdite manuellement |

Les deux types sont donc **deux factures finales concurrentes**, pas un parent et
ses enfants :

```text
Aujourd’hui

Visite ──► InvoiceItem(source_visit_id) ──► Facture normale
                                      └──► Facture mensuelle (is_statement = true)
```

### 2.2 Ce que cela impose concrètement

- `VisitInvoiceService::createFromVisit()` **refuse** les visites ayant un
  `insurance_contract_id` : une visite assurée ne génère donc aucune facture
  individuelle.
- `StatementService` sélectionne directement des **visites** (`visite.status =
  realisee`, période mensuelle, `whereDoesntHave('statementItems')`) et crée une
  facture `is_statement = true` avec une ligne par visite.
- `StatementService::resolvePeriod()` n’accepte qu’un mois `YYYY-MM` et calcule
  le premier et le dernier jour du mois.
- `Visit::isBilled()` vérifie l’existence d’un `InvoiceItem` lié à la visite, tous
  types de factures confondus.
- Les écrans, exports et services qui spécialisent `is_statement` sont nombreux :
  `StatementService`, `Invoice`, `SfecService`, `AccountExportService`,
  `BalanceStatementService`, les impressions et les vues de factures/paiements.
- Une visite non assurée ne peut pas être regroupée périodiquement : elle part
  directement dans une facture normale unique.

### 2.3 Pourquoi le modèle actuel embrouille

1. Le mot « facture mensuelle » désigne en réalité un **relevé assureur** qui
   contient directement des lignes de visites.
2. Il n’existe pas de facture individuelle pour les visites assurées.
3. Le circuit dépend du contrat d’assurance : visite assurée → relevé assureur ;
   visite non assurée → facture directe. Les deux ne se regroupent jamais.
4. La période est figée au mois calendaire pour les relevés.
5. L’utilisateur ne peut pas imprimer une facture propre à une visite assurée
   sans passer par le relevé complet.

---

## 3. Vision cible

### 3.1 Deux niveaux de documents

```text
Cible

Visite (1 assuré / 1 visite)
  │
  └──► Facture de visite (individuelle, numérotée, imprimable)
         ├── détail des examens
         ├── total
         ├── part assureur (si contrat)
         └── ticket patient
                │
                ▼
Facture périodique (numérotée, imprimable)
  ├── destinataire : assureur, entreprise ou particulier
  ├── période : semaine, mois, 2 mois, …, personnalisée
  └── regroupe N factures de visite (ou seulement leur part due)
```

### 3.2 Définitions

- **Facture de visite** : document individuel généré pour une visite. Elle porte
  les lignes d’examens, les remises commerciales, la remise de prise en charge
  par ligne (part assureur quand la visite est assurée), le total, la part
  assurance et le ticket patient. Elle est numérotée et imprimable.
- **Facture périodique** : document de regroupement pour un destinataire et une
  période. Elle liste les factures de visite incluses et calcule le montant dû
  par ce destinataire.
- **Facture manuelle hors visite** : document créé sans visite (client de
  passage, produit, prestation hors visite, conversion de devis). Ce flux reste
  nécessaire et distinct des factures de visite.
- **Part incluse dans une facture périodique** (`included_amount`) : montant
  d’une facture de visite effectivement réclamé par le destinataire de la
  facture périodique :
  - pour un assureur : la part assurance de la facture de visite ;
  - pour un client non assuré : le montant total dû ;
  - le cas d’un regroupement de la part patient d’une visite assurée est à
    trancher (voir § 10).

### 3.3 Invariants à garantir

- **I1** — Une visite réalisée donne au plus **une seule facture de visite**
  (relation 1 → 0..1, à rendre unique).
- **I2** — Une facture de visite n’est jamais facturée deux fois : elle ne peut
  être incluse que dans **une seule facture périodique active** à la fois.
- **I3** — Une facture périodique ne crée pas de nouvelles lignes d’examens :
  elle agrège des factures de visite existantes et figent le montant inclus.
- **I4** — Une facture périodique annulée ou supprimée libère ses factures de
  visite, qui redeviennent sélectionnables.
- **I5** — Une facture de visite déjà incluse dans une facture périodique ne
  doit pas être proposée dans une autre période, sauf libération explicite.
- **I6** — Numéro unique pour chaque document ; une facture périodique et une
  facture de visite ne partagent jamais le même numéro.
- **I7** — Les montants d’une facture périodique sont recalculés à partir des
  montants inclus, sans réécrire l’historique des factures de visite.

---

## 4. Parcours cibles

### 4.1 Visite non assurée (particulier ou entreprise)

1. La visite passe à `realisee`.
2. Une facture de visite individuelle est générée (numérotée, imprimable).
3. Le patient ou l’entreprise peut payer cette facture directement.
4. Optionnellement, l’utilisateur génère une **facture périodique client** sur
   une période choisie : elle regroupe les factures de visite non encore
   incluses de ce client (montant total dû ou restant dû, règle à confirmer).
5. La facture périodique est numérotée et imprimable.

### 4.2 Visite assurée

1. La visite passe à `realisee`.
2. Une facture de visite est générée pour cette visite :
   - total de la prestation ;
   - part assurance ;
   - ticket patient.
3. Le patient règle sa part sur la facture de visite (comme aujourd’hui via
   `patient_paid` / paiements).
4. L’assureur est facturé via une **facture périodique assureur** :
   - même destinataire : assureur ;
   - période arbitraire (semaine, mois, 2 mois, personnalisée) ;
   - elle regroupe les factures de visite dont la part assurance est due ;
   - montant = somme des parts assurance incluses.
5. La facture périodique est numérotée, imprimable, et son règlement doit
   pouvoir solder la part assurance des factures de visite incluses (voir § 6.4).

### 4.3 Prestation groupée

- N employés → N visites → **N factures de visite**.
- Une facture périodique assureur peut regrouper les parts assurance de ces N
  factures si elles sont dans la période choisie.
- Une prestation groupée non assurée peut aussi être regroupée dans une
  facture périodique client (entreprise).
- Le `collective_batch_id` reste un outil de traçabilité du lot ; il ne crée pas
  de facture de lot.
- La page du lot (`/visits/batch/{batch}`) liste les N visites et propose
  « Facturer toutes les prestations réalisées » (N factures de visite
  individuelles). Une fois les factures générées, elle **propose** (sans
  rediriger automatiquement) la création d’une facture périodique pré-remplie
  avec le destinataire, la période et les factures de visite du lot.

### 4.4 Facture périodique pour un particulier non assuré

C’est le cas explicitement demandé :

1. L’utilisateur choisit le destinataire (particulier non assuré).
2. Il choisit une période : semaine, mois, 2 mois, trimestre, personnalisée…
3. L’écran affiche les factures de visite éligibles (non déjà incluses) et leurs
   montants.
4. L’utilisateur sélectionne tout ou partie des factures.
5. Le système génère une facture périodique numérotée et imprimable, avec la
   liste des factures de visite incluses et le total dû.

### 4.5 Facture manuelle hors visite

Conservée pour les cas sans visite :

- client de passage (`walk_in_name`) ;
- vente de produits ou prestation hors visite ;
- conversion de devis ;
- ajustement manuel.

Ces factures ne sont pas des factures de visite et ne suivent pas le même
circuit de génération automatique.

---

## 5. Périodes de facturation

### 5.1 Principe

La période est définie par une **date de début et une date de fin inclusives**,
stockées en base. Les raccourcis d’interface sont des aides de saisie, pas une
contrainte de stockage.

Raccourcis proposés :

| Raccourci | Période proposée (à confirmer) |
|---|---|
| Semaine | Semaine calendaire (lundi → dimanche) |
| Mois | Mois calendaire |
| 2 mois | Deux mois calendaires consécutifs |
| Trimestre | Trois mois calendaires |
| Semestre | Six mois calendaires |
| Année | Année calendaire |
| Personnalisée | Date de début et date de fin choisies librement |

### 5.2 Points à figer

- **Semaine calendaire ou 7 jours glissants ?** Proposition par défaut :
  semaine calendaire ISO.
- **« 2 mois » = 2 mois calendaires ou 60 jours glissants ?** Proposition par
  défaut : 2 mois calendaires, avec affichage explicite des dates exactes
  (`01/01/2027 → 28/02/2027`).
- **Date de rattachement** : date de la visite (`visit_date`) ou date d’émission
  de la facture de visite ? Proposition par défaut : `visit_date`, comme le fait
  aujourd’hui `StatementService`, avec date d’émission visible sur la facture.
- **Chevauchement** : une facture de visite déjà incluse dans une facture
  périodique active est exclue des propositions, même si les périodes se
  chevauchent.
- **Périodes sans facture** : afficher un message clair et empêcher la génération
  d’une facture périodique vide.

---

## 6. Modèle de données proposé — à valider en phase 1

Cette section est une **proposition d’architecture**. Les noms de colonnes
peuvent encore évoluer ; les invariants du § 3.3, eux, sont la cible.

### 6.1 Nature du document facture

Aujourd’hui `is_statement` (booléen) et `invoice_type`
(`standard` / `controle_alimentaire`) mélangent deux dimensions :

- le **rôle du document** : facture de visite, facture périodique, facture
  manuelle ;
- le **domaine médical** : analyses médicales ou contrôle alimentaire.

Proposition : introduire une colonne explicite de rôle, par exemple
`document_type` :

| Valeur proposée | Rôle |
|---|---|
| `visit` | Facture individuelle d’une visite |
| `periodic` | Facture périodique regroupant des factures de visite |
| `manual` | Facture manuelle hors visite |

`invoice_type` reste utilisé pour `standard` / `controle_alimentaire`.
`is_statement` et `statement_start_date` / `statement_end_date` deviennent des
colonnes héritées à migrer ou à conserver temporairement pour la
compatibilité (voir § 8).

### 6.2 Facture de visite

Champs principaux : les champs actuels de `invoices` (`client_id`, `agent_id`,
`insurance_contract_id`, `number`, `date`, `due_date`, `status`, totaux,
`discount_*`, `insurance_covered`, `patient_amount`, `notes`, `created_by`,
`invoice_type`, `document_type = visit`).

Ajouts / clarifications proposés :

- `visit_id` nullable, **unique** : lien direct 1 → 1 avec `visites`. Une visite
  ne peut avoir qu’une facture de visite.
- `insurance_contract_id` renseigné si la visite est assurée.
- `invoice_items.source_visit_id` conservé pour compatibilité et reporting ;
  il reste cohérent avec `visit_id`.
- Montants : total de la visite, part assurance, ticket patient, remises.
- Numéro et impression obligatoires, au même titre qu’une facture normale.

### 6.3 Facture périodique

Champs principaux : `document_type = periodic`, destinataire
(`client_id` = assureur, entreprise ou particulier), `number`, `date`,
`due_date`, `status`, `payment_status`, `currency`, `notes`, `created_by`.

Champs de période proposés :

- `period_start` et `period_end` (dates inclusives) — peuvent reprendre la
  sémantique de `statement_start_date` / `statement_end_date` ;
- `period_type` facultatif (`week`, `month`, `bimonth`, `quarter`, `custom`…)
  pour l’affichage et les filtres ; les dates restent la source de vérité.

Lien avec les factures de visite — deux options à trancher :

- **Option A (recommandée)** : table de liaison `invoice_period_items`
  (`periodic_invoice_id`, `visit_invoice_id`, `included_amount`, `position`),
  avec contrainte d’unicité sur la facture de visite active et suppression de la
  ligne quand la facture périodique est annulée. Elle permet de figer le
  montant inclus et de tracer finement les regroupements.
- **Option B (plus légère)** : clé `periodic_invoice_id` nullable sur la facture
  de visite + `included_amount`. Plus simple, mais moins souple si on veut
  conserver l’historique des regroupements annulés.

Dans les deux cas, une facture périodique ne doit pas recopier les lignes
d’examens comme source de calcul : elle liste les factures de visite incluses
et le montant dû par le destinataire.

### 6.4 Paiements

Aujourd’hui `payments` est rattaché à une `invoice_id`, et `Payment::booted()`
met à jour `paid_amount`, `status` et `payment_status` de cette seule facture.

Dans le modèle cible :

- **Paiement patient** : continue de s’imputer sur la **facture de visite**
  (ticket patient).
- **Paiement assureur / client périodique** : s’impute sur la **facture
  périodique**. Il faut ensuite déterminer comment il solde les factures de
  visite incluses :
  - option simple : la facture périodique porte le suivi du paiement et les
    factures de visite affichent « part incluse dans la facture périodique X » ;
  - option comptable plus fine : table d’allocations
    (`payment_allocations(payment_id, invoice_id, amount)`) pour répartir un
    paiement partiel entre les factures de visite.

Ce point doit être tranché avant la phase paiements : il conditionne le calcul
des restes dus, des statuts et des exports comptables.

### 6.5 Numérotation

- Chaque facture de visite et chaque facture périodique reçoit un numéro unique.
- Il faut décider si les deux types partagent la même série
  `F-4M-YYYY-NNNNNN` ou utilisent des préfixes/séries distincts (par exemple
  une série dédiée aux factures périodiques).
- La numérotation doit rester **transactionnelle et sans collision** (le
  problème historique P8 a montré qu’une recherche `LIKE` trop large pouvait
  produire un doublon).
- Les numéros historiques restent inchangés.

**Mise à jour 22/12/2026 — unicité renforcée :**

- Nouveau format : `F-4M-YYYY-NNNNNN-HHMM-XXXX` (séquence, heure/minute de
  création, 4 caractères aléatoires base 36).
- La séquence est persistée dans la table `invoice_sequences` (une ligne par
  année, verrouillée en transaction) : elle ne recule jamais, même après
  suppression d’une facture ou remise à zéro de la base locale.
- En cas de collision sur l’index unique, le suffixe aléatoire est retiré et
  un nouveau numéro est généré.
- Sur un `409` SFEC, `SfecService::certify()` vérifie que la facture distante
  correspond à la facture locale (numéro, acheteur/NIU, total TTC, nombre de
  lignes). Si ce n’est pas le cas, la certification est refusée et la facture
  locale reste non certifiée (cas de la facture sandbox 33, qui réutilisait un
  numéro déjà certifié le 25/11/2026).

### 6.6 Remise de prise en charge par ligne (18/12/2026)

Ajout sur `invoice_items` de `coverage_discount_rate` et
`coverage_discount_amount`, distincts de la remise commerciale
(`discount_type`, `discount_value`, `discount_amount`) :

- facture de visite assurée : `coverage_discount_rate = couverture`, net =
  part patient ;
- facture périodique assureur : `coverage_discount_rate = 100 − couverture`,
  net = part assureur ;
- facture périodique entreprise / particulier non assuré : champs nuls, net =
  montant inclus.

Le détail des formules, du payload SFEC et des tests figure au § 14.

---

## 7. Impacts techniques — VÉRIFIÉ

| Fichier / service | Impact prévisible |
|---|---|
| `app/Services/VisitInvoiceService.php` | Ne plus refuser les visites assurées ; générer la facture de visite pour toute visite réalisée (ou selon déclencheur retenu). |
| `app/Services/StatementService.php` | Remplacé ou généralisé en service de facturation périodique : cible `client_id` (assureur, entreprise, particulier), période libre, sélection de **factures de visite** et non de visites. `resolvePeriod()` mensuel à revoir. |
| `app/Http/Controllers/StatementController.php` | Assistant à généraliser : destinataire + période + type de regroupement. |
| `app/Models/Visit.php` | Relations vers la facture de visite ; `isBilled()` ne suffit plus pour distinguer « facturée » et « incluse dans une période ». |
| `app/Models/Invoice.php` | `document_type`, relations factures de visite / facture périodique, recalcul spécifique, `is_statement` hérité. |
| `app/Models/Payment.php` | Paiement sur facture périodique et allocation éventuelle aux factures de visite. |
| `app/Http/Controllers/InvoiceController.php` | Formulaire manuel à préserver ; validation des liens avec les visites à adapter au nouvel invariant. |
| `resources/views/visits/show.blade.php` | Afficher la facture de visite, son numéro et son impression ; le lien « facture mensuelle » devient un parcours périodique. |
| `resources/views/visits/index.blade.php` | Statuts de facturation à redéfinir : facture de visite générée / incluse dans une période / payée. |
| `resources/views/invoices/*` | Liste, détail, impression et édition à distinguer par type de document ; l’édition manuelle ne doit pas casser les factures de visite générées. |
| `resources/views/invoices/statement-create.blade.php` | Remplacé par un assistant « facture périodique » avec sélection de période libre et destinataire non assuré possible. |
| `app/Services/SfecService.php` | Branche `is_statement` à revoir : question tranchée (§ 10 Q9, § 12.3) — le connecteur doit émettre `third_party_coverage`, `is_third_party_share`, les avoirs (`creditNote`) et le taux de change ; détail des travaux au § 12. |
| `app/Services/Finance/AccountExportService.php` | Exports Sage : éviter de compter deux fois la même prestation (facture de visite + facture périodique). |
| `app/Services/Finance/BalanceStatementService.php` | Libellés et calculs de balance à adapter aux nouveaux types. |
| `resources/views/insurers/assures.blade.php` | Historique des factures périodiques assureur à adapter. |
| `tests/Feature/*` | La suite actuelle (`StatementAssuredGroupingTest`, `CollectiveVisitSmokeTest`, `VisitDirectInvoiceTest`, etc.) encode le modèle actuel : elle devra être migrée progressivement. |

---

## 8. Coexistence et migration de l’existant

Il y a déjà des factures et des relevés en base (`is_statement = true` et
`false`). Il faut éviter de casser l’historique et d’introduire une double
facturation.

Options à trancher :

1. **Marche avant avec historique figé (recommandée pour démarrer)**
   - les factures et relevés existants restent lisibles, imprimables et
     payables tels quels ;
   - les visites déjà facturées ne génèrent pas rétroactivement une deuxième
     facture ;
   - le nouveau circuit s’applique aux nouvelles visites, avec une marque
     « historique » sur les anciens documents.
2. **Rattrapage rétroactif**
   - créer des factures de visite pour les visites déjà incluses dans les
     anciens relevés et les rattacher au relevé existant ;
   - plus cohérent à long terme, mais nécessite de gérer la numérotation
     rétroactive, les paiements déjà passés et les documents SFEC signés.

Recommandation : commencer par l’option 1, puis évaluer un rattrapage limité aux
visites non payées / non certifiées si le besoin métier le confirme.

---

## 9. Découpage proposé du chantier

Le chantier est important, mais découpable en étapes vérifiables. Chaque étape
doit laisser la suite de tests verte et être commitée séparément.

### Phase 0 — Cadrage (ce document)
- Valider les décisions du § 10.
- Mettre à jour la spécification après arbitrage.

### Phase 1 — Modèle de données et invariants
- Ajouter le rôle du document (`document_type` ou équivalent).
- Ajouter le lien visite ↔ facture de visite unique.
- Ajouter les champs de période et le lien facture périodique ↔ factures de
  visite.
- Préparer la migration des données historiques (marquage ou coexistence).
- Tests de schéma et de contraintes.

### Phase 2 — Facture de visite systématique
- Généraliser `VisitInvoiceService` à toutes les visites (assurées et non
  assurées) selon le déclencheur retenu.
- Numérotation, impression et affichage de la facture de visite.
- Adapter `visits.show` et `visits.index` pour distinguer :
  - pas de facture de visite ;
  - facture de visite émise ;
  - facture de visite incluse dans une facture périodique.
- Tests de non-double-facturation.

### Phase 3 — Moteur de factures périodiques
- Remplacer/généraliser `StatementService` : destinataire assureur, entreprise
  ou particulier ; période libre ; sélection de factures de visite.
- Raccourcis semaine / mois / 2 mois / trimestre / personnalisé.
- Prévisualisation, sélection, exclusion des factures déjà incluses, montant
  inclus par destinataire.
- Numérotation et impression des factures périodiques.
- Tests assureur, particulier non assuré, entreprise, prestation groupée,
  chevauchement de périodes.

### Phase 4 — Paiements et comptabilité
- Paiement patient sur facture de visite.
- Paiement assureur / client sur facture périodique et allocation aux factures
  incluses.
- Adapter `AccountExportService`, `BalanceStatementService`, SFEC, tableaux de
  bord et écrans de paiement.
- Tests d’exports et de statuts.

### Phase 5 — Nettoyage et retrait de l'ancien parcours
- Retirer ou rediriger l'ancien assistant mensuel.
- Mettre à jour la documentation utilisateur et les tests historiques.
- Vérifier les performances et les indexes de recherche par période/client.

> Les travaux de conformité SFEC (connecteur v2, tiers payant, avoirs, devises,
> quotas) sont détaillés au § 12 ; ils se distribuent dans les phases 1 à 5.
> Les WP2/WP3 sont conditionnés par la réponse du support SFEC (§ 12.2,
> autorisation sectorielle).

---

## 10. Questions ouvertes à trancher avant de coder

1. **Déclenchement de la facture de visite** : automatique dès que la visite
   passe à `realisee`, ou action explicite « Générer la facture » ?
   *Recommandation : génération automatique idempotente à la réalisation, avec
   possibilité de la reprendre tant qu’elle est en brouillon.*
2. **Destinataire de la facture de visite assurée** : le client (patient ou
   entreprise) avec affichage du split part assureur / ticket patient, ou
   l’assureur ? *Recommandation : le client, l’assureur étant destinataire de la
   facture périodique.*
3. **Périmètre des factures périodiques pour les visites assurées** : uniquement
   la part assurance vers l’assureur, ou aussi la part patient vers le client ?
   *Recommandation v1 : part assurance seulement ; le ticket patient reste réglé
   sur la facture de visite. Le périodique client est ouvert aux visites non
   assurées.*
4. **Sémantique exacte des périodes** : semaine calendaire ISO, mois calendaire,
   2 mois calendaires, dates inclusives, période personnalisée. Dates stockées
   et affichées explicitement.
5. **Sélection** : toutes les factures éligibles automatiquement, ou choix manuel
   avec cases à cocher ? *Recommandation : prévisualisation + tout cocher /
   décocher, comme l’assistant actuel.*
6. **Paiement d’une facture périodique** : simple suivi au niveau du document
   parent, ou allocations explicites aux factures de visite ? *Recommandation :
   allocations si les paiements partiels doivent être gérés.*
7. **Numérotation** : série unique pour tous les documents ou séries distinctes
   par type ? *Recommandation : séries distinctes et lisibles, numéros
   historiques conservés.*
8. **Sort des anciennes factures mensuelles** : historique figé ou rattrapage
   rétroactif ? *Recommandation : historique figé d’abord.*
9. **Certification SFEC** : faut-il certifier chaque facture de visite, chaque
   facture périodique, ou les deux ?
   **Tranchée le 17/12/2026, complétée le 18/12/2026** :
   - client **non assuré** (particulier sans contrat, hors entreprise) →
     certification **directe de la facture de visite** ;
   - client **rattaché à une entreprise sans contrat** → facture de visite non
     certifiée directement ; certification de la **facture périodique** de
     l'entreprise ;
   - **visite assurée** → certification SFEC des **deux documents** : la
     facture de visite (ticket client, net = part patient) et la facture
     périodique de l'assureur (net = part assureur). Chaque ligne porte une
     remise de prise en charge distincte de la remise commerciale, avec des
     taux inverses selon le document (§ 14) ;
   - facture périodique d'un **particulier non assuré** → non certifiable
     (les factures de visite ont déjà été certifiées directement) ;
   - **tiers payant SFEC hors périmètre v1** : pas de `third_party_coverage`,
     pas de `is_third_party_share` ; l'autorisation sectorielle SFEC n'est
     plus un prérequis de livraison. Voir § 12.7.
   L'analyse antérieure (conservée pour mémoire) concluait à deux documents
   certifiés avec `third_party_coverage` et `is_third_party_share` :

   - la facture de visite d'un client **assuré** était la « facture du client » :
     `salesInvoice` au montant complet, portant le bloc `third_party_coverage`
     (`payer_name`, `payer_niu`, `payer_amount` = part assureur,
     `customer_amount` = part patient) ; la somme des deux parts doit valoir
     `amount_due` au centime près, et `amount_due` reste le TTC **complet** ;
   - la facture périodique **assureur** est la « facture de la part du tiers
     payeur » : marqueur `is_third_party_share: true`, **sans TVA**
     (`total_tax_amount` = 0, `additional_cent_tax` = 0, aucun article taxé),
     elle peut regrouper les parts de plusieurs factures de visite et n'est
     liée à aucune d'elles (traçabilité locale via `included_amount`, § 6.3) ;
   - la facture de visite d'un client **non assuré** est un `salesInvoice`
     simple, sans bloc ni marqueur.
   Reste à confirmer auprès du support SFEC : autorisation du secteur du labo
   pour le tiers payant (prérequis bloquant, sinon refus `400` — **refus
   effectivement observé en sandbox le 16/12/2026, § 12.5**), sémantique
   « exonéré ou chiffre d'affaires » de la part du tiers (la doc se contredit),
   taxes additionnelles du secteur (§ 12.2). La facture périodique d'un client
   **non assuré** n'a pas de contrepartie native SFEC et ferait double comptage
   du chiffre d'affaires si les deux documents étaient certifiés : cas à
   trancher — voir § 12.3, dernière ligne.
10. **Factures manuelles existantes** : restent-elles éditables comme aujourd’hui
    sans être rattachées à une visite ? *Proposition : oui, en les distinguant
    clairement des factures de visite et périodiques.*

---

## 11. Résumé exécutif

- **Problème** : le modèle actuel confond « facture individuelle » et « relevé
  périodique ». Les visites assurées n’ont pas de facture propre et les
  non-assurés ne peuvent pas être regroupés par période.
- **Cible** : une facture numérotée et imprimable par visite, puis des factures
  périodiques qui regroupent ces factures individuelles pour un destinataire
  (assureur, entreprise ou particulier) sur une période libre.
- **Nouveautés clés** : périodes semaine / mois / 2 mois / personnalisée,
  facturation périodique des non-assurés, hiérarchie documentaire et suivi des
  inclusions.
- **SFEC (mis à jour le 16/12)** : les deux documents certifiés se suivent —
  facture de visite avec bloc `third_party_coverage` (visite assurée) et
  facture périodique assureur avec `is_third_party_share` (sans TVA). Écarts
  constatés entre le code et la doc officielle, et travaux d'alignement : § 12.
- **Impact** : modèle de données, `StatementService`, `VisitInvoiceService`,
  paiements, exports comptables, SFEC, impressions et vues.
- **Méthode** : ne pas tout casser d'un coup ; figer les décisions du § 10 puis
  avancer par phases avec tests et commits atomiques.

---

## 12. Alignement SFEC — travaux nécessaires

> Ajout du 16/12/2026 à la suite de l'audit de la documentation officielle SFEC
> (https://docs.sfec.gouv.cg/api, pages « Certifier une facture » et
> « Secteurs et taxes additionnelles »), croisée avec le code. La spec de
> référence du dépôt (`doc/openapi.yaml`, v1.0.0, identique au fichier téléchargé
> le 27/10/2026) est **périmée** : elle ne contient ni la prise en charge par un
> tiers, ni les avoirs sur compte (`creditNoteOnAccount`), ni les factures
> d'acompte (`depositInvoice`), ni la retenue à la source (RAS), ni le taux de
> change (`exchange_rate`). Elle doit être remplacée par la référence OpenAPI en
> ligne (WP10).

### 12.1 Constats — écart entre le code et la doc officielle SFEC

| # | Constat | Preuve | Gravité |
|---|---------|--------|---------|
| A1 | Aucun champ « tiers payant » n'est émis : pas de `third_party_coverage` (facture du client), pas de `is_third_party_share` (facture de la part assureur) | grep `SfecService.php` : 0 occurrence | 🔴 Élevée |
| A2 | La part patient d'une visite assurée n'est jamais déclarée : la facture de visite est refusée pour les visites assurées et le relevé ne porte que la part assureur | `VisitInvoiceService.php:24-28` ; `SfecService.php:133-145` | 🔴 Élevée |
| A3 | Le relevé mensuel est certifié en `salesInvoice` simple, montants portés en exonéré, sans marqueur `is_third_party_share` | `SfecService.php:278-308` | 🔴 Élevée |
| A4 | Aucun avoir (`creditNote`) n'est émis : une facture certifiée puis annulée localement (`annulee`) reste certifiée côté SFEC, sans contre-passation | absence de `creditNote` dans `SfecService.php` | 🟠 Moyenne |
| A5 | La devise USD est acceptée par le code mais `exchange_rate` n'est jamais envoyé : le SFEC refuse en `400` tout USD sans taux | `SfecService.php:272-276` vs doc « USD sans taux : refusé » | 🟠 Moyenne (latente) |
| A6 | `assertPayloadConsistency()` est du code mort : appelé ligne 310, après le `return` de la ligne 278, il ne s'exécute jamais | `SfecService.php:278` puis `:310` | 🟠 Moyenne |
| A7 | `NiuRule` impose un préfixe M/P que la doc API ne mentionne pas (elle exige seulement 16-17 caractères) — risque de faux refus de NIU valides | `app/Rules/NiuRule.php:14` vs doc | 🟡 Faible (à confirmer, § 12.2 Q4) |
| A8 | Pas de gestion du quota `429` (en-têtes `X-RateLimit-*`) ni de retry/backoff | `SfecService::certify()` | 🟢 Faible |
| A9 | Champs optionnels utiles non émis : `custom_lines_above` (réf. contrat, bon de commande — imprimés sur la facture), `cashier_name`, `delivery_address`, `transaction_location`, `taxpayer_niu`, `additional_taxes` | grep `SfecService.php` : 0 occurrence | 🟡 Faible à moyenne |

Contexte équitable : le relevé « part assureur » a été audité et corrigé en
novembre (`doc/inspection/audit-sfec-remise-globale.md`, P3.1 — montant certifié
faux de 10 340 XAF sur F-4M-2026-000010, depuis corrigé). L'arithmétique du
payload est juste ; c'est le **modèle documentaire** (quels documents émettre,
avec quels champs métier SFEC) qui est à aligner.

Conformité déjà vérifiée, à conserver : `amount_due` = net à payer commercial
(jamais le reste après règlements) ; NIU obligatoire pour un destinataire
`business` (`SfecService.php:253-259`) ; gestion du `409` « numéro déjà utilisé »
par récupération de la certification existante ; `electronic_stamp_duty` = 0 ;
devise XAF par défaut ; `amount_due` toujours transmis (obligatoire en `400`
sinon pour un `salesInvoice`).

### 12.2 Questions externes — à poser au support SFEC avant de coder

1. **Autorisation sectorielle** : le secteur « laboratoire / analyses médicales »
   est-il autorisé à la prise en charge par un tiers ? Sans autorisation, toute
   requête portant le bloc ou le marqueur est refusée en `400` ; l'autorisation
   peut mettre jusqu'à 5 minutes à être prise en compte. **Prérequis bloquant**
   pour WP2/WP3. **Confirmé en sandbox le 16/12/2026** (clé de test d'un
   contribuable du secteur commerce) : refus `400 INVALID_VALUE` sur
   `third_party_coverage` et sur `is_third_party_share`, message « the activity
   sector of this business is not allowed third-party coverage » — voir § 12.5.
2. **Exonéré ou chiffre d'affaires** : la doc affirme que la facture de la part
   du tiers payeur « est comptée en entier dans le chiffre d'affaires, et pas
   dans le total exonéré », mais son exemple JSON renseigne `total_exempt_amount`
   avec le montant complet. Quelle valeur envoyer exactement ?
3. **Taxes additionnelles du secteur** : la liste (codes et taux) est chargée en
   direct depuis le SFEC sur la page dédiée ; quelles taxes s'appliquent au
   secteur du labo ? Le calcul du `tax_amount` incombe à l'intégration.
4. **Format NIU** : le préfixe M/P imposé par `NiuRule` est-il bien une
   contrainte SFEC, ou la règle est-elle « 16 ou 17 caractères » seulement ?
   **Testé en sandbox le 16/12/2026** : le NIU du tiers payeur (`payer_niu`)
   n'est soumis à aucun contrôle de format ni d'existence — la valeur `ABC` est
   acceptée par la validation (seule l'autorisation sectorielle la refuse). La
   règle M/P de `NiuRule` ne vient donc pas de la validation du tiers payeur ;
   elle reste à confirmer pour le NIU du destinataire (`recipient_niu`).
5. **Régime TVA des actes médicaux** (comptabilité / administration fiscale,
   pas SFEC) : le labo émet aujourd'hui en `tax_rate` 0. Confirmer le régime
   applicable — la doc SFEC impose que la TVA de la facture du client ne soit
   « jamais réduite » du fait du tiers payant, ce qui suppose un régime TVA
   effectif à clarifier.

### 12.3 Modèle de payload cible par type de document

| Document du nouveau modèle | Type SFEC | Champs clés | TVA |
|---|---|---|---|
| Facture de visite, client non assuré | `salesInvoice` | payload standard ; `amount_due` = total dû | selon régime (cf. § 12.2 Q5) |
| Facture de visite, client assuré (= « facture du client ») | `salesInvoice` | + `third_party_coverage { payer_name, payer_niu, payer_amount = part assureur, customer_amount = part patient }` ; `payer_amount + customer_amount = amount_due` au centime près ; `amount_due` reste le TTC **complet** ; la facture éditée affiche « Prise en charge … » et « Total reçu » | TVA du régime applicable, jamais réduite du fait du tiers payant |
| Facture périodique assureur (= « facture de la part du tiers payeur ») | `salesInvoice` | + `is_third_party_share: true` ; peut regrouper les parts de plusieurs factures de visite ; **aucun lien formel** avec elles (traçabilité locale via `included_amount`, § 6.3) | **aucune** : `total_tax_amount` = 0, `additional_cent_tax` = 0, aucun article taxé |
| Facture périodique client non assuré | ⚠️ à trancher | pas de contrepartie native SFEC au regroupement de factures **déjà certifiées** : certifier les deux documents double le chiffre d'affaires côté SFEC. Options : (a) périodique non certifiée (document de regroupement interne, imprimable) ; (b) certifier la périodique et non les factures de visite ; (c) autre schéma. Décision interne, puis question au support | — |
| Annulation d'un document certifié | `creditNote` | `reference_invoice_id` = numéro du document d'origine (facture de vente certifiée et existante, sinon `404`/`400`) ; plafonds `amount_due + total_debours` et `total_amount` à 0,01 près ; `creditNoteOnAccount` si aucune facture d'origine ; un avoir porte sa propre part (bloc ou marqueur, comme le document annulé) | propre à l'avoir |

Règles communes SFEC à coder : le bloc `third_party_coverage` **et** le marqueur
`is_third_party_share` sont exclusifs (jamais ensemble, sinon `400`) ; seuls
`salesInvoice` et `creditNote` les acceptent (`creditNoteOnAccount` les refuse) ;
ni le bloc ni le marqueur n'entrent dans la signature ; une facture de vente
sans `amount_due` est refusée en `400`.

### 12.4 Travaux (WP) — à distribuer dans les phases du § 9

| WP | Contenu | Dépend de | Phase |
|----|---------|-----------|-------|
| WP1 — Connecteur SFEC v2 | `SfecService` : ajout `third_party_coverage`, `is_third_party_share`, `exchange_rate` (obligatoire en USD), `additional_taxes`, `custom_lines_above`, `cashier_name` ; réparer `assertPayloadConsistency()` (A6, code mort) et l'étendre aux nouvelles contraintes (somme `payer_amount + customer_amount` = `amount_due` au centime ; facture part tier = zéro TVA ; bloc/marqueur exclusifs) ; gestion des `400` structurés (`errors[].field`, `code`) en plus du `409` existant | Réponses § 12.2 Q1/Q2 | 1 |
| WP2 — Facture de visite assurée conforme | Génération de la facture de visite (split part assureur / ticket patient) + certification en « facture du client » avec bloc tiers payant ; impression avec ligne « Prise en charge » et « Total reçu » ; paiement patient imputé sur cette facture | WP1, autorisation sectorielle | 2 |
| WP3 — Facture périodique assureur conforme | Marqueur `is_third_party_share`, zéro TVA, regroupement des parts via `included_amount` ; traçabilité locale des factures de visite incluses (SFEC n'impose aucun lien) ; paiement assureur imputé sur la périodique (cf. § 6.4, décision allocations) | WP1, WP2, décision § 6.4 | 3 |
| WP4 — Périodique client non assuré | Arbitrage « certifiée ou non » (§ 12.3, ligne 4) puis implémentation | Décision interne + support | 3 |
| WP5 — Avoirs / annulations | Émission `creditNote` (ou `creditNoteOnAccount`) à l'annulation de tout document certifié ; respect des plafonds SFEC ; synchronisation du statut local `annulee` ; un avoir ne peut pas viser un acompte ni une facture déjà entièrement créditée | WP1 | 3-4 |
| WP6 — Devises et taux | `exchange_rate` : obligatoire en USD (sinon `400`), XAF → `1` ou absent, EUR → parité `655.957` ou taux fourni ; montants toujours en XAF dans le payload ; taux à 6 décimales max ; un acompte doit reprendre devise et taux de sa facture de vente | WP1 | 2 |
| WP7 — Taxes additionnelles | Calcul et envoi `additional_taxes` (`tax_code` de la liste sectorielle, `tax_amount` calculé localement — le SFEC ne recalcule pas) | Réponse § 12.2 Q3 | 4 |
| WP8 — Numérotation et unicité | `invoice_id` unique par contribuable (`409` si doublon) ; séries distinctes facture de visite / facture périodique (§ 6.5) ; ne pas régresser sur l'histoire P8 (collision de numéros) | — | 1 |
| WP9 — Robustesse HTTP | Retry/backoff sur `429` et `5xx` ; idempotence (le `409` existant devient la référence) ; journalisation des payloads rejetés avec les `errors[].field` du SFEC | WP1 | 4 |
| WP10 — Hygiène de la spec | Remplacer `doc/openapi.yaml` (v1.0.0 périmée) par la référence OpenAPI en ligne ; consigner la date de consultation dans `doc/inspection/` ; instituer une vérification de la doc SFEC à chaque évolution du connecteur (pas de veille = retour des écarts A1-A9) | — | 1 |

### 12.5 Tests API sandbox — 16/12/2026

> But : vérifier le comportement réel du SFEC sur la prise en charge par un tiers
> et sur la consultation d'une facture d'assureur. Clé de sandbox fournie par
> l'utilisateur, non enregistrée dans le dépôt. Base :
> `https://sandbox.api.sfec.gouv.cg`.

**Portée de la clé — VÉRIFIÉ.** La clé est rattachée à un contribuable de
démonstration (`SOCIETE D'IMPORTATION ET DE DISTRIBUTION DU CONGO`, NIU
`M210000001852339`, secteur commerce), **pas au contribuable 4M**. Son secteur
n'est **pas autorisé** à la prise en charge par un tiers : toute certification
portant le bloc ou le marqueur est refusée.

**Deuxième clé testée.** La clé sandbox configurée dans l'application
(`company_settings.sfec_api_key_sandbox`) est rattachée à `PHARMACIE JULYD`
(NIU `P210000000099417`) ; son secteur refuse lui aussi le tiers payant, avec le
même message. Aucune des deux clés disponibles ne permet donc de certifier un
document tiers. À noter : la clé configurée dans l'application n'est pas celle
du contribuable 4M.

Les tests ci-dessous valident donc les règles de validation et l'absence de
modèle « assureur » côté SFEC, pas la certification effective d'un document
tiers.

#### Résultats des appels

| # | Requête | Résultat | Interprétation |
|---|---------|----------|----------------|
| T1 | `salesInvoice` 10 000, bloc `payer_amount` 8 000 + `customer_amount` 2 000 | `400` — `third_party_coverage` `INVALID_VALUE` : « the activity sector of this business is not allowed third-party coverage » | L'autorisation sectorielle est un prérequis réel, pas théorique. |
| T2 | Même facture, `payer_amount` 8 000 + `customer_amount` 1 000 | `400` — `AMOUNT_MISMATCH` : « payer_amount + customer_amount must equal amount_due » | Le contrôle arithmétique passe **avant** le contrôle sectoriel. |
| T3 | Bloc **et** `is_third_party_share: true` | `400` — `INVALID_VALUE` : « an invoice carries either a third-party coverage or the third-party share marker, never both » | Exclusivité confirmée, avant le contrôle sectoriel. |
| T4 | `salesInvoice` 8 000, `is_third_party_share: true`, TVA 0 | `400` — `is_third_party_share` `INVALID_VALUE` (secteur non autorisé) | Le marqueur est soumis à la même autorisation. |
| T5 | `is_third_party_share: true` avec TVA 18 % | `400` — `INVALID_VALUE` : « a third-party share invoice carries no VAT and no additional cent tax » | Zéro TVA confirmé, contrôle avant le secteur. |
| T6 | Bloc sur un `creditNoteOnAccount` | `400` — `INVALID_VALUE` : « only a salesInvoice or a creditNote can carry a third-party coverage » | Types autorisés confirmés. |
| T7 | `payer_amount: 0` | `400` — `INVALID_VALUE` : « payer_amount must be above 0 » | Part du tiers strictement positive. |
| T8 | `customer_amount` absent | `400` — `REQUIRED` : « third_party_coverage.customer_amount is required » | Part du client obligatoire, même à 0. |
| T9 | `payer_name` de 201 caractères | `400` — `INVALID_LENGTH` (200 max) | Limite confirmée. |
| T10 | `payer_niu` de 101 caractères | `400` — `INVALID_LENGTH` (100 max) | Limite confirmée. |
| T11 | `payer_niu: "ABC"` | Seul le refus sectoriel est renvoyé | **Aucun contrôle de format ni d'existence** du NIU du tiers. |
| T12 | Marqueur sur un `creditNoteOnAccount` | `400` — même message que T6 | Types autorisés confirmés pour le marqueur aussi. |
| T13 | `GET /invoices` avec `payer_name`, `buyer_name`, `payer_niu` | `totalPages` identique (81) ; `invoice_type=bogus` renvoie 0 | **Les filtres par payeur/client sont ignorés** ; seuls `invoice_type` et les dates filtrent. |
| T14 | `GET /invoices/TEST-REMISE-0AF245` | Champs plats, `third_party_coverage: null`, `is_third_party_share: false` | Le détail est bien complet, mais ne contient que les données du document. |
| T15 | Balayage de décembre 2026 (236 factures) | 0 facture avec bloc ou marqueur | Cohérent : le secteur de la clé n'autorise pas le tiers payant. |

#### Ce que cela implique pour la conception

1. **Le SFEC n'a pas de notion d'assureur ni d'assuré.** Il n'existe ni entité
   « assureur », ni liste d'assurés, ni endpoint pour rattacher plusieurs
   assurés à un document. Les chemins `/insurers`, `/insureds`,
   `/third-parties`, `/businesses`, `/taxpayers`, `/statements`, `/reports` et
   `/payers` renvoient tous `404`. Le tiers payeur n'est qu'un nom et un NIU
   libres (`payer_name`, `payer_niu`), sans vérification d'existence.
2. **Impossible de récupérer « la facture d'une assurance avec tous ses
   assurés » via le SFEC.** La consultation est limitée au `business_id` du
   vendeur lié à la clé ; les filtres par payeur ou client sont ignorés ; et la
   facture de la part du tiers (`is_third_party_share`) n'est liée à aucune
   facture de visite. Le regroupement assureur + assurés est donc **obligatoirement
   local** : le SFEC ne certifie que le total du document périodique.
3. **La facture périodique assureur reste un document local.** SFEC ne fournit
   ni la liste des assurés, ni le rapprochement avec les factures de visite ;
   `invoice_period_items` / `included_amount` (§ 6.3) est la seule source de
   vérité pour l'écran, l'impression et le lettrage.
4. **Attention au sens de `amount_due` sur la facture du client.** Il reste le
   TTC complet, part assureur incluse ; c'est `customer_amount` qui représente
   le ticket patient. Le suivi local du reste dû patient ne doit pas être dérivé
   de `amount_due`.
5. **Pas de double comptage si les deux documents sont certifiés** : la facture
   du client ne compte que `customer_amount` dans le chiffre d'affaires, la
   facture de la part du tiers compte le reste une seule fois (doc officielle).
   La facture périodique d'un client **non assuré** reste sans contrepartie
   SFEC et doit être tranchée (§ 12.3, dernière ligne).

#### Actions ouvertes

1. Demander au support SFEC l'**autorisation du secteur laboratoire** pour la
   prise en charge par un tiers, en sandbox **et** en production (propagation
   jusqu'à 5 minutes).
2. Obtenir une **clé sandbox rattachée au contribuable 4M** (ou à un
   contribuable du secteur laboratoire) : la clé actuelle appartient à un
   contribuable commerce et ne permet pas de valider la certification effective.
3. Après autorisation, rejouer T1 et T4 (attendu `201`), relire les documents
   via `GET /invoices/{id}` et vérifier l'écho de `third_party_coverage` et de
   `is_third_party_share`.
4. Tester ensuite les avoirs (`creditNote` avec bloc / avec marqueur), la
   sémantique `total_exempt_amount` vs chiffre d'affaires (§ 12.2 Q2) et le taux
   de change USD.
5. Conserver les scripts de test hors dépôt, clé en variable d'environnement
   uniquement (aucun secret versionné).

### 12.6 Critères d'acceptation SFEC (en sandbox, par WP)

1. **WP2** — Une visite assurée certifie une facture client dont la somme
   `payer_amount + customer_amount` égale `amount_due` au centime ; la facture
   SFEC éditée affiche la ligne « Prise en charge » et le « Total reçu » de la
   part patient.
2. **WP3** — Une facture périodique assureur part en `is_third_party_share: true`
   sans aucun montant de TVA, et regroupe au moins deux factures de visite.
3. **WP5** — Une facture annulée localement génère un `creditNote` SFEC acceptée
   (plafonds respectés) ; un second crédit de la même facture est refusé
   proprement, avec le message du SFEC restitué à l'utilisateur.
4. **WP6** — Une facture USD sans taux est refusée **localement avant envoi** ;
   une facture USD avec taux passe la certification sandbox.
5. **WP1** — `assertPayloadConsistency()` s'exécute réellement : test unitaire
   qui échoue sur un payload volontairement incohérent.
6. **WP9** — Un `429` SFEC est restitué à l'utilisateur avec le délai indiqué par
   `X-RateLimit-Reset`, sans doublon de certification au retry.
7. **WP10** — `doc/openapi.yaml` contient `third_party_coverage`,
   `is_third_party_share`, `depositInvoice` et `creditNoteOnAccount` (preuve que
   la spec à jour est en place).
8. **WP3 (traçabilité locale)** — Une facture périodique assureur regroupant
   plusieurs assurés affiche et imprime la liste locale des factures de visite
   incluses, alors que le SFEC ne renvoie ni liste d'assurés ni lien vers les
   factures d'origine (constaté § 12.5, T13-T15).

> **État au 16/12/2026** : les critères 1 à 3 et 8 restent **non validables**
> avec la clé sandbox actuelle, dont le secteur n'autorise pas le tiers payant
> (§ 12.5). Les critères 4 à 7 peuvent être préparés et testés indépendamment de
> l'autorisation sectorielle.

### 12.7 Décision du 17/12/2026 — tiers payant hors v1, certification conditionnelle

La livraison du besoin client (facture de visite + facture périodique) **ne
dépend plus de l'autorisation sectorielle SFEC**. Le tiers payant SFEC
(`third_party_coverage` / `is_third_party_share`) est reporté à une phase
ultérieure ; les WP2 et WP3 du § 12.4 restent documentés mais ne bloquent pas
la v1.

Règle de certification appliquée en v1 (mise à jour du 18/12/2026) :

| Document | Destinataire / situation | Certification SFEC |
|---|---|---|
| Facture de visite | Particulier **non assuré**, sans rattachement entreprise | **Autorisée** (certification directe) |
| Facture de visite | **Visite assurée** (contrat d'assurance) | **Autorisée** : ticket client, net = part patient, remise de prise en charge par ligne = part assureur (§ 14) |
| Facture de visite | Client de type entreprise / employé rattaché **sans contrat d'assurance** | **Bloquée** : utiliser la facture périodique de l'entreprise |
| Facture périodique | Destinataire **assureur** | **Autorisée** : net = part assureur, remise de prise en charge par ligne = part patient (`100 − couverture`) |
| Facture périodique | Destinataire **entreprise** (visites non assurées) | **Autorisée** |
| Facture périodique | Destinataire particulier non assuré | **Bloquée** : les factures de visite ont déjà été certifiées directement |
| Facture manuelle / historique | Hors nouveau circuit | Comportement existant conservé |

La facture périodique d'un assureur agrège la part assurance des factures de
visite (montant inclus figé dans le lien local) ; celle d'une entreprise
agrège ses factures de visite non assurées. Dans les deux cas, la source de
vérité du regroupement reste locale (`invoice_period_items.included_amount`).
Pour un parcours assuré, la somme du net de la facture de visite (part patient)
et du net de la facture périodique (part assureur) reconstitue le montant
complet de la visite sans double comptage.

### 12.8 Mise à jour du 18/12/2026 — remise de prise en charge et payload SFEC

- `SfecService::buildPayload()` n'écrase plus le prix unitaire de la ligne
  périodique avec `insurance_part` et n'annule plus la remise de ligne : il
  transmet le **prix complet** (`unit_price`), la quantité, puis
  `discount_amount` = remise commerciale + remise de prise en charge, avec le
  net (`subtotal` / `net_amount`) égal à la part attendue par le destinataire.
- `assertPayloadConsistency()` était du code mort après un `return` ; il est
  désormais exécuté avant l'envoi et bloque la certification en cas
  d'incohérence arithmétique (somme des sous-totaux, remises, TVA et nets).
- Compatibilité conservée avec les anciens relevés où `unit_price` valait la
  part assureur et où la remise de prise en charge n'existait pas en base : le
  payload en déduit une remise implicite `unit_price − insurance_part` tant que
  le taux de prise en charge est `null`.

---

## 13. UX de saisie — création rapide inline (17/12/2026)

### 13.1 Objectif et principe

Réduire les allers-retours entre onglets : depuis l’assistant de facture
périodique, un formulaire de visite ou la page assureur, l’utilisateur peut
créer un client (assureur, entreprise, particulier) et/ou un contrat
d’assurance (avec assureur existant ou nouvel assureur) **sans quitter
l’écran courant**. La création se fait par appels JSON CSRF, puis la liste
locale et la sélection du formulaire sont mises à jour immédiatement.

### 13.2 Endpoints additionnels

| Méthode | URI | Nom | Action | Permissions |
|---|---|---|---|---|
| POST | `/clients/quick` | `clients.quick.store` | `ClientController@quickStore` | `view clients` + (`create client` pour tous les types, ou `manage insurers` pour `assureur` seul) |
| POST | `/clients/{client}/contracts/quick` | `clients.contracts.quick.store` | `ClientController@quickStoreContract` | `view clients` + `edit client` ; nouvel assureur : + `create client` ou `manage insurers` |

Contrats de réponse :

- `POST /clients/quick` valide `type` (`assureur|entreprise|particulier`),
  `name` et `phone` requis, `email`, `city`, `address`, `niu` (règle NIU
  existante), `rccm`, `discount_rate` facultatifs. Le serveur force
  `recipient_type` (`business` sauf `particulier` → `individual`),
  `is_taxable` (faux pour un particulier), réserve `niu`/`rccm` aux
  entreprises et `discount_rate` aux assureurs. Succès : `201 { client: { id,
  name, type, recipient_type, display_type, discount_rate } }` ; erreurs :
  `422 { message, errors }`.
- `POST /clients/{client}/contracts/quick` accepte soit `insurer_id` (assureur
  existant), soit `new_insurer_name` + `new_insurer_phone` (+ email/remise
  facultatifs) pour créer l’assureur dans la même transaction, avec
  `coverage_rate`, `start_date`, `end_date`, `is_active`. Refuse un client
  `assureur` cible, un doublon client + assureur et les dates incohérentes.
  Succès : `201 { contract: { id, contract_number, insurer_id, insurer,
  coverage_rate, start_date, end_date, is_active }, insurer: { id, name } }`.

### 13.3 Composants et intégrations

- `resources/views/components/quick-client-modal.blade.php` : modale Alpine
  `quickClientModal()` avec sélecteur de type filtré par permissions, champs
  conditionnels (NIU/RCCM pour entreprise, remise pour assureur), erreurs
  serveur affichées, dispatch `quick-client-created` (avec `scope`).
- `resources/views/components/quick-contract-modal.blade.php` : modale
  `quickContractModal()` avec liste d’assureurs existants et option
  « Nouvel assureur… », dispatch `quick-contract-created`.
- **Assistant facture périodique** (`statement-create.blade.php`,
  `statementWizard()`) : bouton « ＋ Nouveau destinataire » visible si
  `create client` ou `manage insurers` ; types proposés = les 3 avec
  `create client`, sinon `assureur` seulement ; le client créé est ajouté dans
  l’`<optgroup>` de son type, sélectionné, sa remise initialisée et
  `loadOptions()` relancé pour la période courante.
- **Visites** (`visits/create.blade.php`, `visits/grouped-create.blade.php`) :
  boutons « ＋ Nouveau client »/« ＋ Nouvelle société » (`create client`) et
  « ＋ Nouveau contrat » (`edit client`) ; `loadClientData()` fusionne les
  contrats créés localement pour ne pas être écrasés par une réponse de fetch
  antérieure.
- **Page assureur** (`insurers/assures.blade.php`) : remplacement du lien
  « Nouveau client » en `target="_blank"` par la modale inline, puis ajout du
  client aux candidats et sélection automatique.

### 13.4 Permissions par rôle (matrice existante)

| Rôle | `create client` | `edit client` | `manage insurers` | Création inline accessible |
|---|---|---|---|---|
| `administrateur` | oui | oui | oui | Tous types + contrats + nouvel assureur |
| `secretaire` | oui | oui | non | Tous types + contrats (assureur existant ou créé via `create client`) |
| `comptable` | non | non | oui | Assistant périodique : **assureur uniquement** ; boutons contrat masqués |

Les boutons sont masqués côté Blade et chaque endpoint revérifie les
permissions côté serveur (aucune confiance dans l’UI).

### 13.5 Tests et vérifications

- `tests/Feature/QuickCreateUxTest.php` : **12 tests, 135 assertions, 0 échec**
  (création des 3 types de client, normalisations, validations, NIU,
  permissions, contrat existant + anti-doublon, nouvel assureur + contrat,
  refus cibles non éligibles, rendu conditionnel des boutons/modales dans
  l’assistant périodique, les deux formulaires de visite et la page assureur).
- `php artisan test` : **151 tests, 847 assertions, 0 échec**.
- `php artisan route:list --path=clients/quick` et `--path=contracts/quick` :
  2 routes présentes (`clients.quick.store`, `clients.contracts.quick.store`).
- `php -l` sur `ClientController`, `VisitController` et le test : aucune erreur ;
  `pint --test` conforme sur `ClientController`, `routes/web.php` et
  `QuickCreateUxTest` (`VisitController` conserve des écarts de style
  préexistants, identiques sur `HEAD`).
- Contrôle des classes Tailwind des 6 vues concernées contre
  `public/build/assets/*.css` : 185 classes statiques, 0 manquante (aucun build
  Vite lancé, conformément à la règle de la branche).

### 13.6 Limites

- Les interactions DOM réelles des modales (focus, fermeture Échap, clic
  extérieur, dispatch d’événements Alpine, mise à jour des selects) ne sont
  pas couvertes par un test navigateur ; seuls les endpoints, permissions et
  rendus serveur sont automatisés.
- Les tests ne créent pas de dossier client en double : la création rapide
  n’a pas de contrainte d’unicité sur le nom (comme le formulaire existant).
- La création d’un nouvel assureur depuis la modale de contrat exige
  `create client` ou `manage insurers` en plus de `edit client` ; un rôle
  disposant seulement d’`edit client` doit réutiliser un assureur existant.

---

## 14. Remise de prise en charge par ligne — implémentation du 18/12/2026

### 14.1 Principe métier

Une visite assurée donne lieu à **deux documents certifiables** :

1. la **facture de visite** (ticket du client) : le client ne paie que sa part ;
2. la **facture périodique** de l'assureur : l'assureur paie sa part.

Le montant complet de chaque prestation est conservé sur les deux documents,
mais avec des remises de prise en charge **inversées** :

| Document | Prix complet (`unit_price`) | Remise de prise en charge | Net |
|---|---|---|---|
| Facture de visite client | montant de l'acte | **couverture** (part assureur) | **part patient** (`100 − couverture`) |
| Facture périodique assureur | montant de l'acte | **part patient** (`100 − couverture`) | **part assureur** (`couverture`) |

Exemples sur un acte de 10 000 FCFA :

| Couverture | Facture de visite : remise / net | Facture périodique : remise / net | Somme des nets |
|---|---|---|---|
| 80 % | 8 000 (80 %) / 2 000 (20 %) | 2 000 (20 %) / 8 000 (80 %) | 10 000 |
| 70 % | 7 000 (70 %) / 3 000 (30 %) | 3 000 (30 %) / 7 000 (70 %) | 10 000 |

Cette remise de prise en charge est **distincte** d'une remise commerciale
(globale ou de ligne) : la remise commerciale s'applique d'abord, puis la
remise de prise en charge s'applique sur le montant restant. La remise
négociée d'une facture périodique (`discount_type` / `discount_value`) reste
une remise commerciale appliquée après la remise de prise en charge.

### 14.2 Modèle de données

Migration `database/migrations/2026_12_18_000001_add_coverage_discount_to_invoice_items_table.php` :

- `invoice_items.coverage_discount_rate` (`decimal(5,2)`, nullable) : taux de
  remise de prise en charge appliqué à la ligne. Pour une facture de visite,
  c'est la couverture du contrat ; pour une facture périodique assureur, c'est
  `100 − couverture`. `null` pour une ligne sans prise en charge (ou ancien
  relevé).
- `invoice_items.coverage_discount_amount` (`decimal(12,2)`, défaut `0`) :
  montant de la remise de prise en charge. Il est calculé dans le hook
  `saving` d'`InvoiceItem` à partir du taux quand celui-ci est renseigné.

`InvoiceItem` conserve `discount_amount` (remise commerciale seule) et
`net_amount = (quantité × prix unitaire − remise commerciale) − remise de
prise en charge`. Des accesseurs `line_gross` et `total_discount` facilitent
les vues et tests.

### 14.3 Calculs de la facture

- `VisitInvoiceService::createFromVisit()` : la remise globale de la visite est
  répartie au centime près sur les lignes ; chaque ligne porte
  `coverage_rate`, `coverage_discount_rate = couverture` et `insurance_part`.
  `Invoice::recalculate()` calcule alors :
  `subtotal` = somme des montants avant prise en charge (après remises
  commerciales de ligne), `insurance_covered` = somme des remises de prise en
  charge, `total` = `subtotal − remises commerciales − insurance_covered + TVA`,
  `patient_amount = total`.
- `StatementService::buildPeriodicInvoice()` : chaque ligne de la facture
  périodique porte `unit_price` = montant complet de la visite,
  `coverage_discount_rate = 100 − couverture`, `coverage_discount_amount` =
  part patient et `insurance_part` = `net_amount` = part assureur.
  `included_amount` stocke le net (part assureur) dans
  `invoice_period_items.included_amount`. Pour une entreprise ou un particulier
  non assuré, les champs de prise en charge restent nuls.
- `Invoice::recalculateStatement()` : `subtotal` = somme des montants complets
  (`quantité × unit_price`), `insurance_covered` = base facturable (net après
  prise en charge), `discount_amount` = remise commerciale négociée,
  `total = base − discount_amount`.
- `AccountExportService` : une facture de visite avec remise de prise en charge
  par ligne est traitée comme un ticket client (seule la part patient est
  encaissée sur ce document) ; la part assureur est comptée sur la facture
  périodique, sans double comptage. La ventilation historique des factures
  manuelles avec contrat reste inchangée.

### 14.4 Certification SFEC

- `Invoice::sfecCertificationBlockReason()` autorise la facture de visite
  assurée (exigeant une remise de prise en charge par ligne pour éviter de
  certifier une ancienne facture non régénérée), autorise la facture
  périodique assureur/entreprise, et continue de bloquer la facture de visite
  d'entreprise non assurée ainsi que la facture périodique d'un particulier non
  assuré.
- `SfecService::buildPayload()` transmet pour chaque ligne le prix complet
  (`unit_price`), le `discount_amount` global de ligne (remise commerciale +
  remise de prise en charge), le net (`subtotal`, `amount_after_discount`,
  `net_amount`, `total_amount`). La remise négociée au niveau facture est
  répartie sur les lignes comme auparavant.
- Le `subtotal` de la **facture** est le total avant toute remise (voir § 18).
- `assertPayloadConsistency()` est actif : toute incohérence entre somme des
  lignes et totaux de facture lève `SfecException` avant l'appel HTTP.
- Aucun champ `third_party_coverage` ni `is_third_party_share` n'est émis.

### 14.5 Vues et tests

- Vues adaptées : `invoices/show.blade.php`, `invoices/print.blade.php`,
  `invoices/_statement_tables.blade.php`, `invoices/_statement_print.blade.php`
  affichent le prix complet, la remise commerciale, la **remise de prise en
  charge** (montant et taux) et le net.
- Tests ajoutés/mis à jour :
  `PeriodicInvoiceTest::test_coverage_discount_is_inverted_and_both_documents_are_certified`
  (80 % et 70 %, inversion des deux documents, somme des nets, payloads SFEC et
  vues), `VisitDirectInvoiceTest`, `SfecPayloadTest`.

## 15. Refonte UI — encaissement depuis la visite et écran « À facturer » (18/12/2026)

Changements de **parcours** (aucune règle de calcul modifiée) :

- **« Enregistrer et encaisser »** dans le formulaire « Nouvelle visite »
  (`VisitController::store`, option `after_save=encaisser`) : la visite est
  créée, puis sa facture de visite est générée par
  `VisitInvoiceService::createFromVisit()` (règles du § 14 inchangées : ticket =
  part patient, remise de prise en charge = part assureur), passée au statut
  `envoyee`, et la part patient encaissée via `App\Services\PaymentRecorder`
  (même contrôle du reste dû que la fiche facture). Montant 0 : facture émise
  sans paiement. Visite non réalisée : refusé. Droits : `create invoice` pour
  facturer, `manage payments` pour encaisser.
- Le champ « Montant reçu du patient » (`visites.patient_paid`) n'est plus saisi ;
  la colonne et ses valeurs historiques sont conservées (non écrasées à la
  modification d'une visite).
- **Écran « À facturer »** (`invoices.to-bill`) : `StatementService::pendingRecipients()`
  réutilise la requête d'éligibilité de l'assistant
  (`eligibleVisitInvoicesQuery`) et le même montant inclus
  (`includedAmountFor` : part assureur, ou net pour une entreprise non assurée).
  Les particuliers non assurés n'y figurent pas (blocage SFEC intentionnel de
  leur facture périodique). « Préparer la facture » ouvre l'assistant avec les
  factures de visite listées déjà cochées.
- Liste des factures : l'onglet « Assureurs / entreprises » utilise
  `Invoice::periodic()` (`document_type = periodic` **ou** `is_statement`) ;
  l'ancien filtre ne voyait que `is_statement`.

Tests : `tests/Feature/UiLotTwoTest.php`, `UiLotThreeTest.php`.

## 16. Champs client requis pour SFEC — alignement API réelle (22/12/2026)

Les appels `POST /api/v1/invoices` réels sur le sandbox SFEC (7 factures de test
certifiées, 7 rejets de validation) ont montré que l'OpenAPI fournie est en
retard sur l'API :

| `recipient_type` | Téléphone absent | Email absent | RCCM absent |
|---|---|---|---|
| `business` | 400 — requis | 400 — requis | 201 — accepté |
| `government` | 400 — requis | 400 — requis | 201 — accepté |
| `foreign` | 400 — requis | 400 — requis | 201 — accepté |
| `individual` | 201 — accepté | 201 — accepté | 201 — accepté |

Conséquences appliquées :

- `resources/views/clients/create.blade.php` et `edit.blade.php` : le RCCM
  n'a plus d'étoile ni d'attribut requis ; téléphone et email sont requis
  uniquement pour `business`, `government` et `foreign` (méthode Alpine
  `requiresContact()`).
- `ClientController::store()` et `update()` : `phone` et `email` sont soumis à
  `required_unless:recipient_type,individual` ; `rccm` reste nullable.
- Migration `2026_12_22_000001_make_phone_nullable_on_clients_table` : la
  colonne `clients.phone` devient nullable pour les particuliers sans
  téléphone.
- Hors périmètre, conservé en l'état : `quickStore` garde un téléphone requis
  et un email facultatif ; le NIU de `clients/edit` reste requis pour tout
  destinataire non particulier.

Tests de non-régression : `tests/Feature/ClientCreateUxTest.php`.

### 16.1 Champs obligatoires configurables (24/12/2026)

Remplace les « Conséquences appliquées » ci-dessus. Règles détaillées :
`doc/champs-clients-configurables.md`.

- Les champs obligatoires d'un client se règlent par type de client dans
  **Paramètres du centre → Champs des clients** (`App\Support\ClientFields`).
  Réglage d'origine assoupli le 25/12/2026 : **seul le nom est obligatoire**
  (voir § 21 et `doc/champs-clients-configurables.md` § 15).
- Les exigences de la facturation SFEC (`App\Support\SfecRecipient`) déclenchent des
  avertissements, jamais un blocage à la saisie. Le NIU est exigé pour `business`.
- `SfecService::certify()` refuse une facture dont le client est incomplet avant
  tout appel à l'API.
- La création rapide suit le même réglage et propose désormais **tous** les
  champs du type, facultatifs sauf réglage contraire.
- L'import n'enregistre plus « - » à la place d'un téléphone vide.

## 17. Facturation flexible et facture assureur (24/12/2026)

Règles détaillées : `doc/facturation-flexible.md`. Les calculs du § 14 sont inchangés.

- L'assistant filtre les factures de visite par entreprise et par assuré ou employé.
  Seules les factures cochées **et affichées** sont facturées.
- `StatementService::createPeriodicBatch()` crée une seule facture (par défaut), ou
  une par entreprise ou par assuré, toutes adressées au même destinataire. Tout ou
  rien : si une facture échoue, aucune n'est créée.
- Une facture de visite annulée n'est plus éligible à une facture périodique.
- Une facture périodique annulée ne peut pas être rétablie si une de ses visites a
  été reprise dans une autre facture périodique active.
- La **facture assureur** (`VisitReportService`, `/invoices/releve/print`) présente
  les prestations de services facturées ou à facturer, avec couverture, remise de
  prise en charge (ticket modérateur) et net (part assureur), sur le modèle de la
  facture de sommation. L'aperçu est en lecture seule.
- Le bouton **Générer et certifier la facture** matérialise les prestations non
  facturées via `StatementService::createPeriodic()` puis certifie la facture
  numérotée via `SfecService::certify()` + `Invoice::storeSfecCertification()` ;
  le bloc SFEC (QR, N° de certification, signature, date) s'affiche alors sur
  `/invoices/releve/print?invoice={id}`. Les règles des § 14 et § 18 restent inchangées.
  *(Remplacé le 25/12/2026 par le bouton « Générer la facture », voir § 20.)*

Tests de non-régression : `tests/Feature/FlexibleBillingTest.php`.

## 18. Total avant remise dans la requête SFEC (24/12/2026)

Constat de la recette : la page de vérification officielle affichait un « Total HT »
déjà net des remises (219 000), suivi de « Total Remises » 73 500 et d'un net à payer
de 219 000. L'addition ne se lisait pas.

| Champ de la facture | Valeur transmise | Exemple |
|---|---|---|
| `subtotal` (« Total HT ») | total **avant** toute remise | 292 500 |
| `total_line_discount_amount` (« Total Remises ») | remises de ligne, prise en charge comprise | 73 500 |
| `discount_amount` (« Escompte ») | remise négociée | 0 |
| `total_amount` (« Total TTC ») et `amount_due` (« Net à payer ») | après remises, TVA comprise | 219 000 |

`subtotal − total_line_discount_amount − discount_amount + TVA = amount_due`

- Seul le `subtotal` de l'en-tête change. Celui des lignes reste « remise déjà
  déduite », comme le demande la spécification. La TVA et le montant exonéré restent
  calculés après remise.
- L'exemple de la spécification donne un `subtotal` d'en-tête déjà net des remises de
  ligne ; l'API du sandbox accepte aussi le total brut (vérifié le 24/12/2026).
  Ce point complète `doc/inspection/audit-sfec-remise-globale.md`.
- Les factures déjà certifiées ne changent pas.

## 19. Paiement différé du ticket modérateur et suivi sur la facture assureur (25/12/2026)

Constat : au moment de la création d'une prestation (`/visits/create`), le patient
ne règle pas toujours son ticket modérateur immédiatement. La prestation doit
pouvoir être validée et facturée sans attendre l'encaissement, tout en rendant
visible l'état du règlement sur la facture remise à l'assureur.

- **Choix explicite dans « Encaissement »** : « Encaisser maintenant » (montant reçu
  + mode de paiement) ou « Paiement différé (à encaisser plus tard) ». Le mode différé
  impose `payment_amount = 0` et émet la facture de visite en `envoyee` /
  `a_credit`, sans aucun `Payment` ; un montant non nul est refusé. Le message de
  confirmation indique le ticket modérateur restant dû. Le bouton « Enregistrer sans
  facturer » reste inchangé (aucune facture).
- **Aucun blocage de facturation assureur** : comme dans
  `StatementService::options()`, l'absence de règlement du ticket modérateur ne
  bloque ni l'inclusion dans la facture périodique, ni sa certification SFEC.
- **Suivi détaillé sur la facture assureur** (`VisitReportService::row()` et
  `totals()`) : pour chaque prestation, le ticket dû (part patient de la facture de
  visite), le montant encaissé (`payments` avec `payer = patient`, ou à défaut
  `visites.patient_paid` pour les données historiques), le reste et le statut
  `payee` (« TICKET PAYÉ »), `partiel` (« PARTIEL »), `impaye` (« IMPAYÉ ») ou
  `sans_objet` ; lorsque le ticket est payé, la date et le mode du dernier
  règlement sont affichés. Un récapitulatif par entreprise et un total général
  (dû / encaissé / reste, nombre de payés, partiels et impayés) figurent en bas
  du document et sur l'écran `/invoices/releve`.
- **Mise à jour sans recertification** : un encaissement tardif est enregistré
  depuis la fiche de la facture de visite (`PaymentRecorder`) ; la facture assureur
  déjà certifiée affiche alors « TICKET PAYÉ » sans que son numéro, son total ni
  sa certification SFEC soient modifiés. Aucun calcul du § 14 n'est touché.

Tests de non-régression : `tests/Feature/UiLotTwoTest.php` et
`tests/Feature/FlexibleBillingTest.php`.

## 20. Relevé : génération puis certification explicite (25/12/2026)

Constat de la recette : sur `/invoices/releve`, des prestations affichées
« Non facturée » déclenchaient le message « Aucune prestation de services à
facturer pour ces critères : elles sont toutes déjà facturées ou sans facture
individuelle » dès qu'elles n'avaient pas encore de facture de visite
individuelle. La génération refusait donc de transformer ces prestations en
facture, et l'unique bouton « Générer et certifier la facture » certifiait SFEC
dans la foulée sans étape de vérification.

- **Prestations sans facture individuelle** : le bouton **Générer la facture**
  (`VisitReportController::generate()`) retient désormais toutes les prestations
  non facturées (`billed_by` null), avec ou sans facture de visite. Chaque
  prestation sans facture individuelle en reçoit une au passage
  (`VisitInvoiceService::createFromVisit()`, même règle que l'assistant
  historique `StatementService::create()`), avant le regroupement dans la
  facture périodique via `StatementService::createPeriodic()`. Le tout reste
  atomique (transaction) et les garde-fous `lockedVisitInvoices()` empêchent
  tout double comptage. Si toutes les prestations affichées sont déjà facturées,
  un message court le dit (« rien à générer »).
- **Certification SFEC explicite** : la génération crée la facture périodique
  au statut `envoyee` **sans la certifier**, puis ouvre sa fiche
  (`/invoices/{id}`) qui propose le bouton **Certifier SFEC** existant
  (`invoices.certify`). Même parcours que l'assistant de facture périodique
  (`StatementController::store()`), qui redirige lui aussi vers la fiche. Le
  bloc SFEC sur `/invoices/releve/print?invoice={id}` et les règles des § 14 et
  § 18 sont inchangés ; seule la certification devient une action distincte,
  vérifiable avant envoi (une facture certifiée ne se corrige plus).
- Le relevé reste en lecture seule (`index`, `print`) : aucune écriture hors
  clic sur « Générer la facture ».
- Le message d'erreur historique « elles sont toutes déjà facturées ou sans
  facture individuelle » disparaît ; il est remplacé par un message guidant
  (voir § 22) qui distingue les prestations certifiées SFEC de celles dont la
  facture attend sa certification.

Tests de non-régression : `tests/Feature/FlexibleBillingTest.php`
(`test_generating_insurer_invoice_creates_a_numbered_invoice_certifiable_from_its_page`,
`test_generating_invoice_creates_missing_individual_invoices`).

## 21. Champs clients facultatifs : entreprises liées à un assureur (25/12/2026)

Constat de la recette : le laboratoire n'a pas de contact direct avec les
entreprises liées à un assureur — exiger leur téléphone, e-mail ou NIU à la
création bloquait l'enregistrement de ces fiches et des prestations assurées.

- Le réglage d'origine n'exige plus que le **nom** (`ClientFields::DEFAULTS`
  vide pour particulier, entreprise et assureur). NIU, RCCM, e-mail et
  téléphone restent **proposés** dans tous les formulaires mais facultatifs.
- Les fenêtres rapides affichent tous les champs du type ; le preset
  « Appliquer les exigences SFEC » reste disponible, avec un avertissement.
- La certification n'est pas contournée : la facture périodique d'une
  entreprise assurée est adressée à l'assureur (pas besoin du NIU de
  l'entreprise) ; une facture adressée directement à un client incomplet
  reste refusée avec le message existant. `SfecRecipient::REQUIRED`
  (l'exigence de l'API) est inchangé.

Détails et procédure de déploiement (rétablir le réglage d'origine après mise
en ligne) : `doc/champs-clients-configurables.md` § 15. Tests :
`tests/Feature/ClientFieldsTest.php`,
`tests/Feature/FlexibleBillingTest.php`
(`test_insured_company_without_contact_details_bills_and_certifies_through_insurer`).

## 22. Relevé : certification visible et fin des impasses (25/12/2026)

Constat de la recette : sur `/invoices/releve`, le bouton « Générer la
facture » tombait en impasse (« toutes déjà facturées ») sans dire où en
était la certification, et la page n'était pas dans le menu par défaut.

- **Certification visible** : chaque ligne du relevé porte désormais les
  clés `billed_by_id`, `billed_by_certified` et `visit_invoice_certified`
  (`VisitReportService::row()`). La colonne « Facture » affiche le numéro
  (cliquable, vers la fiche) avec un badge <strong>Certifiée SFEC</strong>
  (vert) ou <strong>À certifier</strong> (ambre) ; les totaux comptent les
  prestations facturées, certifiées, à certifier et non facturées
  (`totals()` : `billed_count`, `certified_count`, `uncertified_count`,
  `unbilled_count`).
- **Génération sans impasse** : le filtre reste « prestations non portées par
  une facture active » (`billed_by === null`) — re-générer une prestation
  déjà portée créerait un double comptage. Quand rien n'est à générer, le
  message (`VisitReportController::nothingToBillMessage()`) guide selon
  l'état réel : rien d'affiché (élargir les filtres), tout facturé dont une
  partie attend sa certification (certifier depuis la fiche, ou annuler la
  facture pour reprendre les prestations — `periodicInclusion` ignore déjà
  les factures annulées), ou tout facturé et certifié (rien à faire).
- **Menu** : la page devient l'entrée par défaut « Prestations de services »
  du groupe Facturation (`PageCatalog::pages()['invoices.report.index']`,
  `default => true`) ; l'entrée « Factures » ne se surligne plus dessus
  (`except` mis à jour). Les menus déjà personnalisés (sandbox/production)
  doivent l'ajouter depuis « Apparence et menu ».

Aucun calcul du § 14 n'est touché ; l'aperçu imprimable reste en lecture
seule. Tests : `tests/Feature/FlexibleBillingTest.php` (badges et messages).
