# Audit — Connecteur SFEC : certification des factures avec remise

**Date :** 25/11/2026
**Périmètre :** `app/Services/SfecService.php` (`buildPayload()`), certification `POST /api/v1/invoices`
**Référentiel :** `doc/openapi.yaml` (SFEC ERP Invoice API v1.0.0)
**Cas analysés :** `doc/tests factures/` (F-4M-2026-000013) + factures déjà certifiées en sandbox
**Mode :** audit initial **lecture seule** (aucun `POST`, aucune modification de compte).
Les constats « côté SFEC » proviennent de `GET /api/v1/invoices/{numero}` sur le sandbox (données réellement stockées).
**Suivi :** les correctifs ont été implémentés le même jour — voir §10 « Statut des correctifs » et `doc/progress/sfec-remise-globale.md`.

---

## 1. Résumé exécutif

Le connecteur **certifie sans erreur** mais envoie des **montants de ligne faux** dès qu'il y a une remise :

1. **`items[].net_amount` est envoyé en HT alors que la spec exige du TTC** (remise + taxe incluses). C'est l'erreur la plus nette et la plus systématique.
2. **`items[].subtotal` est envoyé avant remise de ligne**, alors que la spec exige le HT **après** remise de ligne.
3. **`items[].amount_after_discount` n'est jamais envoyé** (champ pourtant « fortement recommandé », défaut serveur = 0).
4. **La remise globale n'est répercutée que sur la TVA**, pas sur les montants HT/TTC des lignes :
   - la somme des `items[].total_amount` vaut **390 000** alors que `total_amount` de la facture vaut **354 000** (écart = 36 000 = la remise globale) ;
   - chaque ligne annonce `tax_rate = "18"` mais son `tax_amount` correspond à ~16,07 % de son HT.
5. **`amount_due` est envoyé à 0** pour une facture déjà payée : le document officiel SFEC affiche donc **« Net à payer 0 »** au lieu de 354 000.
6. Deux champs envoyés **n'existent pas dans le schéma** (`discount_type`, `taxpayer_niu`) : SFEC les ignore silencieusement.
7. Cas annexe mais réel : une **facture-relevé** (`is_statement`) a été certifiée avec **45 496** alors que la facture vaut **35 156**.

Conséquence : les PDF restent « à peu près » lisibles parce que SFEC affiche les totaux d'en-tête, mais **les données fiscales stockées (`items_json`, `amount_due`) sont incohérentes** et exploitables par un contrôleur ou un export.

---

## 2. Méthode

- Lecture de `SfecService::buildPayload()` et reconstruction du payload réel de `F-4M-2026-000013` via réflexion (sans envoi).
- Comparaison champ par champ avec `CertifyInvoiceRequest` / `CertifyInvoiceItem` (`doc/openapi.yaml`, lignes 933-1302).
- Contrôle des données **réellement enregistrées** chez SFEC via des `GET` (lecture seule) sur le sandbox.
- Contrôle croisé de deux autres factures certifiées : `F-4M-2026-000012` (remise de ligne) et `F-4M-2026-000010` (relevé assurance).

---

## 3. Ce que dit la spec (champs qui nous concernent)

| Champ | Spec SFEC | Remarque |
|---|---|---|
| `subtotal` (facture) | « Montant hors taxe total » | HT avant remise globale |
| `discount_amount` | « Remise globale appliquée » | niveau facture |
| `total_line_discount_amount` | « Total des remises ligne à ligne » | somme des remises de ligne |
| `total_tax_amount` | « Total global des taxes » | |
| `total_amount` | « Montant global TTC » | |
| `amount_due` (POST) | « Montant total à payer » (exemple = `total_amount`) | le GET le décrit comme « restant dû » → ambiguïté, cf. §6 |
| `items[].subtotal` | **« Montant HT de l'article, remise ligne déjà déduite »** | donc HT **après** remise de ligne |
| `items[].discount_amount` | « Remise appliquée sur cet article » | remise de ligne uniquement |
| `items[].amount_after_discount` | « Montant HT après remise » — **optionnel mais fortement recommandé** (défaut 0) | |
| `items[].net_amount` | **« Montant TTC de la ligne, remise et taxe incluses »** | donc TTC |
| `items[].total_amount` | « Montant TTC de la ligne » | = `net_amount` |
| `items[].tax_amount` | « Montant de taxe pour cet article » | doit correspondre au taux appliqué |
| `discount_type` | **absent du schéma de requête** | SFEC le jette |
| `taxpayer_niu` | **absent du schéma** | le vendeur est déterminé par la clé API |

Invariants implicites (vérifiés sur l'exemple officiel de la doc) :

```
Σ items.subtotal            = subtotal
Σ items.discount_amount     = total_line_discount_amount
Σ items.tax_amount          = total_tax_amount
Σ items.net_amount          = total_amount
Σ items.total_amount        = total_amount
total_amount                = subtotal − discount_amount + total_tax_amount
                              + additional_cent_tax + electronic_stamp_duty
```

L'exemple officiel (lignes 234-281) le confirme : `3320 + 7960 = 11280` (subtotal), `1000 + 1000 = 2000` (remises ligne), `3917,6 + 9392,8 = 13310,4` (TTC total).

---

## 4. Cas test F-4M-2026-000013 (remise globale)

### 4.1 Données locales

| Champ | Valeur |
|---|---|
| `subtotal` | 336 000 |
| `discount_type` / `discount_value` | `montant` / 36 000 |
| `discount_amount` | 36 000 |
| `tax_rate` / `tax_amount` | 18 % / 54 000 |
| `total` | 354 000 |
| `paid_amount` | 354 000 |

Lignes (aucune remise de ligne) :

| Désignation | Qté | PU HT | HT ligne |
|---|---:|---:|---:|
| Sérologie hépatite C | 2 | 18 000 | 36 000 |
| Dénombrement E. coli | 3 | 20 000 | 60 000 |
| Scanner (TDM) | 3 | 80 000 | 240 000 |
| **Total** | | | **336 000** |

Calcul métier correct : `336 000 − 36 000 = 300 000` HT ; `300 000 × 18 % = 54 000` TVA ; `354 000` TTC.

### 4.2 Payload réellement construit par le connecteur

```json
{
  "subtotal": 336000,
  "discount_amount": 36000,
  "total_tax_amount": 54000,
  "total_amount": 354000,
  "amount_due": 0,
  "items": [
    { "subtotal": 36000,  "discount_amount": 0, "net_amount": 36000,  "tax_rate": "18", "tax_amount": 5785.71,  "total_amount": 41785.71 },
    { "subtotal": 60000,  "discount_amount": 0, "net_amount": 60000,  "tax_rate": "18", "tax_amount": 9642.86,  "total_amount": 69642.86 },
    { "subtotal": 240000, "discount_amount": 0, "net_amount": 240000, "tax_rate": "18", "tax_amount": 38571.43, "total_amount": 278571.43 }
  ]
}
```

### 4.3 Ce que SFEC a réellement stocké (GET, lecture seule)

```json
{
  "total_ht": "336000",
  "overall_discount": "36000",
  "tva": "54000",
  "total_ttc": "354000",
  "amount_due": "0",
  "total_line_discount_amount": "0",
  "items_json": [
    { "designation": "Sérologie hépatite C", "subtotal": 36000,  "net_amount": 36000,  "tax_rate": "18", "tax_amount": 5785.71,  "total_amount": 41785.71 },
    { "designation": "Dénombrement E. coli", "subtotal": 60000,  "net_amount": 60000,  "tax_rate": "18", "tax_amount": 9642.86,  "total_amount": 69642.86 },
    { "designation": "Scanner (TDM)",        "subtotal": 240000, "net_amount": 240000, "tax_rate": "18", "tax_amount": 38571.43, "total_amount": 278571.43 }
  ]
}
```

Constats sur les données stockées :

- `Σ items_json.total_amount = 390 000` ≠ `total_ttc = 354 000` (**écart 36 000 = remise globale**).
- `Σ items_json.net_amount = 336 000` alors que le TTC attendu est 354 000.
- Ligne 1 : `tax_rate = 18` mais `5785,71 / 36 000 = 16,07 %`.
- `amount_after_discount` **absent** de chaque ligne.
- `amount_due = 0` → le PDF officiel affiche **« Net à payer 0 »**.

### 4.4 Ce que le payload devrait contenir (remise globale répartie)

Répartition de la remise globale au prorata du HT (dernière ligne = reste pour éviter les écarts d'arrondi) :

| Ligne | HT | Quote-part remise | HT après remise | TVA 18 % | TTC |
|---|---:|---:|---:|---:|---:|
| 1 | 36 000 | 3 857,14 | 32 142,86 | 5 785,71 | 37 928,57 |
| 2 | 60 000 | 6 428,57 | 53 571,43 | 9 642,86 | 63 214,29 |
| 3 | 240 000 | 25 714,29 | 214 285,71 | 38 571,43 | 252 857,14 |
| **Σ** | **336 000** | **36 000** | **300 000** | **54 000** | **354 000** |

Payload cible par ligne :

```json
{
  "subtotal": 36000,
  "discount_amount": 0,
  "amount_after_discount": 32142.86,
  "tax_rate": "18",
  "tax_amount": 5785.71,
  "net_amount": 37928.57,
  "total_amount": 37928.57
}
```

Tous les invariants du §3 sont alors respectés, y compris `Σ net_amount = total_amount = 354 000`.

---

## 5. Anomalies constatées

### P1 — Données fausses envoyées à SFEC

| # | Constat | Preuve | Impact |
|---|---|---|---|
| **P1.1** | `items[].net_amount` = HT au lieu de TTC | F-13 : 36 000 au lieu de 37 928,57 ; F-12 : 500 au lieu de 590 | Champ fiscal faux dans `items_json` |
| **P1.2** | `items[].subtotal` = HT **brut** au lieu du HT **après remise de ligne** | F-12 : `subtotal` stockés 5 500 + 7 500 = 13 000, alors que `total_ht` = 3 000 (les nets sont 500 + 2 500) | Somme des lignes incohérente avec l'en-tête |
| **P1.3** | `items[].amount_after_discount` jamais envoyé | Absent des `items_json` SFEC | Défaut serveur = 0 ; tri déterministe des lignes et affichage « après remise » potentiellement faux |
| **P1.4** | Remise globale répartie sur la **TVA** mais pas sur les montants HT/TTC des lignes | F-13 : `Σ total_amount` = 390 000 vs `total_ttc` = 354 000 ; `tax_amount` ligne ≠ 18 % du HT ligne | Document certifié incohérent ; risque de redressement / rejet d'export |
| **P1.5** | `amount_due` = `total − paid_amount` → 0 pour une facture payée | F-13 : `amount_due = 0`, PDF officiel « Net à payer 0 » | La spec POST dit « montant total à payer » (exemple = `total_amount`) ; le document fiscal affiche 0 |

### P2 — Conformité / robustesse

| # | Constat | Détail |
|---|---|---|
| **P2.1** | `discount_type` envoyé alors qu'il n'existe pas dans `CertifyInvoiceItem` | SFEC l'ignore (absent des `items_json`). Le schéma de **réponse** utilise `reduction_type`, pas la requête. Champ à supprimer. |
| **P2.2** | `taxpayer_niu` envoyé alors qu'il n'existe pas dans `CertifyInvoiceRequest` | Ignoré. Le vendeur est déterminé par la clé API. **En sandbox, le vendeur enregistré est `PHARMACIE JULYD` (NIU `P210000000099417`), pas `CENTRE 4M` (NIU `P000000000000001`)** → factures certifiées au nom d'un autre contribuable. À corriger côté compte avant production. |
| **P2.3** | `payment_method` forcé à `cash` quand il n'y a aucun paiement | `$lastPayment->method ?? 'especes'`. La spec dit le champ **optionnel** : mieux vaut `null` que « espèces ». |
| **P2.4** | TVA 5 % envoyée dans `total_tax_r_amount` | La spec décrit `total_tax_r_amount` comme « Total des **retenues fiscales** ». Le mapping 5 % → R est non documenté et sémantiquement douteux. À confirmer avec SFEC (le GET expose `total_tax5` et `additional_tax5`). |
| **P2.5** | Aucun garde-fou de longueur / format | `notes` (max 500), `recipient_email` (max 50 + format email), `recipient_name` (max 100), `recipient_rccm` (max 20), `recipient_address` (max 250), `recipient_niu` (max 20). Un dépassement provoque un `400 INVALID_LENGTH` / `INVALID_FORMAT`. |
| **P2.6** | Contraintes d'article plus laxistes que SFEC | L'app autorise `quantity ≥ 0,01` et `unit_price ≥ 0` ; SFEC exige `minimum: 1` pour les deux → une ligne gratuite ou une quantité fractionnaire est refusée à la certification. |
| **P2.7** | `recipient_name` : fallback incomplet | `$client->name ?? $this->cleanString($invoice->walk_in_name) ?? 'Client de passage'` : si `client->name` vaut `''`, la chaîne vide est envoyée (pas de `??`). |
| **P2.8** | Erreurs de validation mal restituées | `formatError()` ne comprend pas le format `ValidationIssue` (`{field, code, message}`) et ignore `warnings` (non bloquants mais utiles). |
| **P2.9** | Pas d'idempotence / reprise | En cas de timeout après un POST réussi côté SFEC, la facture n'est pas marquée certifiée en local ; un retry renvoie `409`. |

### P3 — Cas annexe : relevés / assurances

| # | Constat | Preuve |
|---|---|---|
| **P3.1** | `is_statement` non géré : le connecteur recalcule `subtotal − discount` au lieu d'utiliser `invoice.total` | **F-4M-2026-000010** (relevé) : `subtotal = 51 700`, `discount = 6 204`, `insurance_covered = 41 360`, `total = 35 156`. Payload envoyé : `total_amount = 45 496`, `amount_due = 45 496`. SFEC a stocké **45 496** → montant certifié faux de 10 340. |
| **P3.2** | Le bouton « Certifier SFEC » est affiché aussi pour les relevés | `resources/views/invoices/show.blade.php` (ligne 274) n'exclut que `brouillon`/`annulee`. |
| **P3.3** | Le connecteur ne réutilise pas les totaux persistés | Il recalcule `subtotal`, `tax_amount`, `total` ; toute divergence avec `Invoice::recalculate()` (relevés, arrondis) se propage dans la certification. |

---

## 6. Point ambigu à trancher avec SFEC

**`amount_due` = total à payer ou restant dû ?**

- Schéma POST : « Montant total à payer », exemple = `total_amount`.
- Schéma GET : « Montant restant dû ».

Le connecteur a choisi « restant dû » (`total − paid_amount`), ce qui produit « Net à payer 0 » sur une facture soldée. Pour un document fiscal, on attend généralement le montant facturé (354 000), les règlements étant hors certification. **Recommandation :** envoyer `amount_due = total_amount` (ou demander confirmation à SFEC), et ne pas déduire `paid_amount`.

**Décision (25/11/2026) :** `amount_due = total_amount` (net à payer). Le connecteur n'envoie plus `total − paid_amount`, conformément au libellé du schéma POST (« Montant total à payer »).

---

## 7. Corrections recommandées (non appliquées)

### 7.1 Algorithme de `buildPayload()`

```
pour chaque ligne :
    ht_ligne      = round(quantity × unit_price, 2)
    remise_ligne  = round(discount_amount, 2)
    ht_apres_ligne = round(ht_ligne − remise_ligne, 2)      // ← item.subtotal
    item.subtotal = ht_apres_ligne
    item.discount_amount = remise_ligne

subtotal = Σ ht_apres_ligne
remise_globale = round(invoice.discount_amount, 2)

// répartir la remise globale au prorata du HT, dernière ligne = reste
pour chaque ligne :
    quote_part = round(remise_globale × ht_apres_ligne / subtotal, 2)   // dernière = reste
    item.amount_after_discount = ht_apres_ligne − quote_part

// TVA par ligne sur le HT après toutes remises, dernière ligne = reste
pour chaque ligne :
    item.tax_amount = round(item.amount_after_discount × taux / 100, 2) // dernière = reste
    item.net_amount   = item.amount_after_discount + item.tax_amount   // ← TTC
    item.total_amount = item.net_amount

// en-tête
total_tax_amount = Σ item.tax_amount
total_amount     = subtotal − remise_globale + total_tax_amount
                   + additional_cent_tax + electronic_stamp_duty
amount_due       = total_amount            // à confirmer (§6)
```

### 7.2 Assertions à ajouter avant le POST

```php
Σ item.subtotal            === subtotal
Σ item.discount_amount     === total_line_discount_amount
Σ item.amount_after_discount === subtotal − discount_amount
Σ item.tax_amount          === total_tax_amount
Σ item.net_amount          === total_amount
Σ item.total_amount        === total_amount
total_amount               === subtotal − discount_amount + total_tax_amount
```

Et vérifier que `total_amount` correspond bien au `invoice.total` persisté (ou utiliser directement les champs persistés, notamment pour les relevés).

### 7.3 Nettoyage / durcissement

- Supprimer `discount_type` et `taxpayer_niu` du payload (non reconnus).
- `payment_method` : `null` si aucun paiement.
- Tronquer/valider `notes` (500), `recipient_email` (50 + format), `recipient_name` (100), `recipient_rccm` (20), `recipient_address` (250).
- Refuser en amont (`quantity < 1`, `unit_price < 1`) ou bloquer la certification avec un message clair.
- Gérer explicitement les relevés (`is_statement`) ou interdire leur certification.
- Améliorer `formatError()` pour parser `ValidationIssue` et journaliser `warnings`.
- Prévoir une reprise sur timeout (GET de contrôle avant de considérer l'échec).

---

## 8. Preuves — payloads et réponses

### 8.1 F-4M-2026-000013 — payload actuel (extrait)

```json
{
  "invoice_id": "F-4M-2026-000013",
  "invoice_type": "salesInvoice",
  "recipient_type": "individual",
  "recipient_name": "Luyeye Marie",
  "subtotal": 336000,
  "total_tax_t_amount": 54000,
  "total_tax_r_amount": 0,
  "total_exempt_amount": 0,
  "total_tax_amount": 54000,
  "discount_amount": 36000,
  "total_line_discount_amount": 0,
  "total_amount": 354000,
  "amount_due": 0,
  "currency": "XAF",
  "payment_method": "cash",
  "items": [
    { "designation": "Sérologie hépatite C", "subtotal": 36000,  "discount_amount": 0, "net_amount": 36000,  "tax_rate": "18", "tax_amount": 5785.71,  "total_amount": 41785.71 },
    { "designation": "Dénombrement E. coli", "subtotal": 60000,  "discount_amount": 0, "net_amount": 60000,  "tax_rate": "18", "tax_amount": 9642.86,  "total_amount": 69642.86 },
    { "designation": "Scanner (TDM)",        "subtotal": 240000, "discount_amount": 0, "net_amount": 240000, "tax_rate": "18", "tax_amount": 38571.43, "total_amount": 278571.43 }
  ]
}
```

### 8.2 F-4M-2026-000012 — remise de ligne (preuve P1.2)

Payload local :

| Ligne | `subtotal` envoyé | `discount_amount` | `net_amount` envoyé | Attendu (`subtotal` après remise) | Attendu (`net_amount` TTC) |
|---|---:|---:|---:|---:|---:|
| ALAT (TGP) | 5 500 | 5 000 | 500 | **500** | **590** |
| INR | 7 500 | 5 000 | 2 500 | **2 500** | **2 950** |

Stocké chez SFEC : `total_ht = 3 000` (correct) mais `Σ items_json.subtotal = 13 000` (faux).

### 8.3 F-4M-2026-000010 — relevé (preuve P3.1)

| Champ local | Valeur |
|---|---:|
| `subtotal` | 51 700 |
| `discount_amount` | 6 204 |
| `insurance_covered` | 41 360 |
| `total` | **35 156** |

Payload envoyé / stocké SFEC : `total_amount = 45 496`, `amount_due = 45 496` → **écart de 10 340** avec le total réel.

---

## 9. Conclusion

Le connecteur n'est pas cassé au sens « SFEC refuse la facture » : les trois factures ont été certifiées (`201`). Le problème est **la qualité des données transmises**, concentrée sur les lignes :

- **remise de ligne** → `subtotal` et `net_amount` faux ;
- **remise globale** → répartie uniquement sur la TVA, jamais sur `amount_after_discount` / `net_amount`, d'où des totaux de lignes qui ne bouclent pas avec l'en-tête ;
- **`amount_due`** → 0 sur une facture payée, donc « Net à payer 0 » sur le document officiel.

Le correctif prioritaire est de **répartir la remise globale au prorata sur les lignes**, de renseigner `amount_after_discount`, de calculer la TVA sur ce HT net, puis de dériver `net_amount`/`total_amount` en TTC — et d'ajouter les assertions de cohérence avant l'appel. Le point `amount_due` et le mapping TVA 5 % → `total_tax_r_amount` restent à confirmer avec le support SFEC.

---

## 10. Statut des correctifs (25/11/2026)

Implémentation dans `app/Services/SfecService.php` (`buildPayload()`), sans aucun `POST` vers SFEC.
Journal détaillé : `doc/progress/sfec-remise-globale.md`. Tests : `tests/Feature/SfecPayloadTest.php`.

| Constat | Statut | Ce qui a changé |
|---|---|---|
| P1.1 `net_amount` HT | **Corrigé** | `net_amount = amount_after_discount + tax_amount` (TTC) |
| P1.2 `subtotal` brut | **Corrigé** | `subtotal = quantity × unit_price − remise de ligne` |
| P1.3 `amount_after_discount` absent | **Corrigé** | Envoyé pour chaque ligne (HT après remise de ligne et quote-part de remise globale) |
| P1.4 remise globale non répartie | **Corrigé** | Répartition au prorata du HT, dernière ligne = reste ; TVA de ligne calculée sur le HT net |
| P1.5 `amount_due = total − payé` | **Corrigé** | `amount_due = total_amount` (décision métier validée) |
| P2.1 `discount_type` | **Corrigé** | Retiré du payload |
| P2.2 `taxpayer_niu` | **Corrigé** | Retiré du payload ; vendeur déterminé par la clé API |
| P2.3 `payment_method` forcé à `cash` | **Corrigé** | `null` quand aucun paiement |
| P2.4 TVA 5 % → `total_tax_r_amount` | **Non modifié** | Comportement conservé, à confirmer avec SFEC |
| P2.5 longueurs / formats | **Corrigé** | Troncature `notes` 500, `recipient_name` 100, `rccm` 20, `address` 250, `invoice_subject` 100 ; email invalide ou > 50 → `null` |
| P2.6 contraintes article | **Corrigé** | Rejet explicite si `quantity < 1` ou `unit_price < 1` |
| P2.7 fallback `recipient_name` | **Corrigé** | Chaîne vide remplacée par « Client de passage » |
| P2.8 erreurs `ValidationIssue` | **Corrigé** | `formatError()` parse `{field, code, message}` et les `warnings` ; `warnings` de succès journalisés |
| P2.9 idempotence | **Corrigé** | Sur `409`, `GET /api/v1/invoices/{numero}` puis reprise de la certification existante |
| P3.1 relevé mal calculé | **Corrigé** | Base de ligne = `invoice_items.insurance_part` (part assureur), `quantity = 1` ; total = `invoice.total` (F-10 : 35 156 au lieu de 45 496) |
| P3.2 bouton affiché pour les relevés | **Sans objet** | Les relevés sont désormais correctement certifiables : le bouton reste affiché |
| P3.3 non-réutilisation des totaux persistés | **Partiellement corrigé** | Les montants sont recalculés de façon déterministe et vérifiés par tests ; la source reste `Invoice::recalculate()` |

En complément, `assertPayloadConsistency()` bloque désormais l'envoi si les sommes de lignes ne bouclent pas avec l'en-tête (seuil 0,01), ce qui évite qu'une régression future reparte silencieusement chez SFEC.

### Vérification sans envoi

| Facture | `subtotal` | `discount` | TVA | `total_amount` | `amount_due` | Σ `items.total_amount` |
|---|---:|---:|---:|---:|---:|---:|
| F-4M-2026-000013 (remise globale) | 336 000 | 36 000 | 54 000 | 354 000 | 354 000 | 354 000 |
| F-4M-2026-000012 (remise de ligne) | 3 000 | 0 | 540 | 3 540 | 3 540 | 3 540 |
| F-4M-2026-000010 (relevé) | 41 360 | 6 204 | 0 | 35 156 | 35 156 | 35 156 |

Suite de tests complète : **80 tests / 387 assertions, 0 échec**.

### Reste à faire côté exploitation (hors code)

1. Confirmer avec SFEC le sens de `amount_due` et le mapping TVA 5 % → `total_tax_r_amount`.
2. Corriger le compte sandbox : la clé utilisée est rattachée à `PHARMACIE JULYD` (`P210000000099417`) et non à `CENTRE 4M` (`P000000000000001`).
3. Les factures déjà certifiées avec les anciens montants (F-13, F-12, F-10 en sandbox) ne sont pas corrigées : elles devront être annulées/remplacées si le sandbox doit servir de référence.
