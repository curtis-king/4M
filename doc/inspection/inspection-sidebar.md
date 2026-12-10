# Inspection de la sidebar — de la facturation mensuelle aux prestations de services

Date : 2026-12-10
Périmètre : onglets **Factures** (dont *Facture mensuelle*), **Devis**, **Paiements**, **Balance client**, **Export Sage**, **Import Excel**, **Prestations de services**.
Méthode : lecture des routes (`routes/web.php`), contrôleurs, services, vues, + vérification de l'état réel de la base MySQL `4m`.
Aucune correction n'a été appliquée.

---

## Synthèse

Le code des onglets inspectés est globalement **présent et cohérent** (routes + contrôleurs + vues). Ce qui donne l'impression « d'incomplet » vient principalement de **données de test manquantes** et de **quelques écarts de configuration/données** :

| # | Constat | Type | Gravité | Statut |
|---|---------|------|---------|--------|
| P2 | Facture mensuelle vide : aucune prestation éligible | Données + UX | Bloquant pour tester | ✅ Corrigé |
| P3 | Données de test incomplètes (agents, sites, paiements, visites) | Données | Bloquant pour tester | ✅ Corrigé |
| P4 | `company_settings` en double (2 lignes) | Données | Moyen | ✅ Corrigé |
| P5 | Migration `payment_status` marquée *Pending* alors que la colonne existe | Schéma | Faible | ✅ Corrigé |
| P6 | Clé SFEC de production factice (`eee`) | Configuration | Moyen | ✅ Corrigé |
| P7 | Bouton « Facturer dans une facture mensuelle » inopérant depuis une prestation sans contrat | Code + UX | Moyen | ✅ Corrigé |
| P8 | Collision de numérotation des factures (formats mélangés) | Code | Bloquant | ✅ Corrigé |
| P9 | Double process prestations / factures | UX + Processus | Moyen | 📝 Proposition validée |

---

## 1. Factures — Facturation mensuelle (`/invoices/statement/create`)

**Routes** (OK) : `invoices.statement.create`, `invoices.statement.options`, `invoices.statement.store`.
**Contrôleur** : `StatementController` + `StatementService`.
**Vues** : `invoices/statement-create.blade.php`, `_statement_tables`, `_statement_print`.

**État** : le flux est complet (sélection assureur → société → mois → prestations → génération d'une facture `is_statement=true`). Les états vides existent :
- « Aucun assureur » si aucun client de type assureur ;
- « Aucune société assurée reliée » si l'assureur n'a aucun contrat ;
- « Aucune prestation réalisée et non encore facturée » si la période ne contient rien.

**Cause du « ça n'apparaît pas »** : la requête d'options ne renvoie **0 prestation** pour `insurer_id=24`, `company_id=30`, `month=2026-12`.
Vérifié en base : `visites_eligibles = 0`. Raisons cumulées :
- la seule visite réalisée en base (id 8) appartient au client **16 (TOTAL ENERGIES)** et n'a **aucun contrat d'assurance** (`insurance_contract_id = NULL`) ;
- aucune visite n'est rattachée au contrat 5 (client 30 / NASSIMA) sur décembre 2026 ;
- `agents = 0` donc le regroupement « par employé » est vide ;
- `client_sites = 0` donc le sélecteur de site de mission est vide.

→ Détaillé dans **P2**.

---

## 2. Factures — CRUD standard (`/invoices`)

**État** : complet côté code.
- Liste + filtres (statut, client, recherche, dates, certifiées, mensuelles, contrôle alimentaire) : OK.
- Création / édition (lignes dynamiques, remises, TVA, devise) : OK.
- Show, statut, impression, certification SFEC : OK.
- Suppression protégée (certifiée SFEC / statut non supprimable) : OK.

**Données** : 33 factures présentes (dont 20 factures de test M. MBEMBA + 10 de novembre + 3 d'origine). **0 paiement**, donc les KPI « encaissé / reste » restent à 0 côté paiements.

**Point d'attention** : la certification SFEC dépend des clés dans `company_settings` (voir P6).

---

## 3. Devis (`/devis`)

**Routes** (OK) : index, create, store, show, edit, update, status, destroy, print, convert, apiClientData.
**Contrôleur / vues** : complets (`DevisController`, `devis/*`).

**État** : le cycle complet existe (brouillon → envoyé → accepté/refusé → converti en facture), avec impression et conversion.
**Données** : **1 devis** en base. Onglet donc quasiment vide à l'écran.

---

## 4. Paiements (`/payments`)

**Routes** (OK) : `payments.index` (page globale) + `payments.store` / `payments.destroy` imbriqués sous facture.
**Contrôleur / vue** : `PaymentController`, `payments/index.blade.php`.

**État** : la page globale est un **tableau de bord de suivi** (encaissements, par payeur, par moyen, restes à payer). L'enregistrement d'un paiement se fait depuis la fiche facture, pas depuis cette page. C'est cohérent mais peut surprendre.
**Données** : **0 paiement** → tous les KPI à 0 et aucun historique.

---

## 5. Balance client (`/comptabilite/balance`)

**Routes** (OK) : `finance.balance.index`, `finance.balance.print`.
**Contrôleur / service** : `BalanceStatementController` + `Finance/BalanceStatementService`.
**Vues** : `finance/balance-statements/index`, `print`.

**État** : complet (filtre client + période, impression). Dépend des factures/paiements ; avec 0 paiement, les soldes reflètent uniquement les impayés.

---

## 6. Export Sage (`/comptabilite/exports`)

**Routes** (OK) : `finance.exports`, `finance.exports.sales`, `finance.exports.receipts`.
**Contrôleur / service** : `FinanceController` + `Finance/AccountExportService`.
**Vue** : `finance/exports.blade.php`.

**État** : complet (export ventes + encaissements CSV avec BOM UTF-8 pour Excel/Sage, filtres client/statut/certifié/mensuel/contrôle alimentaire).

---

## 7. Import Excel (`/comptabilite/imports`)

**Routes** (OK) : `finance.imports`, `finance.import.template`, `finance.import.store`.
**Services** : `Import/ImportManager` (types : `payments`, `clients`, `services`, `invoices`), `ExcelReader`, `TemplateGenerator`, importeurs dédiés.
**Vues** : `finance/imports`, `finance/import-report`.

**État** : complet (téléchargement de modèles + import + rapport). Formats acceptés : `.xlsx`, `.xls`, `.csv`.

---

## 8. Prestations de services (`/visits`)

**Routes** (OK) : index, calendar, create, store, edit, update, show, destroy.
**Contrôleur / vues** : `VisitController`, `visits/*`.

**État** : complet côté code (visites, examens, résultats, contrôle alimentaire, agents multiples, calendrier). Une visite déjà facturée en facture mensuelle est verrouillée (non modifiable/supprimable).
**Données** : **23 visites** (dont 22 de test générées le 2026-12-10) + **55 lignes d'examen** ; **15 agents** rattachés aux entreprises.
**Corrigé (P7)** : le bouton est désormais contextuel. Une prestation avec contrat ouvre l'assistant mensuel préchargé (assureur, société, mois, prestation cochée) ; une prestation sans contrat ouvre une **facture directe préchargée**, et la visite est marquée facturée via `source_visit_id`.

---

## Conclusion

Aucun onglet n'est « cassé » au niveau du code. Le ressenti d'incomplétude venait de :
1. l'absence de **prestations réalisées rattachées aux contrats d'assurance** (bloquait la facturation mensuelle) ;
2. l'absence d'**agents, sites, paiements** (bloquait respectivement les employés, les sites de mission et le suivi des encaissements) ;
3. deux anomalies de données/configuration (`company_settings` en double, clé SFEC factice) ;
4. une migration affichée *Pending* sans impact fonctionnel immédiat.

**Tous ces points (P2 à P6) ont été corrigés le 2026-12-10.** Les fiches `p2` à `p6` contiennent le détail des corrections.

**P7** (bouton de facturation depuis une prestation) et **P8** (collision de numérotation des factures, découverte pendant la vérification de P7) ont été corrigés le 2026-12-10. Détails dans `p7-facturation-prestation.md` et `p8-numerotation-facture-collision.md`.

**P9** propose d'unifier le processus de facturation sans fusionner les tables : génération directe d'une facture brouillon depuis une prestation sans contrat, file d'attente de facturation dans `/visits`, et entrée de menu unique « Facturation » avec onglets « Prestations » / « Factures ». Détails et questions ouvertes dans `p9-facturation-unifiee.md`. **Proposition validée, en attente d'implémentation.**
