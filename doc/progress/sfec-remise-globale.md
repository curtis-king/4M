# Progression — Correctifs connecteur SFEC (remise globale)

**Référence audit :** `doc/inspection/audit-sfec-remise-globale.md`
**Décision métier validée :** `amount_due` = **net à payer = `total_amount`**, jamais `total − paid_amount`.

## État

- [x] 1. Réécrire `SfecService::buildPayload()`
  - [x] `items[].subtotal` = HT **après remise de ligne**
  - [x] `items[].amount_after_discount` = HT après remise de ligne **et** quote-part de remise globale
  - [x] `items[].net_amount` / `total_amount` = **TTC**
  - [x] répartition de la remise globale au prorata du HT (dernière ligne = reste)
  - [x] TVA par ligne calculée sur le HT après toutes remises
  - [x] `amount_due` = `total_amount`
- [x] 2. Nettoyage payload
  - [x] retirer `discount_type` (hors schéma)
  - [x] retirer `taxpayer_niu` (hors schéma)
  - [x] `payment_method` = `null` si aucun paiement
  - [x] troncature / validation des champs optionnels (notes 500, email 50 + format, nom 100, rccm 20, adresse 250)
  - [x] `invoice_subject` (max 100)
  - [x] garde-fous `quantity >= 1`, `unit_price >= 1`
- [x] 3. Robustesse
  - [x] meilleure restitution des erreurs `ValidationIssue` + `warnings`
  - [x] reprise idempotente sur `409` (GET de contrôle)
  - [x] garde de cohérence arithmétique avant l'envoi (`assertPayloadConsistency()`)
- [x] 4. Relevés (`is_statement`)
  - [x] certification sur la **part assureur** (`insurance_part`), pas le prix complet
  - [x] total certifié = `invoice.total` (part assureur − remise négociée)
- [x] 5. Tests
  - [x] remise globale
  - [x] remise de ligne
  - [x] `amount_due` = total même si payée
  - [x] champs hors schéma absents
  - [x] relevé sur part assureur
  - [x] troncature / paiement absent / TVA 5 % / exonéré / erreurs de validation
- [x] 6. Exécution de la suite de tests : **80/80 OK**
- [x] 7. Mise à jour du rapport d'audit (statut des points)

## Journal

### 2026-11-25 — Démarrage
- Décision `amount_due` confirmée par l'utilisateur.
- Aucun `POST` SFEC n'a été effectué : les tests unitaires couvrent le payload.

### 2026-11-25 — Réécriture de `buildPayload()`
- `app/Services/SfecService.php` :
  - nouvelle répartition `allocate()` (prorata + reste sur la dernière ligne positive) ;
  - remise globale répercutée sur `amount_after_discount`, `net_amount`, `total_amount` ;
  - `items[].subtotal` calculé après remise de ligne ;
  - `net_amount` = `amount_after_discount + tax_amount` (TTC) ;
  - `amount_due = total_amount` ;
  - suppression de `discount_type` et `taxpayer_niu` ;
  - `payment_method` à `null` sans paiement ;
  - troncature des champs optionnels + rejet des emails invalides ;
  - garde-fous quantité / prix unitaire ;
  - `invoice_subject` ajouté (max 100).
- `app/Services/SfecService.php` : reprise idempotente sur `409` via
  `GET /api/v1/invoices/{numero}` (`fetchCertifiedInvoice()`).
- `app/Services/SfecService.php` : `formatError()` parse désormais
  `ValidationIssue {field, code, message}` et les `warnings`.
- `app/Services/SfecService.php` : `assertPayloadConsistency()` vérifie avant
  l'envoi que `Σ items.subtotal`, `Σ items.amount_after_discount`,
  `Σ items.tax_amount` et `Σ items.net_amount` bouclent avec l'en-tête
  (`subtotal`, `subtotal − remise`, `total_tax_amount`, `total_amount`) ;
  toute divergence > 0,01 lève une `SfecException`.

### 2026-11-25 — Relevés d'assurance
- Les relevés restent certifiables (tests existants `CollectiveVisitSmokeTest`).
- Pour un relevé, la base de ligne est `invoice_items.insurance_part`
  (part assureur), `quantity = 1`, `unit_price = insurance_part`.
- Vérifié sur `F-4M-2026-000010` : `subtotal = 41 360`, `discount = 6 204`,
  `total = 35 156` = `invoice.total` (avant correctif : 45 496).

### 2026-11-25 — Payload vérifié (sans envoi)

`F-4M-2026-000013` (remise globale 36 000) :

| Niveau | subtotal | remise | TVA | TTC |
|---|---:|---:|---:|---:|
| En-tête | 336 000 | 36 000 | 54 000 | 354 000 |
| Σ lignes | 336 000 | 0 | 54 000 | 354 000 |

`amount_due = 354 000` (auparavant 0).
Ligne 1 : `subtotal 36 000`, `amount_after_discount 32 142,86`,
`tax_amount 5 785,71`, `net_amount 37 928,57` (TTC).

`F-4M-2026-000012` (remise de ligne) :
`ALAT (TGP)` → `subtotal 500` (auparavant 5 500), `net_amount 590` (auparavant 500).

### 2026-11-25 — Tests
- Nouveau fichier `tests/Feature/SfecPayloadTest.php` (10 tests, 61 assertions).
- Suite complète : **80 tests, 387 assertions, 0 échec** (dont 11 tests dédiés au payload SFEC).
- Deux tests existants (`GlobalDiscountTest`, `CollectiveVisitSmokeTest`) ne
  fournissaient pas `payment_status`, désormais requis par le contrôleur :
  ajout de `payment_status => a_credit` dans leurs payloads (alignement de test,
  sans impact applicatif).

### 2026-11-25 — Clôture
- `doc/inspection/audit-sfec-remise-globale.md` : ajout du §10 « Statut des
  correctifs » (P1/P2/P3 point par point) et de la décision `amount_due`.
- `app/Services/SfecService.php` formaté avec Pint (style Laravel).
- Dernière exécution : `php artisan test` → **80/80**.

## Points laissés en l'état (à confirmer avec SFEC)

1. **TVA 5 % → `total_tax_r_amount`** : comportement conservé. La spec décrit
   `total_tax_r_amount` comme « retenues fiscales », mais le GET expose
   `total_tax5`. À valider sur une facture 5 % avant production.
2. **Identité vendeur en sandbox** : la clé sandbox est rattachée à
   `PHARMACIE JULYD` (NIU `P210000000099417`), pas à `CENTRE 4M`. Le payload
   n'envoie plus `taxpayer_niu` (hors schéma) : le vendeur est déterminé par la
   clé API. À corriger côté compte SFEC avant production.
3. **`amount_due`** : décision appliquée (`= total_amount`). La spec GET parle de
   « restant dû » ; le document officiel affichera désormais le net à payer.

### 2026-12-22 — Unicité de la numérotation des factures

- `app/Services/InvoiceNumberGenerator.php` + table `invoice_sequences` :
  numéros `F-4M-YYYY-NNNNNN-HHMM-XXXX`, séquence persistante non réutilisée.
- `app/Services/SfecService.php` : sur `409`, la facture SFEC récupérée est
  comparée à la facture locale avant reprise idempotente ; un conflit de numéro
  avec une autre facture lève une `SfecException` sans certifier localement.
- Tests : `tests/Feature/InvoiceNumberGeneratorTest.php`,
  `tests/Feature/SfecCertifyConflictTest.php`.
- Suite complète : `php artisan test` → **219/219**.

## Fichiers modifiés

- `app/Services/SfecService.php`
- `app/Http/Controllers/InvoiceController.php` (commentaire + chargement)
- `resources/views/invoices/show.blade.php` (libellé du message)
- `tests/Feature/SfecPayloadTest.php` (nouveau)
- `tests/Feature/GlobalDiscountTest.php` (payload de test)
- `tests/Feature/CollectiveVisitSmokeTest.php` (payload de test)
- `doc/inspection/audit-sfec-remise-globale.md` (§10 statut des correctifs)
- `doc/progress/sfec-remise-globale.md` (ce journal)
