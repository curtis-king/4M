# Prestation groupée par société et séparation par assuré — plan révisé

> Statut : **plan validé — implémenté et vérifié sur la branche `feature/visites-par-assure`**
> Date : 16 décembre 2026 (révision)
> Branche de travail : `feature/visites-par-assure` (créée depuis `main`)
> Documents liés : `doc/refonte-creation-prestation.md`, `doc/prestation-groupee-technique.md`, `doc/suivi-prestation-groupee.md`

---

## 1. Demande clarifiée

Le client parle d’une **prestation groupée réservée aux sociétés** : plusieurs
employés d’une même société peuvent être traités lors d’une même prise en charge
(par exemple un bilan annuel d’entreprise), mais **chaque employé doit avoir sa
propre zone de saisie** des prestations / examens dans l’écran.

Objectif :

- **distinguer facilement qui a pris quoi** dans une prestation groupée ;
- ne pas mélanger les examens de plusieurs employés dans un même tableau ;
- garder la commodité d’une saisie groupée pour la société.

Contraintes de terrain précisées par le client :

- les prestations sont **majoritairement saisies après coup** (parfois en temps
  réel, mais rarement) ;
- les employés d’une même société peuvent être consultés **à des intervalles de
  temps différents** (jours, semaines, parfois mois différents) ;
- par conséquent, l’unité de référence est **toujours : une visite = un assuré**.
  Une prestation groupée est un **lot de visites individuelles**, pas une visite
  partagée entre plusieurs employés.

---

## 2. Décision de modélisation

### Invariant retenu

> **1 `Visit` = 1 assuré** (un `agent_id` de la société, ou un `beneficiary_name`
> libre). Toutes ses lignes `visit_exams` lui appartiennent.

### Prestation groupée = lot de visites

- La saisie groupée est **réservée aux clients de type `entreprise`**.
- Un lot est identifié par `visites.collective_batch_id` (nullable, indexé,
  UUID/ULID généré côté serveur).
- Un écran unique « Prestation groupée » permet de saisir en une fois :
  - l’en-tête commun à la société : société, contrat d’assurance, date par défaut
    (et éventuellement un objet commun) ;
  - une **carte par employé**, avec sa propre zone de saisie : identité de
    l’employé (agent de la société ou nom libre), date de sa prestation, statut,
    tableau d’examens, contrôle alimentaire éventuel, totaux.
- À l’enregistrement, le serveur crée **N visites distinctes** (une par employé)
  dans une même transaction, partageant `collective_batch_id`.

### Répartition des données : commun au lot vs propre à l’employé

| Donnée | Niveau | Remarque |
|---|---|---|
| Société (`client_id`) | Lot | Toujours `entreprise` pour un lot groupé. |
| Contrat d’assurance | Lot (prérempli sur chaque visite) | Stocké sur chaque `visit` ; peut rester modifiable côté visite si besoin ultérieur. |
| Date par défaut | Lot (préremplissage) | Chaque carte a **sa propre `visit_date` éditable** ; le lot peut chevaucher deux mois. |
| Agent / nom libre | **Visite** | Un seul employé par visite ; identifiant requis (agent ou nom libre). |
| Date de prestation | **Visite** | Indispensable : pilote le relevé mensuel (`whereBetween('visit_date', ...)`) et reflète les consultations à intervalles différents. |
| Statut (`planifiee` / `realisee` / …) | **Visite** | Un employé peut être réalisé, un autre planifié. |
| Lignes d’examens (`exam_items`) | **Visite** | Une ligne ne peut appartenir qu’à un employé. |
| Contrôle alimentaire (produit, lot, origine, date de prélèvement, type, résultat) | **Visite** | Par échantillon/employé. |
| Remise, totaux, part assurance, ticket modérateur, `patient_paid` | **Visite** | Calculs par visite, cohérents avec la facturation. |
| `objet`, `notes` | **Visite** | Valeur par défaut issue du lot, modifiable par carte si utile. |
| `collective_batch_id` | **Visite** (lien de lot) | Sert à retrouver/regrouper les visites sœurs. |

> **Point d’attention calendrier/facturation** : comme chaque visite porte sa propre
> date, un lot dont les employés sont consultés à cheval sur deux mois se répartit
> naturellement dans les bons relevés mensuels. Il ne faut **pas** utiliser une date
> unique de lot pour la facturation.

### Pourquoi pas l’option A (une seule visite avec lignes taguées par agent)

Écartée : elle conserve des lignes d’examens rattachées à une visite multi-assurés,
ce qui contredit l’invariant « une visite = un assuré », complique la facturation
(un item par visite, verrou `isBilled()` / `whereDoesntHave('statementItems')`) et
laisse ambigus part assurance, remise, paiement patient et contrôle alimentaire.

### Pourquoi pas la table parente « dossier collectif » (option C)

Inutile à ce stade : `collective_batch_id` suffit pour regrouper les visites d’un
même lot, sans nouvelle table ni nouvelle navigation. À reconsidérer uniquement si
le client demande un dossier collectif autonome (référence propre, statut propre,
pièces jointes, facture dédiée).

---

## 3. Parcours utilisateur cible

### Visibilité

- **Client `entreprise`** : formulaire de visite simple (1 employé) **et** entrée
  « Prestation groupée » permettant d’ajouter plusieurs employés de la société.
  Le basculement simple/groupé ne s’affiche que pour les sociétés.
- **Client `particulier`** : formulaire de visite simple uniquement, aucun lot.
- Le serveur refuse un lot groupé pour un client qui n’est pas `entreprise`.

### Écran « Nouvelle prestation groupée » (société)

```
┌ Prestation groupée — [Société : Entreprise MOKO] ───────────────┐
│ En-tête du lot                                                    │
│   Société       : Entreprise MOKO (prérempli / modifiable)       │
│   Contrat       : CTR-2026-0003 — Assureur (80 %)                │
│   Date défaut   : 16/12/2026 (préremplit chaque carte)            │
│                                                                   │
│   Agents / employés de la prestation                              │
│                                                                   │
│ ┌ Employé 1 ───────────────────────────────────────────────────┐ │
│ │ [Agent 🔍 MOKO Jean (MOKO-001)]   [Date : 10/12/2026]        │ │
│ │ [Statut : Réalisée ▾]                                         │ │
│ │ Prestations : tableau d'examens propre à Jean                 │ │
│ │   [Service 🔍] [Qté] [Prix] [Remise] [Net] [✕]                │ │
│ │   [+ Ajouter une ligne]                                       │ │
│ │ Contrôle alimentaire (repliable) : propre à Jean              │ │
│ │ Sous-total / Assurance / Ticket modérateur : …                │ │
│ │ [Retirer cet agent/employé]                                         │ │
│ └───────────────────────────────────────────────────────────────┘ │
│ ┌ Employé 2 ───────────────────────────────────────────────────┐ │
│ │ [Agent 🔍 MOKO Alice (MOKO-002)]  [Date : 15/12/2026]        │ │
│ │ … même structure, zone d'examens séparée …                    │ │
│ └───────────────────────────────────────────────────────────────┘ │
│                                                                   │
│ Total du lot : …                                                  │
│ [Annuler]                          [Enregistrer la prestation groupée] │
└───────────────────────────────────────────────────────────────────┘
```

Règles d’interface :

- Chaque carte est **visuellement distincte** (bordure, en-tête au nom de l’employé
  et matricule) pour répondre à « qui a pris quoi ».
- Les lignes d’examens sont **par carte** : impossible d’ajouter une ligne à une
  autre carte par erreur sans changer de carte.
- La date est **par employé** (préremplie avec la date par défaut du lot) pour gérer
  les consultations espacées et les changements de mois.
- Les employés sont ajoutés depuis les agents de la société (recherche nom/matricule)
  ou par « Nom libre » si l’employé n’est pas au référentiel.
- Un même employé ne peut pas apparaître deux fois dans le même lot.
- Pas de ligne d’examen partagée entre deux employés (si le client a un cas de
  prélèvement groupé, il faudra une décision explicite — voir questions).
- L’écran réutilise les principes de la refonte UX
  (`doc/refonte-creation-prestation.md`) : une seule désignation, un seul mécanisme
  de remise, résultats sur l’écran de détail, récapitulatif lisible.

### Édition et consultation

- **Édition par visite** (une carte = une visite) : chaque employé garde son propre
  cycle de vie et sa date ; modifier la visite de Jean ne touche pas celle d’Alice.
- Les visites sœurs d’un même lot restent reliées par `collective_batch_id`
  (navigation possible « autres employés du même lot »).
- **Index / calendrier** : N lignes de visite (une par employé) ; option de les
  signaler par un badge « lot groupé » et/ou de les regrouper visuellement par
  `collective_batch_id`. Le tri et les filtres existants par date continuent de
  fonctionner par visite.
- **Écran de détail** : chaque visite affiche son unique assuré, ses examens et ses
  totaux ; l’assuré n’est plus une concaténation de plusieurs noms.

---

## 4. Impact technique

### Schéma

- Ajout sur `visites` :
  - `collective_batch_id` : `string(36)` nullable, indexé (`UUID` ou `ULID`).
  - (option, à confirmer) `visit_time` : `time` nullable si l’heure de consultation
    doit être distinguée à l’intérieur d’une même journée.
- **Aucune modification de `visit_exams`** : les lignes restent rattachées à
  `visit_id`.
- `visit_agents` est conservé pour l’historique ; pour toute nouvelle visite, le
  pivot est synchronisé avec l’unique agent (`visites.agent_id` reste canonique).

### Backend

- Nouveau parcours dédié :
  - `GET /visits/grouped/create` (formulaire groupé, clients `entreprise` + agents) ;
  - `POST /visits/grouped` (création du lot).
  - Le formulaire simple `visits.create/store` reste pour une visite unique
    (particulier ou entreprise avec un seul employé).
- Payload serveur proposé :

  ```php
  [
    'client_id' => 12,
    'insurance_contract_id' => 4,
    'default_date' => '2026-12-16',
    'assureds' => [
      [
        'agent_id' => 21, // ou beneficiary_name
        'visit_date' => '2026-12-10',
        'status' => 'realisee',
        'exam_items' => [...],
        'produit_alimentaire' => null,
        // champs alimentaires, remise, patient_paid, notes éventuels
      ],
      [
        'agent_id' => 22,
        'visit_date' => '2026-12-15',
        'status' => 'realisee',
        'exam_items' => [...],
      ],
    ],
  ]
  ```

- Validation :
  - client existant et de type `entreprise` pour un lot ;
  - contrat cohérent avec le client (même règle que `store`) ;
  - chaque entrée : un assuré identifiable (agent appartenant à la société ou nom
    libre), pas de doublon d’agent dans le lot, au moins une ligne d’examen ou
    selon règle retenue, date valide, statut autorisé ;
  - réutilisation de la normalisation des lignes d’examens et des remises.
- Service dédié (ex. `GroupedVisitService::create()`) exécuté dans une
  `DB::transaction` :
  1. génère un `collective_batch_id` ;
  2. pour chaque entrée : crée la `Visit` (avec `client_id`, `agent_id`,
     `insurance_contract_id`, `visit_date`, `status`, `collective_batch_id`, etc.) ;
  3. synchronise l’agent (`visit_agents` à une ligne + `agent_id`) ;
  4. crée les `visit_exams` ;
  5. appelle `recalculate()` sur chaque visite ;
  6. en cas d’erreur sur une entrée : rollback complet, aucun lot partiel.
- Réponse : redirection vers l’index ou le détail de la première visite, avec
  message « Lot de N prestations créé » (et lien vers les sœurs).

### Facturation et relevés

- Le relevé mensuel par assureur reste **une facture par assureur et par période**.
- Chaque visite du lot produit **son propre item** dans la facture, avec son
  `assured_name` (nom de l’employé) et ses montants : la distinction « qui a pris
  quoi » se retrouve dans le relevé.
- `StatementService::options()` : supprimer le cas spécial
  `agents_count > 1 → groupement entreprise` pour les nouvelles visites. Conserver
  un fallback pour les anciennes visites multi-agents si elles existent encore.
- `VisitInvoiceService::createFromVisit()` : fonctionne déjà par visite avec
  `visites.agent_id` ; avec un seul agent par visite, aucune ambiguïté.
- Une visite reste facturée en bloc (`whereDoesntHave('statementItems')`,
  `isBilled()`), ce qui est cohérent avec « une visite = un assuré ».

### Anciennes visites multi-agents

Elles ne peuvent pas être réparties automatiquement : les lignes d’examens ne
portent pas d’information d’attribution. Avant de coder, recenser la production :

```sql
SELECT COUNT(*) AS lots_multi_agents
FROM (
    SELECT visit_id
    FROM visit_agents
    GROUP BY visit_id
    HAVING COUNT(*) > 1
) t;
```

Options à trancher selon le résultat :

1. **Aucune** en production → rien à migrer (le seeder de démo en contient une,
   à adapter).
2. **Quelques-unes** → outil manuel « Éclater la prestation » : crée N visites
   (copie de l’en-tête) et laisse l’utilisateur répartir les lignes d’examens entre
   les employés, avec conservation de `visit_agents` en historique.
3. **Lecture seule** en attendant le traitement manuel : affichage « ancien format
   multi-agents », non éditable en lot.

Ne jamais supprimer les lignes de `visit_agents` historiques.

---

## 5. Questions restant à trancher avec le client

1. **Heure de consultation** : la date suffit-elle, ou faut-il une heure par
   employé (`visit_time`) pour distinguer des consultations le même jour ?
2. **Champs communs du lot** : le contrat d’assurance est-il toujours commun à tous
   les employés du lot ? (Prévu : oui, prérempli ; stocké sur chaque visite.)
   L’objet et les notes sont-ils communs par défaut avec surcharge par carte ?
3. **Contrôle alimentaire** : par employé (comme prévu) ou parfois un seul
   échantillon/produit partagé pour plusieurs employés ?
4. **Analyses partagées** : une même analyse peut-elle être commune à plusieurs
   employés, ou chaque ligne appartient-elle strictement à un employé ?
5. **Anciennes visites multi-agents en production** : combien, et faut-il un outil
   d’éclatement manuel ?
6. **Paiement patient** : par employé (déjà le cas au niveau visite) ou possibilité
   d’un encaissement global du lot ?
7. **Affichage du lot** : badge/regroupement visuel dans l’index/le calendrier, ou
   N lignes indépendantes ?
8. **Statut par défaut à la saisie rétrospective** : « Réalisée » ou « Planifiée » ?
9. **Date par défaut du lot** : aujourd’hui, ou choisie une seule fois à la
   création puis recopiée sur chaque carte ?

---

## 6. Plan d’implémentation (après validation des questions ci-dessus)

### Phase 0 — Vérifications préalables
- Exécuter la requête sur les visites multi-agents en production.
- Confirmer les réponses aux questions restantes (surtout heure, champs communs,
  analyses partagées).

### Phase 1 — Schéma et modèle
- Migration `visites.collective_batch_id` nullable + index (et `visit_time` si
  validé).
- Mettre à jour `Visit` (`fillable`, éventuels casts) ; relations `batchSiblings()`
  ou scope `where('collective_batch_id', ...)`.
- Ne pas toucher à `visit_exams`.

### Phase 2 — Service et validation
- Créer `GroupedVisitService` (transaction, génération du lot, création des visites,
  lignes, recalcul).
- Extraire la validation/normalisation commune avec `VisitController` pour éviter
  la duplication ; règles spécifiques au lot (client `entreprise`, doublons,
  appartenance des agents, contrat).
- Un lot est refusé pour un client `particulier`.

### Phase 3 — Écran groupé
- Routes `visits.grouped.create/store` + contrôleur dédié (ou méthodes dédiées).
- Vue avec en-tête société/contrat/date par défaut et cartes d’employés
  indépendantes (composant Blade/Alpine par carte, lignes `assureds[i][exam_items][j]`).
- Réutiliser les classes Tailwind déjà compilées ; ne pas lancer de build sur la
  branche (cf. `doc/guide-deploiement.md`).
- Ajouter l’entrée « Prestation groupée » uniquement pour les clients `entreprise`.
- Intégrer les principes de la refonte UX (désignation unique, remise unique,
  résultats sur l’écran de détail).

### Phase 4 — Vues de consultation et facturation
- Adapter `index` / `calendrier` / `show` (badge lot éventuel, plus de
  concaténation de noms pour les nouveaux lots).
- Simplifier `StatementService` pour les nouvelles visites ; garder le fallback
  multi-agents historique.
- Vérifier l’affichage des factures : un item par employé, regroupement par assuré
  déjà existant (`StatementAssuredGroupingTest`).

### Phase 5 — Ancien format (si nécessaire)
- Si des visites multi-agents existent en production : outil d’éclatement manuel
  ou conservation en lecture seule.
- Adapter les seeders (`VisitSeeder` ne doit plus créer de visite multi-agents pour
  le parcours courant, ou la marquer ancien format).

### Phase 6 — Tests
- Création groupée de 2 employés d’une société → 2 `Visit` distinctes, chacune avec
  1 agent, ses propres lignes d’examens et ses propres totaux.
- Dates différentes par employé (ex. 30/11 et 02/12) → chaque visite est comptée
  dans la bonne période de relevé.
- Un lot groupé refusé pour un client `particulier`.
- Validation : agent hors société, doublon d’agent, contrat incohérent, entrée
  invalide → rollback total (aucune visite créée).
- Employé au référentiel + employé en nom libre dans le même lot.
- Contrôle alimentaire par employé.
- Relevé mensuel : 2 items avec deux `assured_name` distincts.
- Facture directe sans assurance : `agent_id` correct sur chaque facture.
- Ancienne visite multi-agents : rendu/facturation conservés si option retenue.
- Remplacer/adapter `CollectiveVisitSmokeTest::test_store_with_multiple_agents()`
  (le contrat « une visite multi-agents » disparaît pour les nouvelles données).
- Non-régression : `php artisan test` complet (105 tests / 483 assertions au
  moment de la rédaction) et `pint --test`.

### Phase 7 — Documentation
- Mettre à jour ce document avec les décisions finales et le compte rendu.
- Signaler la refonte UX (`doc/refonte-creation-prestation.md`) comme liée.

---

## 7. Risques et garde-fous

- **Ne pas confondre lot et visite** : le lot n’est qu’une étiquette de
  regroupement (`collective_batch_id`) ; toute logique métier (prix, assurance,
  statut, facturation, date) reste au niveau de la visite.
- **Pas de date unique de lot pour la facturation** : chaque visite garde sa date
  propre, sinon un lot à cheval sur deux mois fausserait les relevés.
- **Transaction obligatoire** : un lot partiellement créé serait source d’incohérence.
- **Données historiques** : ne pas supprimer `visit_agents` ni modifier les visites
  multi-agents existantes sans décision explicite.
- **Build frontal** : rester sur les classes Tailwind existantes ; le build ne se
  commit que sur `main` après la fusion, pas sur cette branche.
- **Périmètre** : ne pas toucher aux fichiers non liés (suppression non indexée de
  `Mail_Prestataire_Clinique.docx`, `PENTEST_*`, archives, guide de déploiement en
  cours).

---

## 8. État actuel

- ✅ Branche `feature/visites-par-assure` créée depuis `main`.
- ✅ Analyse du modèle, du contrôleur, des services de facturation, des vues et des
  tests existants.
- ✅ Plan révisé après clarification du client : prestation groupée pour sociétés,
  une visite = un assuré, zones de saisie séparées par agent, dates par employé.
- ✅ Remarque UX documentée dans `doc/refonte-creation-prestation.md`.
- ✅ Implémentation v1 réalisée : migration `collective_batch_id`, routes et
  contrôleur groupés, vue `visits/grouped-create` (avec création inline d’un agent
  de la société et bouton d’ajout après la dernière carte), encart lot sur
  `visits.show`, bouton d’accès sur `visits.index`, tests `GroupedVisitTest`.
- ✅ Vérifications : `php artisan test` (125 tests, 591 assertions, 0 échec) ;
  lint ciblé des nouveaux fichiers conforme ; `migrate --pretend` validé.
- Détail technique : `doc/prestation-groupee-technique.md`.
- Suivi, écarts et limites : `doc/suivi-prestation-groupee.md`.
- ✅ 30/12/2026 — issue #2 : la visite **individuelle** n'accepte plus qu'un seul
  employé (choix unique dans `visits/create` et `visits/edit`, règle
  `agent_ids|max:1` dans `VisitController::validateVisit()`, message qui renvoie
  vers la visite de groupe). Lien « Plusieurs employés ? Passer en visite de
  groupe » qui préremplit la société (`visits.grouped.create?client_id=`). Un
  ancien brouillon à plusieurs employés n'en restaure que le premier. Aucune
  visite existante à plusieurs employés sur le sandbox au 30/12/2026.
  Tests : `VisitSingleEmployeeTest`, `CollectiveVisitSmokeTest` (adapté).
