# P2 — Facture mensuelle vide : aucune prestation éligible

> **Statut : CORRIGÉ (2026-12-10).**
> Données injectées : 22 visites réalisées (novembre/décembre 2026), dont 6 rattachées au contrat 5 (client 30 / NASSIMA). Vérification `StatementService::options(insurer=24, company=30, month=2026-12)` → **6 prestations, total 146 000 XAF, part assurance 116 800 XAF (80 %)**. Les agents et sites nécessaires ont aussi été créés (voir P3).

## Résumé
Sur `GET /invoices/statement/create`, la sélection d'un assureur puis d'une société n'affiche aucune prestation, ce qui donne l'impression que la fonctionnalité est incomplète. En réalité, l'écran fonctionne mais **aucune visite réalisée éligible** n'existe en base pour les critères testés.

## Reproduction
1. Aller sur `/invoices/statement/create`.
2. Choisir l'assureur **NASSIMA ASSURANCES** (`insurer_id=24`).
3. Choisir la société **M. MBEMBA Pierre** (`company_id=30`).
4. Mois **2026-12**.

Résultat : aucune prestation, aucun formulaire de génération.
Appel sous-jacent : `GET /invoices/statement/options?insurer_id=24&company_id=30&month=2026-12`.

## Preuve
Requête de contrôle sur la base `4m` : `visites_eligibles = 0`.

Conditions appliquées par `StatementService::options()` (`app/Services/StatementService.php:50-69`) :
- visite `status = realisee` ;
- `visit_date` dans le mois demandé ;
- `insurance_contract_id` correspondant au contrat de l'assureur pour la société ;
- non déjà facturée (`whereDoesntHave('statementItems')`).

État réel :
- 1 seule visite réalisée en base : **id 8**, client **16 (TOTAL ENERGIES)**, `insurance_contract_id = NULL`, date `2026-12-10`, objet « Billan global » ;
- contrats existants : `id 5` (client 30 / NASSIMA), `id 6` (client 31 / SGAM), `id 7` (client 33 / FENALCO) ;
- aucune visite rattachée au contrat 5 sur décembre 2026.

## Causes
1. **Données manquantes** : les prestations réalisées ne sont pas rattachées aux contrats d'assurance des sociétés assurées.
2. `agents = 0` : le regroupement par employé est vide (le formulaire s'affiche via `companyId && agents.length`).
3. `client_sites = 0` : la liste des sites de mission est vide (`StatementController@create`, `entrepriseSites`).

## Impact
- Impossible de tester la génération d'une facture mensuelle d'assurance de bout en bout.
- L'utilisateur voit un écran vide sans indication de la cause exacte (contrat présent mais aucune visite vs aucune société).

## Piste de correction (non appliquée)
- Données : créer des visites `realisee` sur décembre 2026 pour le client 30 avec `insurance_contract_id = 5`, et des agents rattachés au client 30.
- UX : distinguer explicitement « société sans contrat » et « société avec contrat mais aucune visite sur la période », et afficher le contrat détecté (taux, période).
