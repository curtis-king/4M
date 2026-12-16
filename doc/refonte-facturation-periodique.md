# Refonte de la facturation — factures de visite et factures périodiques

> Statut : **cadrage fonctionnel et technique — aucun code implémenté**
> Date : 16 décembre 2026
> Branche : `feature/visites-par-assure`
> Objet : documenter la cible proposée pour remplacer le modèle actuel
> « facture directe / facture mensuelle d’assurance » par un modèle à deux
> niveaux : **une facture numérotée par visite**, puis des **factures
> périodiques** regroupant ces factures individuelles.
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
  les lignes d’examens, les remises, le total, la part assurance éventuelle et le
  ticket patient. Elle est numérotée et imprimable.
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
| `app/Services/SfecService.php` | Branche `is_statement` à revoir : faut-il certifier les factures de visite, les factures périodiques, ou les deux ? |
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

### Phase 5 — Nettoyage et retrait de l’ancien parcours
- Retirer ou rediriger l’ancien assistant mensuel.
- Mettre à jour la documentation utilisateur et les tests historiques.
- Vérifier les performances et les indexes de recherche par période/client.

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
   facture périodique, ou les deux ? À vérifier avec la contrainte SFEC et le
   besoin comptable.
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
- **Impact** : modèle de données, `StatementService`, `VisitInvoiceService`,
  paiements, exports comptables, SFEC, impressions et vues.
- **Méthode** : ne pas tout casser d’un coup ; figer les décisions du § 10 puis
  avancer par phases avec tests et commits atomiques.
