# Sélection multiple et actions groupées dans les listes

**Statut** : validé le 29/12/2026, implémentation par lots.
**Branche prévue** : `feature/actions-groupees` depuis `develop`, déploiement sandbox uniquement.

## 1. Contexte et objectif

Le client facture chaque mois des dizaines de visites une par une : ouvrir la
visite, cliquer « Facturer », revenir à la liste, recommencer. Exemple remonté :
<https://sandbox.labo4m.com/visits?billing=a_facturer&date_from=2026-12-01&date_to=2026-12-31>.
Il en va de même pour envoyer, annuler, supprimer, certifier ou imprimer des
factures et des devis.

Objectif : dans chaque liste de documents, **cocher plusieurs lignes (ou tout
le résultat d'un filtre) et appliquer une action en une fois**, sans jamais
contourner une règle métier qui s'applique déjà ligne par ligne.

### Ce que le système n'est pas

- Pas de modification « en masse » de champs libres (montant, client, date).
- Pas de contournement : une action groupée = la même action unitaire répétée,
  avec les mêmes contrôles et le même journal d'activité.

## 2. Audit (29/12/2026)

### 2.1 Constat général

- **Aucune liste n'a de case à cocher ni d'action groupée.** La seule action de
  masse existante est « Facturer le lot » d'une visite de groupe
  (`VisitInvoiceController::storeBatch`).
- Les listes sont paginées par **15** (visites, factures, devis, clients) ou 20
  (paiements). Une sélection limitée à la page affichée ne suffit pas : il faut
  pouvoir sélectionner **tout le résultat du filtre**.
- Les actions de ligne sont dispersées : certaines dans un menu « ⋯ », d'autres
  seulement sur la fiche (changement de statut des factures et devis,
  certification SFEC).

### 2.2 Inventaire par liste

| Liste | Actions unitaires existantes (ligne ou fiche) | Actions groupées manquantes utiles |
|---|---|---|
| **Visites** | Facturer, Modifier, Supprimer | **Facturer**, Marquer réalisée, Annuler, Supprimer, Exporter |
| **Factures** | Envoyer, Annuler, Supprimer, Certifier SFEC, Imprimer (fiche) | **Envoyer**, **Certifier SFEC**, **Imprimer**, Annuler, Supprimer, Exporter |
| **Devis** | Envoyer / Accepter / Refuser (fiche), Convertir, Supprimer (fiche) | Envoyer, Refuser, Supprimer, Imprimer |
| **Encaissements** | Supprimer (fiche facture) | Exporter seulement (voir § 3, D5) |
| **Patients & clients** | Modifier, Supprimer | Supprimer (sans documents), Exporter |
| **Catalogue d'examens** | Modifier, Supprimer | Activer, Désactiver, Supprimer (inutilisés) |
| **Réactifs** | Modifier, Supprimer | Supprimer, Exporter |
| **Utilisateurs, rôles, journal** | — | Hors périmètre (peu de lignes, actions sensibles) |

### 2.3 Anomalies relevées pendant l'audit

- `ServiceController::destroy` et `ReagentController::destroy` suppriment sans
  vérifier si l'examen ou le réactif est utilisé dans une visite, une facture ou
  un devis. Une suppression groupée amplifierait ce risque : l'action groupée
  **refusera** les éléments utilisés (et proposera « Désactiver »). La
  suppression unitaire sera alignée sur la même règle.
- `storeBatch` traite tout le lot dans **une seule transaction** : une seule
  visite en erreur (ex. sans ligne d'examen) annule tout le lot. La facturation
  groupée traitera chaque élément séparément (voir D3).
- Le statut « Payée » peut être posé à la main sur une facture sans paiement
  enregistré. Il ne sera **pas** proposé en action groupée (voir D5).

## 3. Décisions proposées

| # | Décision | Proposition |
|---|---|---|
| D1 | Portée de la sélection | Cases par ligne + « tout cocher sur la page ». Puis bandeau « Sélectionner les N résultats du filtre » (comme Gmail). Plafond : **200 éléments** par action (**20** pour la certification SFEC, appel externe). |
| D2 | Facturation groupée des visites | **Une facture patient par visite** (même service `VisitInvoiceService::createFromVisit` qu'aujourd'hui, mêmes calculs). Option cochée par défaut : « Émettre directement (statut Envoyée) ». La part assureur / entreprise reste facturée par **Facturation › À facturer** ; le compte rendu propose d'y aller. |
| D3 | Échec partiel | Chaque élément est traité dans sa propre transaction. Les éléments refusés sont **ignorés avec leur raison** ; les autres passent. Compte rendu : « 12 factures créées — 2 ignorées : V-0042 déjà facturée, V-0051 sans examen ». |
| D4 | Confirmation | Fenêtre de confirmation de l'appli qui annonce **avant** l'action combien d'éléments seront traités et combien seront ignorés (prévisualisation serveur). Bouton qui dit l'action (« Facturer 14 visites »). Suppression et annulation en rouge. |
| D5 | Exclusions volontaires | Pas de « Marquer payée » groupé (l'encaissement passe par un paiement réel), pas de suppression groupée de paiements, pas de conversion groupée de devis. |
| D6 | Droits | Chaque action groupée exige la **même permission** que l'action unitaire (`create invoice`, `delete visit`, `edit invoice`…). Les actions non autorisées ne sont pas affichées. |
| D7 | Journal | Chaque élément traité laisse sa trace habituelle dans le journal d'activité (trait `Auditable`), plus une entrée « action groupée » qui résume le nombre traité / ignoré. |
| D8 | Impression groupée | Une seule page qui enchaîne les documents sélectionnés avec un saut de page entre chacun (même gabarit que l'impression unitaire), impression lancée automatiquement. Plafond 50. |
| D9 | Export | CSV (séparateur `;`, UTF-8 avec BOM, lisible dans Excel) des lignes sélectionnées, colonnes de la liste affichée. |

## 4. Situation actuelle (code)

- Listes : `resources/views/{visits,invoices,devis,clients,services,reagents}/index.blade.php`.
- Règles unitaires à réutiliser telles quelles :
  - visite : `VisitInvoiceService::createFromVisit()` (réalisée, non facturée,
    au moins une ligne), `VisitController::destroy` (non facturée) ;
  - facture : `InvoiceController::updateStatus` (transitions, SFEC, reprise
    périodique), `destroy` (brouillon ou annulée, non certifiée, non incluse
    dans une périodique active), `certify` (non brouillon, non certifiée) ;
  - devis : `DevisController::updateStatus` (transitions), `destroy` (brouillon) ;
  - client : `ClientController::destroy` (aucun document).
- Ces règles sont aujourd'hui **dans les contrôleurs**. Pour ne pas les dupliquer,
  elles seront extraites dans des méthodes de modèle ou de service appelées à la
  fois par l'action unitaire et par l'action groupée (voir § 6).

## 5. Expérience utilisateur

### 5.1 Sélection

- Une colonne de cases à gauche de chaque liste concernée ; case d'en-tête
  « tout cocher sur la page ».
- Dès qu'une case est cochée, une **barre d'actions** apparaît en bas de l'écran
  (fixe, visible en défilant) : « 14 sélectionnées · Tout désélectionner », puis
  les boutons d'action. L'action principale est en vert (ex. « Facturer »), les
  actions destructrices sont dans un menu « Plus » et en rouge.
- Si toute la page est cochée et qu'il y a d'autres pages : « Les 15 visites de
  la page sont sélectionnées. **Sélectionner les 47 visites du filtre** ».
- La sélection est conservée quand on change de page (stockée côté navigateur
  pour la liste et le filtre en cours) ; elle est vidée après une action.
- Clavier : Maj + clic coche une plage de lignes.

### 5.2 Exemple : facturer les visites de décembre

1. Visites › filtre « À facturer » + décembre.
2. « Sélectionner les 47 visites du filtre ».
3. « Facturer » → fenêtre : « 45 visites seront facturées (une facture patient
   chacune), 2 seront ignorées : V-0042 annulée, V-0051 sans examen.
   ☑ Émettre directement ». Bouton « Facturer 45 visites ».
4. Retour à la liste avec le compte rendu, un lien « Voir les 45 factures »
   (liste des factures filtrée sur ce lot) et un lien « Préparer les factures
   assureurs / entreprises » (écran À facturer du mois).

### 5.3 Actions par liste

| Liste | Principale | Autres | Destructrices (« Plus ») |
|---|---|---|---|
| Visites | Facturer | Marquer réalisée, Exporter | Annuler, Supprimer |
| Factures | Envoyer | Certifier SFEC, Imprimer, Exporter | Annuler, Supprimer |
| Devis | Envoyer | Refuser, Imprimer | Supprimer |
| Patients & clients | Exporter | — | Supprimer |
| Catalogue d'examens | Activer / Désactiver | — | Supprimer |
| Réactifs | Exporter | — | Supprimer |

## 6. Architecture

### 6.1 Côté serveur

- **Une route par liste** : `POST /{liste}/bulk` (`visits.bulk`, `invoices.bulk`,
  `devis.bulk`, `clients.bulk`, `services.bulk`, `reagents.bulk`), avec
  `action`, et soit `ids[]`, soit `filter` (les paramètres du filtre courant,
  rejoués côté serveur avec la même requête que la liste) + `preview=1` pour la
  prévisualisation.
- **`App\Support\Bulk\BulkAction`** (classe de base) : vérifie la permission,
  résout la sélection (plafond D1), puis pour chaque élément appelle
  `check($model)` (retourne `null` ou la raison du refus) et `apply($model)` dans
  sa propre transaction. Retourne un `BulkResult` (traités, ignorés + raisons).
- Une classe par action (`Visits\InvoiceVisits`, `Visits\DeleteVisits`,
  `Invoices\SendInvoices`, `Invoices\CertifyInvoices`…), enregistrée dans un
  registre par liste. Les contrôles `check()` réutilisent les règles extraites
  des contrôleurs (ex. `Invoice::deletionBlocker()`, `Invoice::statusTransitionBlocker($to)`,
  `Devis::statusTransitionBlocker($to)`, `Client::deletionBlocker()`), que les
  actions unitaires appellent aussi : une seule source de vérité.
- Requêtes de liste extraites dans une méthode réutilisable par liste (ex.
  `VisitController::filteredQuery(Request)`) pour que « tout le filtre » côté
  serveur corresponde exactement à ce que l'utilisateur voit.
- Impression groupée : `GET /invoices/print-batch?ids=…` et
  `/devis/print-batch?ids=…`, qui incluent la vue d'impression unitaire pour
  chaque document.
- Export : réponse CSV en flux (`StreamedResponse`).

### 6.2 Côté navigateur

- Composant Alpine `bulkSelect` (dans `resources/js/app.js`) : cases, plage
  Maj+clic, sélection par filtre, mémoire par page (`sessionStorage`), appel de
  prévisualisation puis confirmation via la fenêtre `askConfirm` existante.
- Composants Blade : `x-bulk.checkbox`, `x-bulk.bar` (barre d'actions).

## 7. Fichiers concernés

- Nouveaux : `app/Support/Bulk/*`, `app/Http/Controllers/BulkActionController.php`,
  `resources/views/components/bulk/{checkbox,bar}.blade.php`,
  `resources/views/{invoices,devis}/print-batch.blade.php`,
  `tests/Feature/Bulk*Test.php`.
- Modifiés : `routes/web.php`, les 6 vues de liste, `resources/js/app.js`,
  `VisitController`, `InvoiceController`, `DevisController`, `ClientController`,
  `ServiceController`, `ReagentController` (extraction des règles et des
  requêtes de liste), `Invoice`, `Devis`, `Client`, `Service`, `Reagent`.
- Aucun calcul de facture modifié ; aucune migration prévue.

## 8. Tests prévus

- Facturation groupée : 3 visites dont 1 déjà facturée et 1 sans examen →
  1 facture créée, 2 ignorées avec raison ; montants identiques à la facturation
  unitaire (ticket assuré 2 000 sur 10 000 à 80 %) ; option « émettre » → statut
  `envoyee`.
- Sélection « tout le filtre » : rejoue le filtre (dates, `billing`) et ne prend
  que les visites visibles ; plafond 200 respecté.
- Factures : envoi groupé ignore les certifiées / non brouillons ; suppression
  refuse certifiée, émise, incluse dans une périodique active ; annulation
  refuse les certifiées ; certification plafonnée à 20 (SFEC simulé).
- Devis : transitions refusées ignorées ; suppression des seuls brouillons.
- Clients : refus si documents.
- Examens / réactifs : suppression refusée s'ils sont utilisés (unitaire aussi).
- Droits : sans la permission, 403 et action non affichée.
- Journal : une entrée par élément + une entrée de synthèse.
- Prévisualisation : `preview=1` ne modifie rien.

## 9. Critères d'acceptation

- Facturer les visites « À facturer » de décembre en moins de 5 clics, quel que
  soit leur nombre (≤ 200).
- Aucune action groupée ne permet ce que l'action unitaire interdit.
- Le compte rendu nomme chaque élément ignoré et sa raison.
- Rien ne déborde à 1366 px ni sur mobile ; la barre d'actions ne masque pas la
  pagination.
- Suite de tests complète au vert.

## 10. Déploiement

Sandbox uniquement (`develop`), aucune migration. Passage en prod après recette
du client.

## 11. Risques et limites

- Certification SFEC groupée : appels externes successifs, durée ~1 à 3 s par
  facture ; d'où le plafond 20 et le traitement séquentiel. Une erreur SFEC sur
  une facture n'arrête pas les suivantes.
- Une action sur 200 éléments peut prendre quelques secondes : bouton désactivé
  et message « Traitement en cours » pendant l'envoi.
- La sélection mémorisée est perdue si l'onglet est fermé (volontaire).

## 12. Plan d'implémentation (après validation)

| Lot | Contenu | Estimation |
|---|---|---|
| **A** | Socle : `BulkAction`, route, composant Alpine, barre d'actions, prévisualisation. **Visites** : Facturer (+ émettre), Supprimer, Marquer réalisée, Annuler, Exporter. Correction `storeBatch` (échec partiel). | 1,5 j |
| **B** | **Factures** : Envoyer, Annuler, Supprimer, Certifier SFEC, Imprimer, Exporter. Extraction des règles de `InvoiceController`. | 1,5 j |
| **C** | **Devis** (Envoyer, Refuser, Supprimer, Imprimer), **Clients** (Supprimer, Exporter), **Examens** (Activer, Désactiver, Supprimer inutilisés), **Réactifs** (Supprimer, Exporter) + garde de suppression unitaire examens / réactifs. | 1 j |

Chaque lot : tests, commit, fusion dans `develop`, déploiement sandbox, mise à
jour du § 12 bis, compte rendu.

### 12.1 Écarts constatés pendant le lot C (29/12/2026)

- **Examens** : `visit_exams.service_id` est en `cascadeOnDelete` ; supprimer un
  examen utilisé effaçait les lignes des visites. La suppression (unitaire et
  groupée) est désormais refusée si l'examen apparaît dans une visite, une
  facture ou un devis ; message « désactivez-le plutôt ».
- **Réactifs** : aucune table ne les référence ; la garde d'utilisation prévue
  au § 2.3 est sans objet, la suppression reste libre.
- **Assureurs** : `insurance_contracts.insurer_id` est en `cascadeOnDelete` ;
  supprimer un assureur effaçait la prise en charge de ses assurés. Une fiche
  qui porte des prises en charge est désormais conservée (unitaire et groupé).
- Accord des comptes rendus selon la liste (« traités » / « traitées »).

## 12 bis. Avancement

| Lot | État |
|---|---|
| A | ✅ Livré le 29/12/2026 sur `develop` : socle (`app/Support/Bulk`, `BulkActionController`, routes `bulk.*`, composant `bulkSelect`, `x-bulk.*`), visites (Facturer + émettre, Marquer réalisée, Annuler, Supprimer, Exporter CSV), lien « Voir les factures créées » (`invoices.index?ids=`), « Facturer le lot » tolérant aux échecs partiels. Tests : `BulkVisitActionsTest` (10). |
| B | ✅ Livré le 29/12/2026 sur `develop` : factures (Marquer envoyée, Certifier SFEC — 20 max, une erreur SFEC n'arrête pas les suivantes, Annuler, Supprimer, Imprimer — 50 max, une page avec saut de page entre documents via `PrintBatch`, Exporter CSV). Règles extraites dans `Invoice::deletionBlocker()`, `statusTransitionBlocker()`, `certificationBlocker()`, utilisées aussi par la fiche facture. Écart assumé : la certification groupée refuse aussi les factures annulées. Tests : `BulkInvoiceActionsTest` (9). |
| C | ✅ Livré le 29/12/2026 sur `develop` : devis (Marquer envoyé, Marquer refusé, Supprimer, Imprimer, Exporter), clients (Supprimer, Exporter), catalogue (Activer, Désactiver, Supprimer — 1 000 max, case « tout cocher » par famille, Exporter), réactifs (Supprimer, Exporter). Règles dans `Devis::statusTransitionBlocker()` / `deletionBlocker()`, `Client::deletionBlocker()`, `Service::deletionBlocker()`, utilisées aussi par les suppressions unitaires. Tests : `BulkCatalogueActionsTest` (7). |
