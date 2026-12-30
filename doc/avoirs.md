# Avoirs (notes de crédit) certifiés SFEC

**Statut** : décisions Q1, Q3 et Q6 prises le 30/12/2026 ; Q2, Q4, Q5 et Q7 retenues par défaut et validées (« Vas y », 30/12/2026) ; implémentation terminée (lots A, B et C livrés sur le sandbox le 30/12/2026).
**Branche prévue** : `feature/avoirs` depuis `develop`, déploiement sandbox uniquement.

## 1. Contexte et objectif

Une facture **certifiée SFEC** ne peut plus être modifiée, supprimée ni annulée
(règle déjà en place). Quand elle contient une erreur (mauvais examen, mauvais
prix, mauvais destinataire, facture en double), la loi impose d'émettre un
**avoir** : un document qui annule tout ou partie de la facture d'origine, et
qui doit lui-même être **certifié SFEC**.

Aujourd'hui l'application ne sait pas émettre d'avoir
(`doc/refonte-facturation-periodique.md` § 12, point A4 ;
`doc/rapport-travaux-24-12-2026.md`). Objectif : créer un avoir depuis la liste
ou la fiche d'une facture, le certifier, et en tenir compte dans les soldes,
la caisse et les exports comptables.

### Ce que le système n'est pas

- Pas un remboursement automatique : l'avoir constate une dette envers le
  client ; le remboursement éventuel est un encaissement négatif saisi à part
  (voir Q3).
- Pas une modification de la facture d'origine : elle reste certifiée et
  imprimable à l'identique.

## 2. Exigences SFEC (d'après `doc/openapi.yaml`)

| Exigence | Source |
|---|---|
| `invoice_type = creditNote` (au lieu de `salesInvoice`) | schéma `CertifyInvoiceRequest` |
| `external_credit_note_number` (numéro de l'avoir chez nous) **requis** | idem, l. 957 et 1207 |
| `original_sfec_invoice_number` (numéro SFEC de la facture d'origine) **requis** | idem, l. 1215 |
| `reference_invoice_id` = **numéro** de la facture d'origine (pas un identifiant technique) | l. 519 |
| La facture d'origine doit être **certifiée** et ne pas être elle-même un avoir, sinon 400 | l. 300 |
| **Un seul avoir par facture** : un deuxième avoir sur la même facture est refusé (409) | l. 334 |
| Mêmes règles de destinataire que la facture (NIU, nom, etc.) | l. 957 |

Conséquence directe : comme SFEC n'accepte qu'**un avoir par facture**, un avoir
partiel « épuise » la facture. Il faut donc bien vérifier le montant avant de le
certifier.

## 3. Questions à trancher avec le client

| # | Question | Proposition par défaut |
|---|---|---|
| Q1 | Avoir **total** seulement, ou aussi **partiel** (certaines lignes / quantités) ? | ✅ **Décidé** : les deux ; total par défaut, partiel en décochant ou réduisant des lignes. |
| Q2 | Une facture **non certifiée** erronée : avoir ou simple annulation ? | Simple annulation / modification comme aujourd'hui ; l'avoir est réservé aux factures certifiées. |
| Q3 | Si le patient a déjà payé : rembourse-t-on (espèces, Mobile Money…) ou garde-t-on un crédit pour une prochaine visite ? | ✅ **Décidé** : au choix à chaque avoir, « Rembourser maintenant » (encaissement négatif daté, visible dans la caisse du jour) ou « Garder en crédit » (solde client créditeur). |
| Q4 | Facture de visite déjà reprise dans une **facture assureur** : faut-il faire un avoir sur la facture de visite, sur la facture assureur, ou les deux ? | Avoir sur le document qui contient l'erreur ; si c'est la part assureur, avoir sur la facture assureur. Pas de calcul automatique croisé en v1. |
| Q5 | Motif obligatoire ? Liste fixe ou texte libre ? | Liste (Erreur de prix, Examen non réalisé, Mauvais destinataire, Facture en double, Autre) + précision libre ; motif imprimé sur l'avoir. |
| Q6 | Qui peut créer et certifier un avoir ? | ✅ **Décidé** : nouvelle permission `create credit note`, donnée à l'administrateur et au comptable ; certification avec le droit de certification actuel. |
| Q7 | Numérotation | Série distincte `AV-4M-AAAA-NNNNNN`, sans trou, comme les factures. |

## 4. Modèle de données (proposé)

Un avoir est une **facture** de type particulier, pour réutiliser lignes,
calculs, impression, certification et exports :

- `invoices.document_type = 'credit_note'` (colonne existante) ;
- nouvelle colonne `invoices.credited_invoice_id` (facture d'origine, unique :
  un seul avoir par facture, comme SFEC) ;
- nouvelles colonnes `invoices.credit_reason` et `invoices.credit_reason_detail` ;
- montants **positifs** sur l'avoir (comme dans la requête SFEC) ; le signe est
  porté par le type de document dans les soldes et les exports ;
- lignes recopiées de la facture d'origine (quantité réduite ou ligne retirée
  pour un avoir partiel), mêmes taux, mêmes remises de prise en charge : l'avoir
  ne recalcule rien, il **reprend** les montants d'origine au prorata des
  quantités.

Effets sur la facture d'origine :

- avoir **total** : la facture d'origine passe à l'état « Annulée par avoir »
  (nouveau libellé, statut `annulee` + lien vers l'avoir) ; elle reste
  certifiée et réimprimable ;
- avoir **partiel** : la facture reste dans son statut, son reste à payer
  diminue du montant de l'avoir ;
- dans tous les cas, plus d'autre avoir possible sur cette facture.

## 5. Expérience utilisateur

- **Liste des factures** : dans le menu « Actions ▾ » d'une facture certifiée
  sans avoir, « Créer un avoir » (voir `doc/corrections-30-12-2026.md`, D7).
  Même entrée dans le menu de la fiche facture.
- **Écran « Nouvel avoir »** : rappel de la facture d'origine (numéro, numéro
  SFEC, client, total), choix Total / Partiel, lignes cochées avec quantités
  modifiables, motif, aperçu des montants, puis « Enregistrer l'avoir ». Un
  avertissement rappelle que SFEC n'accepte **qu'un avoir par facture**.
- **Fiche de l'avoir** : même présentation qu'une facture, titre « AVOIR »,
  lien vers la facture d'origine, bouton « Certifier SFEC ». Sur la fiche de la
  facture d'origine : bandeau « Avoir AV-… émis le … » et historique.
- **Impression** : titre « AVOIR », mention « Annule la facture n° … (SFEC …) »,
  motif, QR SFEC de l'avoir.
- **Liste des factures** : onglet « Avoirs » ; montants des avoirs affichés en
  négatif dans les totaux.

## 6. Effets sur les autres modules

- **Soldes clients et balance** (`BalanceStatementService`) : l'avoir diminue
  la dette du client.
- **Caisse du jour et encaissements** : un remboursement (Q3) apparaît en
  négatif.
- **Exports comptables Sage** (`AccountExportService`) : l'avoir est exporté en
  écriture inverse de la vente (à valider avec le comptable).
- **Tableau de bord** : chiffre d'affaires net des avoirs.
- **Facturation périodique** : une facture de visite totalement annulée par
  avoir n'est plus proposée dans « À facturer ».

## 7. Fichiers concernés (prévision)

Migration (3 colonnes), `Invoice` (type avoir, relations, règles),
`CreditNoteController` + vues `credit-notes/create`, `SfecService::buildPayload()`
(branche `creditNote`), `InvoiceNumberGenerator` (série AV), vues d'impression,
`BalanceStatementService`, `AccountExportService`, `PaymentController` (caisse),
permission `create credit note`, tests `CreditNoteTest`.

## 8. Tests prévus

- Avoir total sur une facture certifiée : montants identiques à la facture,
  facture d'origine « Annulée par avoir », reste à payer à 0.
- Avoir partiel : montants au prorata, reste à payer diminué.
- Refus : facture non certifiée, facture qui est déjà un avoir, deuxième avoir.
- Charge utile SFEC : `invoice_type=creditNote`, numéros requis présents, totaux
  cohérents (`assertPayloadConsistency`).
- Soldes, caisse (remboursement) et export Sage.
- Droits.

## 9. Plan d'implémentation (après validation et réponses au § 3)

| Lot | Contenu | Estimation |
|---|---|---|
| A | Modèle, migration, numérotation, création d'un avoir total ou partiel, fiche et impression. | 1,5 j |
| B | Certification SFEC `creditNote` (payload, contrôles, erreurs 400/404/409). | 1 j |
| C | Effets : soldes, caisse / remboursement, exports Sage, tableau de bord, « À facturer ». | 1,5 j |

Chaque lot : tests, commit, fusion dans `develop`, déploiement sandbox, mise à
jour du § 9 bis, compte rendu. La certification d'avoirs ne sera testée qu'avec
le SFEC de test du sandbox.

## 9 bis. Avancement

| Lot | État |
|---|---|
| A | ✅ Livré le 30/12/2026 : migration (`credited_invoice_id` unique, motif, précision, règlement ; série `credit_note_sequences` ; permission `create credit note` pour administrateur et comptable), `CreditNoteService` (avoir total ou partiel, lignes reprises au prorata, totaux selon la formule SFEC), écran « Nouvel avoir », entrée « Créer un avoir » du menu Actions, fiche (bandeaux origine / avoir, sans paiement), impression « AVOIR » avec référence à la facture annulée, onglet « Avoirs ». L'avoir est créé en brouillon (supprimable) ; il ne consomme ni bon ni PEC, ne reçoit pas de paiement, ne se modifie pas et ne compte pas comme facturation d'une visite. `CreditNoteTest` (10 tests). |
| B | ✅ Livré le 30/12/2026 : envoi `invoice_type=creditNote` avec `reference_invoice_id` = numéro de la facture d'origine, `external_credit_note_number` = numéro de l'avoir, `original_sfec_invoice_number` = signature de certification de l'origine (SFEC ne tient pas d'autre numéro : vérifié par lecture de l'API de test) ; certification directe depuis le brouillon ; refus 400/404/409 expliqués ; à la certification, avoir total → origine `annulee` (« Annulée par avoir »), avoir partiel → `invoices.credited_amount` déduit du reste à payer, des parts patient / assureur et des factures en retard. Essai réel sur le SFEC de test le 30/12/2026 : avoir AV-4M-2026-000001-0248-JSUX sur F-4M-2026-000017-1203-Q6DB, accepté (creditNote certifié). Le reste à payer affiché est borné à 0 ; le crédit client né d'un avoir sur facture déjà payée relève du lot C. |
| C | ✅ Livré le 30/12/2026 : remboursement du trop-perçu depuis la fiche de l'avoir certifié (encaissement négatif sur la facture d'origine, référence = numéro de l'avoir ; plafonné au trop-perçu et à ce que le payeur a versé) ; « garder en crédit » = solde négatif du client ; règle unique de recalcul des statuts après paiement (`Invoice::syncPaidAmount`, qui tient compte de l'avoir et ne rouvre pas une facture annulée) ; chiffre d'affaires net des avoirs certifiés (`Invoice::countsInRevenue` / `netRevenue`) au tableau de bord, dans les soldes clients, la balance et le relevé ; avoirs exclus des factures en attente, en retard et du total échu (reste à payer d'un avoir = 0) ; export Sage : avoir = écriture inverse de la vente, remboursement = écriture inverse de l'encaissement ; remboursements signalés dans la caisse du jour, les encaissements et la fiche facture. « À facturer » : une facture de visite annulée par avoir était déjà exclue (statut `annulee`). |
