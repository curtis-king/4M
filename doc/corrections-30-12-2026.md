# Corrections du 30/12/2026 : employé, modification de visite, examens, encaissements, menus d'actions

**Statut** : validé et livré sur le sandbox le 30/12/2026 (lots 1 à 4).
**Branche prévue** : `fix/retours-30-12` depuis `develop`, déploiement sandbox uniquement.
**Hors périmètre** : les avoirs, traités à part dans `doc/avoirs.md`.

## 1. Contexte

Retours de l'utilisateur après la recette du sandbox (toutes les données du
sandbox sont des tests) :

1. « Patient hors liste » fait doublon avec l'ajout d'un employé ; la liste
   d'employés à cocher devient illisible pour une société de 100 employés.
2. La page de modification d'une visite est « vraiment moche ».
3. Quand on choisit un examen, il s'affiche **sous** un champ de recherche resté
   vide : on croit pouvoir en ajouter un autre, alors qu'un nouveau choix
   **remplace** le premier.
4. Le graphique des encaissements n'affiche rien ; la caisse du jour semble « en
   retard ».
5. Les actions d'une ligne de facture doivent être regroupées dans une liste
   déroulante (l'action « Créer un avoir » y sera ajoutée par `doc/avoirs.md`).

## 2. Constat (audit du 30/12/2026, sandbox en lecture seule)

| # | Cause trouvée |
|---|---|
| 1 | `visits/create` et `visits/edit` affichent **tous** les employés de la société en pastilles (aucune limite). « Patient hors liste » (`beneficiary_name`) crée une personne sans fiche, alors que l'écran de visite de groupe sait déjà créer un employé à la volée (`visits.grouped.agents.store`). |
| 2 | `visits/edit` n'a pas suivi la refonte : grille de 3 colonnes sans sections, champs dans le désordre, pas de résumé ni de bouton d'action visible, libellés différents de la création. Création et modification sont deux copies séparées (~500 lignes chacune). |
| 3 | Composant de choix d'examen : le champ « Rechercher un examen » reste vide et l'examen choisi apparaît dans une pastille en dessous. Le libellé est en plus recopié dans « Libellé sur la facture ». |
| 4a | Toutes les données du sandbox sont en décembre : la courbe « mois par mois » n'a **qu'un point**, dessiné avec `pointRadius: 0`, donc invisible. Aucune répartition par payeur (patients / assurances) n'est représentée. |
| 4b | L'application tourne en **UTC** (`config/app.php`), alors que le Congo est en **UTC+1**. Entre minuit et 1 h, la « caisse du jour » et la date d'un encaissement (`now()->toDateString()`) tombent encore sur la veille ; toutes les heures affichées ont 1 h de retard (ex. encaissement de 01:02 affiché à 00:02). |
| 5 | Liste des factures : icônes isolées (voir, imprimer, modifier) sans libellé ; les autres actions ne sont que sur la fiche. |

## 3. Décisions proposées

| # | Décision |
|---|---|
| D1 | **Choix de l'employé** : un champ unique comme « Patient ou client » : on tape un nom ou un matricule, une liste de suggestions s'ouvre (20 au plus), le nom choisi **s'affiche dans le champ**, une croix le retire. Lien **« + Employé »** à côté du libellé (droit `edit client`), qui ouvre une petite fenêtre (nom, matricule, téléphone) et sélectionne l'employé créé. |
| D2 | **Suppression de « Patient hors liste »** dans la création et la modification. Les visites existantes qui ont un `beneficiary_name` le gardent et l'affichent toujours (fiche, facture, listes) ; la colonne n'est pas supprimée. |
| D3 | **Page de modification** : même présentation que la création (sections 1 Patient, 2 Examens, 3 Détails ; résumé fixe à droite avec Total / part assurance / part patient ; bouton « Enregistrer les modifications » visible en permanence). Les blocs communs sont extraits en vues partielles partagées pour ne plus maintenir deux copies. Pas d'encaissement depuis la modification (il se fait depuis la fiche facture). |
| D4 | **Choix d'un examen** : l'examen choisi s'affiche **dans le champ** (code — nom — prix). Cliquer dessus ou taper rouvre la recherche pour le **remplacer** ; une croix le retire. Plus de pastille sous le champ. « Ajouter un examen » reste le seul moyen d'en ajouter un autre. |
| D5 | **Graphique des encaissements** : par **jour** si la période affichée couvre 62 jours ou moins, par **mois** au-delà ; barres (lisibles même avec une seule valeur), deux séries empilées Patients / Assurances ; message clair si aucun encaissement. Ajout d'un petit graphique « Répartition par payeur ». |
| D6 | **Fuseau horaire** : `APP_TIMEZONE=Africa/Brazzaville` (UTC+1, sans heure d'été) dans `config/app.php` (valeur par défaut) et dans le `.env` du sandbox. Les dates SFEC sont déjà envoyées avec leur fuseau. Effet de bord accepté : les heures des enregistrements **déjà existants** (créés en UTC) s'afficheront 1 h plus tôt que l'heure réelle ; sans conséquence sur le sandbox (données de test) ni sur la prod (2 factures). Caisse du jour : le bouton « jour suivant » existait déjà (masqué sur la date du jour) ; seul le fuseau était en cause. Aucun `.env` serveur ne définit `APP_TIMEZONE` : la valeur par défaut de `config/app.php` suffit. |
| D7 | **Menu d'actions des lignes de facture** : un bouton « Actions ▾ » par ligne, avec les actions autorisées selon le statut et les droits : Voir, Imprimer, Modifier (brouillon), Marquer envoyée, Encaisser (ouvre la fiche sur le formulaire de paiement), Certifier SFEC, Annuler, Supprimer, et plus tard « Créer un avoir ». Les actions destructrices en rouge, avec la confirmation habituelle. Même principe sur la fiche facture (un seul menu « Actions » au lieu de boutons dispersés). Les règles sont celles du modèle (`Invoice::deletionBlocker()`, `statusTransitionBlocker()`, `certificationBlocker()`) : une action interdite n'est pas proposée. |

## 4. Fichiers concernés

- `resources/views/visits/create.blade.php`, `edit.blade.php` et nouvelles vues
  partielles `visits/_patient.blade.php`, `_summary.blade.php` ;
- nouveau composant `components/agent-picker.blade.php` et fenêtre
  `components/quick-agent-modal.blade.php` (appel à `visits.grouped.agents.store`) ;
- composant de choix d'examen (`components/service-picker-field.blade.php`,
  `service-picker-scripts.blade.php`) ;
- `PaymentController::index` / `daily`, `payments/index.blade.php`,
  `payments/daily.blade.php` ;
- `config/app.php` (fuseau), `.env` du sandbox ;
- `invoices/index.blade.php`, `invoices/show.blade.php`, composant
  `components/ui/row-actions.blade.php`.

Aucun calcul de facture modifié, aucune migration.

## 5. Tests prévus

- Création d'employé à la volée depuis la visite individuelle (droit requis,
  société uniquement, employé sélectionné) ; `beneficiary_name` absent des
  formulaires mais toujours affiché pour une ancienne visite.
- Modification d'une visite : la page s'ouvre avec les mêmes sections, les
  valeurs sont reprises, l'enregistrement conserve les lignes et le statut.
- Graphique : agrégation par jour (≤ 62 jours) et par mois, séries patients /
  assurances.
- Fuseau : un encaissement créé à 00:30 heure de Brazzaville tombe dans la
  caisse du jour même.
- Menu d'actions : seules les actions permises par le statut et les droits
  apparaissent (facture certifiée : ni Modifier, ni Supprimer, ni Annuler).
- Vérification visuelle (Chromium) à 1366 px et sur mobile.

## 6. Plan d'implémentation (après validation)

| Lot | Contenu | Estimation |
|---|---|---|
| **1** | Fuseau horaire + graphique des encaissements + caisse « jour suivant » (D5, D6). | 0,5 j |
| **2** | Choix de l'employé + « + Employé » + retrait de « Patient hors liste » (D1, D2) ; choix d'examen affiché dans le champ (D4). | 1 j |
| **3** | Page de modification alignée sur la création, vues partagées (D3). | 1 j |
| **4** | Menus « Actions ▾ » des factures (liste et fiche) (D7). | 0,5 j |

Chaque lot : tests, commit, fusion dans `develop`, déploiement sandbox, mise à
jour du § 6 bis, compte rendu.

## 6 bis. Avancement

| Lot | État |
|---|---|
| 1 | ✅ Livré le 30/12/2026 : fuseau `Africa/Brazzaville` par défaut, graphique en barres par jour (≤ 62 j) ou par mois, patients / assurances empilés, répartition par payeur ; `PaymentsChartAndTimezoneTest` (4 tests). |
| 2 | ✅ Livré le 30/12/2026 : champ unique de recherche d'employé (20 suggestions, nom affiché dans le champ, croix pour retirer), « + Employé » (route `visits.agents.store`, droits `edit client` + `create visit` ou `edit visit`), retrait de « Patient hors liste » (nom existant affiché en lecture seule et conservé), examen choisi affiché dans le champ ; l'employé choisi n'est plus perdu après une erreur de validation ; `VisitAgentPickerTest` (5 tests). |
| 3 | ✅ Livré le 30/12/2026 : page de modification refaite sur le modèle de la création (sections Patient / Examens / Détails, résumé fixe, bouton « Enregistrer les modifications »), bandeau et bouton désactivé si la visite est déjà facturée. Écart : le champ employé et les lignes d'examens sont partagés (`_agent-picker`, `_exam-lines`) ; le reste du gabarit reste propre à chaque page, la création portant l'encaissement. |
| 4 | ✅ Livré le 30/12/2026 : menu « Actions ▾ » (`invoices/_actions-menu`) sur chaque ligne de la liste et sur la fiche (Voir, Imprimer, Modifier, Encaisser, Marquer envoyée, Repasser en brouillon, Certifier SFEC, puis Annuler / Supprimer en rouge), limité par les droits et les règles du modèle ; menu en position fixe (jamais coupé par le tableau). Sur la fiche, le panneau latéral ne garde que les informations (blocages SFEC, statut de paiement) ; « Encaisser » ouvre le formulaire de paiement. Emplacement réservé pour « Créer un avoir ». `InvoiceActionsMenuTest` (4 tests). Constat non corrigé : la liste des factures déborde déjà de ~120 px à 1366 px avec les numéros de facture longs. |
