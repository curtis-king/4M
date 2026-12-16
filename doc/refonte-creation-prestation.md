# Refonte de l’écran « Nouvelle prestation » (`/visits/create`)

> Statut : **remarque documentée — à traiter après**
> Date : 16 décembre 2026
> Écran concerné : `GET /visits/create` et, par symétrie, `GET /visits/{visit}/edit`
> Références : `resources/views/visits/create.blade.php` (560 lignes),
> `resources/views/visits/edit.blade.php` (567 lignes),
> `app/Http/Controllers/VisitController.php`

---

## 1. Constat

L’écran de création d’une prestation est fonctionnel mais **surchargé**. Il demande
plusieurs fois la même information, expose des champs utiles seulement après analyse,
et sépare mal les concepts métier. Le formulaire d’édition est aujourd’hui une copie
presque à l’identique du formulaire de création : toute simplification doit être
pensée pour les deux écrans.

---

## 2. Champs redondants

| Champ / contrôle | Emplacement | Verdict | Explication |
|---|---|---|---|
| `beneficiary_name` (« Employé non référentiel ») | En-tête | 🔁 À fusionner | Troisième façon de désigner une personne après les cases « Agents / Employés » et le champ caché `agent_id`. Le libellé est du jargon. |
| Colonne « Désignation / ticket * » + pastille du service | Ligne d’examen | 🔁 À fusionner | `onServiceChange()` recopie déjà `service.name` dans `description` ; le nom est donc affiché/saisi deux fois. Les deux colonnes s’appellent presque pareil. |
| Boutons « Service du catalogue / Désignation libre » | Chaque ligne | 🔁 À supprimer | Le sélecteur de service propose déjà « — Personnalisé (sans service) » qui appelle `clearService()` → `setRowMode(i, 'libre')`. Deux mécanismes pour un seul basculement. |
| Case « Contrôle alimentaire » + filtre « Contrôle alimentaire » + bloc conditionnel | En-tête de section | 🔁 À fusionner | Trois contrôles pilotent le même état (`isAlimentaire` / `catFilter`). |
| Remise globale (`visits.discount_value`) + remise par ligne (`exam_items.*.discount_value`) | Totaux + chaque ligne | 🔁 À trancher | Deux niveaux de remise, avec des règles différentes (`normalizeDiscount` force le type global à `pourcentage` ou `aucun` ; la ligne force `discount_type=pourcentage`). |
| `agent_id` + `agent_ids[]` + `beneficiary_name` | En-tête / validation | 🔁 À nettoyer | Le formulaire n’envoie que `agent_ids[]` ; `normalizeAgents()` dérive `agent_id` = premier agent coché. La validation accepte encore `agent_id` seul, sans usage UI. |
| `exam_items.*.result` | Validation | ❌ Mort | Validé dans `validateVisit()` mais absent de l’interface. |

---

## 3. Champs mal placés ou inutiles à la création

| Champ | Verdict | Pourquoi |
|---|---|---|
| « Résultat global » (`statut_resultat`) | ↔️ À déplacer | Inconnu au moment de créer/saisir une prestation ; sa place est sur l’écran de détail après analyse. |
| `resultat_valeur`, `unite_mesure`, `valeur_limite`, `est_conforme` par ligne | ↔️ À déplacer | Même raison : ce sont des résultats, pas des données de saisie de commande. Aujourd’hui affichés sous chaque ligne dès que `isAlimentaire` est coché. |
| « Montant reçu du patient » (`patient_paid`) | ↔️ À déplacer ou supprimer | Encaissement sans date, sans mode, sans reçu, sans lien avec `payments`. Validation `numeric|min:0` sans plafond (`max:patient_amount` absent). Sa place est une action « Encaisser » ou le module paiements. |
| « Date de prélèvement » | ↔️ À conditionner | Deuxième date, utile uniquement pour le contrôle alimentaire ; devrait être préremplie avec la date de prestation et rester dans le bloc alimentaire. |
| « Objet de la prestation » | ↔️ Secondaire | Souvent redondant avec la première ligne ou « Notes ». À replier dans un bloc « Options ». |
| Statuts « Annulée » / « Absent » | ❌ À retirer à la création | On ne crée pas une prestation déjà annulée ou absente. Garder « Planifiée » / « Réalisée » ; les autres statuts restent accessibles en modification. |
| Ligne d’examen vide initiale obligatoire | ❌ À corriger | Le formulaire démarre avec `$defaultExamRow` dont `description` est `required`. Pour planifier sans examen, il faut penser à cliquer sur ✕. |
| `produit_alimentaire` marqué `*` | ⚠️ Incohérent | Marqué obligatoire dans l’UI mais déclaré `nullable` dans `validateVisit()`. |

---

## 4. Problèmes d’ergonomie (hors champs)

- **Grille de 7 blocs sur 3 colonnes** : le bloc « Agents » (recherche + cases + compteur) est beaucoup plus haut que les autres, la rangée est déséquilibrée.
- **Deux vocabulaires visuels** (bleu médical / vert alimentaire) sans hiérarchie claire.
- **Erreurs en bas de page** : `$errors->any()` est rendu sous les totaux, très loin des champs concernés ; pas de résumé en haut ni d’erreur inline.
- **Tableau de 7 colonnes** avec `overflow-visible` : casse sur mobile ; prévoir `overflow-x-auto` ou des cartes.
- **Totaux en bas à droite** : invisibles pendant la saisie des lignes ; prévoir un panneau récapitulatif sticky.
- **Duplication `create.blade.php` / `edit.blade.php`** : deux copies de ~560 lignes à maintenir.
- **Pas de lien « créer un client »** si le client est absent du référentiel.
- **Pas d’état de chargement** pendant `loadClientData()` (contrats/agents via `/invoices/api/client/{id}`) ; pas de retour visuel si l’appel échoue.
- **Sélecteur de service** : le mode « libre » et le mode « service » restent deux systèmes concurrents.

---

## 5. Proposition d’écran simplifié

```
┌ Nouvelle prestation ──────────────────────────────── [Créer] ┐
│ 1. Client & prise en charge                                  │
│    [Client / assuré 🔍]   [Contrat d'assurance]              │
│    [Date]                 [Statut : Planifiée | Réalisée]    │
│                                                              │
│ 2. Bénéficiaire (si société)                                 │
│    [🔍 Agent / employé]  [+ Nom libre]                       │
│    (chips des personnes sélectionnées)                       │
│                                                              │
│ 3. Prestations                                               │
│    [Toutes] [Analyses] [Alimentaire]                         │
│    ┌ Service ─────────────┬ Qté ┬ Prix ┬ Remise ┬ Net ┬ ✕ ┐ │
│    │ [🔍 service...]      │  1  │      │   0%   │     │   │ │
│    └──────────────────────┴─────┴──────┴────────┴─────┴───┘ │
│    [+ Ajouter une prestation]                                │
│                                                              │
│ 4. Contrôle alimentaire (repliable, si mode alimentaire)     │
│    [Produit*] [Lot] [Origine] [Date prélèvement] [Type]      │
│    (résultats déplacés vers l'écran de détail)               │
│                                                              │
│ 5. Options (repliable)                                       │
│    [Remise globale %] [Objet] [Notes]                        │
│                                                              │
│ ┌ Récapitulatif sticky ──────────────┐                       │
│ │ Sous-total / Remise / Total        │                       │
│ │ Part assurance / Ticket modérateur │                       │
│ └────────────────────────────────────┘                       │
└──────────────────────────────────────────────────────────────┘
```

Principes :

1. **Un seul champ par concept** : un sélecteur de bénéficiaire (agents + nom libre), un seul mode de désignation (le sélecteur de service), une seule remise.
2. **Les résultats ne sont pas à la création** : ils vont sur l’écran de détail, dans une section « Résultats ».
3. **L’alimentaire est un mode**, pas une case + un filtre + un bloc.
4. **Les options rares sont repliées** : objet, notes, remise globale, encaissement.
5. **Le récapitulatif et les actions restent visibles** (sticky).
6. **Les formulaires create/edit sont factorisés** dans un partial Blade commun.

---

## 6. Décisions à trancher avant implémentation

1. **`patient_paid`** : retiré de la création (module paiements) ou conservé dans un bloc « Encaissement » avec validation `max:patient_amount` ?
2. **Résultats alimentaires** : entièrement sur l’écran de détail, ou section « Résultats (optionnel) » repliée à la création ?
3. **Remise** : remise globale uniquement, ou remise par ligne uniquement ?
4. **Bénéficiaire** : un seul combobox « agent existant ou nom libre », ou deux champs distincts mieux libellés ?
5. **Statut par défaut** : « Réalisée » (saisie après coup) ou « Planifiée » ?

> À noter : le parcours « prestation groupée » réservé aux sociétés
> (voir `doc/prestations-par-assure.md`) remplace la saisie multi-employés dans un
> tableau unique par une **carte de saisie par employé**, chaque carte créant sa
> propre visite (une visite = un assuré). Les deux chantiers sont à coordonner :
> le formulaire de visite simple sert de base à la carte employé.

---

## 7. Tests attendus lors de l’implémentation

- Création sans assurance, avec assurance, multi-agents (ou multi-assurés), désignation libre, contrôle alimentaire, planification sans ligne.
- Validation des erreurs par champ (retour au formulaire avec messages ciblés).
- Non-régression sur `edit` et sur les montants recalculés.
- Rendu responsive (tableau ou cartes) sans débordement horizontal.
