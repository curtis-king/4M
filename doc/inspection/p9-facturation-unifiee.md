# P9 — Facturation unifiée : prestations et factures

> **Statut : ✅ IMPLÉMENTÉE ET VÉRIFIÉE (2026-12-10).**
>
> Décisions validées avec l'utilisateur :
> 1. **Client sans contrat** : bouton « Facturer » qui génère directement la facture en brouillon, sans formulaire intermédiaire.
> 2. **Client assuré** : on conserve la facture mensuelle groupée.
> 3. **Création manuelle** : conservée pour les cas sans prestation (client de passage, produit, devis converti).
> 4. **Liste des prestations** : montant, statut de facturation, facture liée et action « Facturer » directement dans la ligne.
> 5. **Navigation** : une seule entrée « Facturation » avec deux onglets « Prestations » et « Factures » (option B).
>
> Choix complémentaires :
> 6. **TVA** : 0 % pour conserver le montant de la prestation.
> 7. **Date de facture** : date de la prestation, échéance à +30 jours.
> 8. **Onglet par défaut** : « Prestations » (file d'attente de facturation).
> 9. **Lien secondaire** : « Créer et ajuster » conservé en action discrète vers le formulaire prérempli P7.

## 1. Contexte

Aujourd'hui, `/visits` (prestations) et `/invoices` (factures) sont deux modules séparés qui se chevauchent visuellement et fonctionnellement :

- une prestation contient déjà un client, des lignes, des quantités, des prix, des remises et un total ;
- une facture contient les mêmes informations, plus la numérotation légale, les paiements, la certification SFEC et l'export Sage ;
- pour un client sans contrat, il faut créer la prestation **puis** créer la facture, ce qui donne l'impression d'un double process.

Le correctif **P7** a déjà prérempli le formulaire de facture depuis une prestation, mais il faut encore ouvrir le formulaire et l'enregistrer. **P9** supprime cette étape pour les clients sans contrat.

### Pourquoi ne pas fusionner les tables

La fusion complète des modèles `visites` et `invoices` est déconseillée :

- une **facture mensuelle regroupe plusieurs prestations** (relation N → 1) ;
- une facture peut exister **sans prestation** (client de passage, produit, devis converti) ;
- une prestation peut exister **sans facture** (planifiée, annulée, en attente) ;
- les champs médicaux (résultats, conformité, contrôle alimentaire, agents) et comptables (SFEC, paiements, Sage) n'ont pas le même cycle de vie.

La proposition unifie donc **le processus et l'interface**, pas les données.

### État actuel des données (2026-12-10)

| Indicateur | Valeur |
|---|---|
| Prestations | 23 |
| Prestations facturées | 7 |
| Prestations réalisées à facturer | 16 |
| Prestations sans contrat | 9 |
| Prestations avec contrat | 14 |
| Factures | 35 |
| Factures liées à une prestation | 2 |
| Factures sans prestation | 33 |
| Factures mensuelles | 1 |

Les 33 factures sans prestation sont majoritairement historiques (imports, seed, clients de passage). Le flux cible doit rendre la prestation **point d'entrée principal** de la facturation.

## 2. Comportement cible

### 2.1 Fiche prestation (`/visits/{id}`)

| Cas | Action affichée | Comportement |
|---|---|---|
| Réalisée, non facturée, **sans contrat** | **« Facturer »** (bouton POST) + lien discret « Créer et ajuster » | Génère immédiatement une facture **brouillon** liée à la prestation, puis redirige vers la facture avec un message de succès. Le lien secondaire ouvre le formulaire prérempli P7 pour ajuster avant enregistrement. |
| Réalisée, non facturée, **avec contrat** | « Facturer dans une facture mensuelle » | Ouvre l'assistant mensuel préchargé (assureur, société, mois, prestation cochée) — comportement P7 conservé. |
| Déjà facturée | Bandeau « Déjà facturée dans la facture N°… » | Lien vers la facture concernée (mensuelle ou directe). |
| Brouillon / planifiée / annulée | Aucune action de facturation | La facturation n'est possible qu'au statut `realisee`. |

### 2.2 Liste des prestations (`/visits`)

La liste devient une **file d'attente de facturation**. Colonnes proposées :

| Date | Entreprise | Agent / Assuré | Montant | Statut facturation | Facture | Actions |
|---|---|---|---|---|---|---|
| 24/12/2026 | AIRTEL CONGO | … | 106 500 FCFA | **À facturer** | — | Voir · Modifier · **Facturer** |
| 15/12/2026 | M. MBEMBA Pierre | … | 39 000 FCFA | **Facturée** | F-4M-2026-000012 | Voir · Voir la facture |

- **Montant** : `visites.total`.
- **Statut facturation** : `À facturer` (réalisée, non facturée) / `Facturée` (lien `source_visit_id` existant) / `—` (brouillon, planifiée, annulée).
- **Facture** : numéro cliquable de la facture liée.
- **Action « Facturer »** : uniquement pour les prestations réalisées, non facturées et **sans contrat**. Un POST direct, avec protection contre le double clic.
- Filtre supplémentaire : `facturation = a_facturer | facturee`.

### 2.3 Facture générée depuis une prestation

| Champ | Valeur proposée |
|---|---|
| `client_id` | Client de la prestation |
| `agent_id` | Agent de la prestation (si renseigné) |
| `date` | Date de la prestation (`visit_date`) |
| `due_date` | Date de la prestation + 30 jours |
| `status` | `brouillon` |
| `payment_status` | `a_credit` |
| `currency` | `XAF` |
| `tax_rate` | **0 %** (décision validée) |
| `recipient_type` | `business` |
| `invoice_type` | `standard` |
| `notes` | « Facture générée depuis la prestation du JJ/MM/AAAA. » |

Lignes : une ligne par `visit_exams`, avec `source_visit_id`, `service_id`, `description`, `quantity`, `unit_price`, `discount_type`, `discount_value`, `item_type = service`, `type = analyse`.

La facture est recalculée via `Invoice::recalculate()` puis redirigée en affichage. Elle reste **modifiable** tant qu'elle est en brouillon (édition standard).

### 2.4 Facture mensuelle d'assurance

Inchangée : sélection assureur → société → mois → prestations → génération groupée. Les prestations avec contrat ne passent **pas** par la facturation directe.

### 2.5 Création manuelle de facture

Inchangée et accessible depuis l'onglet « Factures ». Elle reste nécessaire pour :

- les clients de passage (`walk_in_name`) ;
- les produits et prestations hors visite ;
- la conversion d'un devis.

### 2.6 Navigation (option B)

Une seule entrée de menu **« Facturation »**, avec deux onglets :

```text
Facturation
├── Prestations   → /visits
└── Factures      → /invoices
```

- L'entrée est active pour `visits.*` et `invoices.*`.
- L'onglet par défaut est **« Prestations »** (file d'attente de facturation).
- Chaque onglet est affiché selon les permissions :
  - `view visits` → onglet Prestations ;
  - `view invoices` → onglet Factures.
- Les routes, contrôleurs et permissions existants sont conservés.
- « Devis » et « Paiements » restent des entrées séparées.

## 3. Détails techniques

### 3.1 Route

```php
Route::post('/visits/{visit}/invoice', [VisitInvoiceController::class, 'store'])
    ->name('visits.invoice')
    ->middleware(['permission:view visits', 'permission:create invoice']);
```

### 3.2 Service dédié

Créer `app/Services/VisitInvoiceService.php` :

```php
public function createFromVisit(Visit $visit): Invoice
```

Responsabilités :

- vérifier l'éligibilité : `status = realisee`, non facturée, **sans contrat d'assurance**, au moins une ligne d'examen ;
- ouvrir une transaction et verrouiller la prestation (`lockForUpdate`) pour éviter la double facturation ;
- créer l'en-tête de facture ;
- créer une ligne par examen avec `source_visit_id` ;
- recalculer la facture ;
- retourner la facture.

Le service est utilisable par le contrôleur, les tests et, plus tard, par une éventuelle génération automatique.

### 3.3 Contrôleur

Créer `app/Http/Controllers/VisitInvoiceController.php` (ou ajouter `invoice()` à `VisitController`, mais un contrôleur dédié garde `VisitController` lisible) :

- `store(Visit $visit)` appelle le service ;
- en cas de prestation non éligible → `back()->with('error', ...)` ;
- en cas de succès → `redirect()->route('invoices.show', $invoice)->with('success', ...)`.

### 3.4 Liste des prestations

- `VisitController@index` : charger `statementItems.invoice`, ajouter le filtre `facturation`.
- `resources/views/visits/index.blade.php` :
  - colonnes Montant / Statut facturation / Facture ;
  - bouton `Facturer` dans un formulaire POST avec `@csrf` ;
  - confirmation ou non selon le choix UX (probablement pas de confirmation pour une action réversible en brouillon).

### 3.5 Fiche prestation

- `resources/views/visits/show.blade.php` :
  - remplacer le lien « Créer une facture » (P7) par un formulaire POST « Facturer » pour les prestations sans contrat ;
  - ajouter un lien secondaire discret « Créer et ajuster » vers `invoices.create?client_id=…&visit_id=…` (formulaire prérempli P7) ;
  - conserver le lien mensuel pour les prestations avec contrat.

### 3.6 Navigation et onglets

- `resources/views/layouts/navigation.blade.php` : remplacer les entrées « Factures » et « Prestations de services » par une entrée « Facturation ».
- Créer un partial `resources/views/components/billing-tabs.blade.php` (ou `layouts/partials/billing-tabs.blade.php`) affiché en haut de `/visits` et `/invoices`.
- L'onglet actif est déterminé par `request()->routeIs('visits.*')` / `request()->routeIs('invoices.*')`.

### 3.7 Tests

Créer `tests/Feature/VisitDirectInvoiceTest.php` :

- prestation sans contrat → POST crée une facture brouillon, lignes liées, total identique à la prestation, prestation facturée ;
- double POST → deuxième refusé, aucune facture en double ;
- prestation avec contrat → POST refusé (la facture mensuelle reste le seul flux) ;
- prestation sans ligne → refusé ;
- prestation non réalisée → refusé ;
- permissions : un utilisateur sans `create invoice` ne peut pas facturer ;
- liste des prestations : montant, statut, lien facture et bouton visibles.

## 4. Impacts et risques

| Risque | Mitigation |
|---|---|
| Facture générée sans ajustement possible | Elle est en **brouillon** et reste modifiable via l'édition standard. |
| Double facturation (double clic, réseau) | Transaction + `lockForUpdate` + vérification `isBilled()` dans le service. |
| Prestation facturée puis facture supprimée | La suppression de la facture supprime les lignes liées ; la prestation redevient facturable. |
| TVA appliquée par erreur | `tax_rate = 0` par défaut pour conserver le montant de la prestation (voir question ouverte). |
| Permissions | La route exige `view visits` + `create invoice` ; les onglets sont filtrés par permission. |
| Perte du formulaire P7 | Le formulaire prérempli reste techniquement disponible, mais le bouton principal devient la génération directe. |

## 5. Implémentation réalisée

### Fichiers créés

- `app/Services/VisitInvoiceService.php` : génération transactionnelle de la facture brouillon (verrou `lockForUpdate`, contrôles d'éligibilité, une ligne par examen avec `source_visit_id`, recalcul).
- `app/Http/Controllers/VisitInvoiceController.php` : action `store`, redirection vers la facture ou retour à la prestation avec message d'erreur.
- `resources/views/components/billing-tabs.blade.php` : onglets « Prestations » / « Factures » filtrés par permission.
- `tests/Feature/VisitDirectInvoiceTest.php` : 7 tests dédiés.

### Fichiers modifiés

- `routes/web.php` : `POST visits/{visit}/invoice` (`visits.invoice`, permissions `view visits` + `create invoice`).
- `app/Models/Visit.php` : `isBilled()` utilise la relation déjà chargée lorsqu'elle existe (évite une requête supplémentaire dans les listes).
- `app/Http/Controllers/VisitController.php` : chargement de `statementItems.invoice`, filtre `billing`, messages « déjà facturée » neutralisés (mensuel ou direct).
- `resources/views/visits/index.blade.php` : colonnes Montant (si permission financière), Facturation, Facture, filtre « À facturer / Facturées », boutons « Facturer » et « Facturer en mensuel », onglets.
- `resources/views/visits/show.blade.php` : bouton POST « Facturer » + lien secondaire « Créer et ajuster » pour les prestations sans contrat.
- `resources/views/invoices/index.blade.php` : onglets de facturation.
- `resources/views/layouts/navigation.blade.php` : entrée unique « Facturation » (Prestations par défaut).

### Détails de comportement

- La facture générée est en **brouillon**, avec `tax_rate = 0`, `payment_status = a_credit`, `recipient_type` repris du client (repli sur `business` / `individual` selon le type).
- Date = `visit_date`, échéance = +30 jours.
- Les remises de ligne et la remise globale de la prestation sont reportées à l'identique ; le total de la facture égale celui de la prestation.
- La prestation devient immédiatement « Facturée » via `source_visit_id` ; un second appel est refusé.
- Les prestations avec contrat ne proposent que la facture mensuelle.

## 5 bis. Vérifications effectuées

1. Prestation réelle n° 27 (AIRTEL, sans contrat, 84 000 XAF, 3 lignes) → facture brouillon `F-4M-2026-000013`, date 09/12/2026, échéance 08/01/2027, 3 lignes liées, prestation marquée facturée, second appel refusé. Vérification en transaction, annulée ensuite.
2. Test automatisé équivalent sur une prestation de 15 000 XAF → total identique, `source_visit_id` sur chaque ligne.
3. Double soumission → une seule facture, message d'erreur.
4. Prestation avec contrat, prestation sans ligne, prestation non réalisée → refus avec message.
5. Utilisateur sans `create invoice` → HTTP 403.
6. `/visits` → montant, statut, numéro de facture cliquable et bouton « Facturer » vérifiés par test.
7. `php artisan test` : **87 tests / 428 assertions, tous verts**.
8. `php artisan view:cache` : tous les templates Blade compilent.

## 6. Hors périmètre

- Fusion des tables `visites` / `invoices`.
- Facturation automatique à la création de la prestation (pas de facture sans action utilisateur).
- Refonte des résultats d'examen ou du contrôle alimentaire.
- Suppression du module Factures.
- Modification du flux de facture mensuelle.

## 7. Décisions complémentaires (validées le 2026-12-10)

1. **TVA** : `tax_rate = 0` pour conserver exactement le montant de la prestation.
2. **Date de facture** : date de la prestation (`visit_date`), échéance à +30 jours.
3. **Onglet par défaut** de l'entrée « Facturation » : **« Prestations »**, pour mettre en avant la file d'attente « À facturer ».
4. **Action secondaire** : lien discret **« Créer et ajuster »** conservé vers le formulaire prérempli P7, en plus du bouton principal « Facturer ».
