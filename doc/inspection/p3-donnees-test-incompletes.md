# P3 — Données de test incomplètes (agents, sites, paiements, visites)

> **Statut : CORRIGÉ (2026-12-10).**
> Seed idempotent exécuté via les modèles Eloquent (recalculs métier respectés). Résultat : **15 agents**, **8 sites**, **23 visites** (55 lignes d'examen), **8 paiements**, **5 devis**.

## Résumé
Plusieurs onglets paraissent vides ou incomplets car des données de test essentielles n'existent pas en base. Le code n'est pas en cause.

## Constat (base `4m`, 2026-12-10)

| Table | Nombre | Conséquence |
|-------|--------|-------------|
| `agents` | 0 | Section « Employés/Agents » des sociétés vide ; sélection d'employé impossible dans les prestations ; regroupement par agent vide dans la facture mensuelle. |
| `client_sites` | 0 | Sélecteur « Site de mission » vide dans la facture mensuelle. |
| `payments` | 0 | Onglet Paiements : aucun encaissement, KPI à 0, balance client sans règlements. |
| `visites` | 1 | Onglet Prestations de services quasi vide ; pas de source pour la facture mensuelle. |
| `visit_exams` | 3 | Lignes d'examen très limitées (une seule visite). |
| `devis` | 1 | Onglet Devis quasi vide. |

Détail de la seule visite :
- `visites.id = 8`, `client_id = 16` (TOTAL ENERGIES), `agent_id = NULL`, `insurance_contract_id = NULL`, `visit_date = 2026-12-10`, `status = realisee`, `objet = Billan global`.

## Impact
- Facturation mensuelle : aucune prestation éligible (voir P2).
- Fiche société : impossible de tester l'ajout/suivi d'employés.
- Paiements / Balance / Export : chiffres à zéro, impossible de valider les calculs.
- Prestations : impossible de tester le calendrier, les résultats, le verrouillage « déjà facturé ».

## Piste de correction (non appliquée)
Injecter un jeu de données de test cohérent :
1. **Agents** rattachés aux entreprises et à M. MBEMBA (client 30) ;
2. **Sites** (`client_sites`) pour les entreprises concernées ;
3. **Visites** `realisee` sur novembre/décembre 2026, rattachées aux contrats 5/6/7, avec lignes `visit_exams` ;
4. **Paiements** (assurance et patient) sur les factures existantes ;
5. Quelques **devis** supplémentaires à différents statuts.

> Remarque : ces données doivent respecter les règles métier (contrat cohérent avec le client, montants recalculés via `Visit::recalculate()` / `Invoice::recalculate()`).
