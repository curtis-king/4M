# Facturation flexible et relevé des prestations

> Statut : **validée et implémentée le 24/12/2026** ; génération de la facture depuis le relevé ajoutée le 25/12/2026
> Date : 24 décembre 2026 (mise à jour 25 décembre 2026)
> Périmètre : factures périodiques (assureur, entreprise, particulier) et relevé
> des prestations imprimable de l'application 4M (Laravel 13 / PHP 8.3)
> Objet : permettre de facturer ou d'imprimer exactement ce dont on a besoin, par
> entreprise, par assuré ou employé et par période.
> S'appuie sur : `doc/refonte-facturation-periodique.md` (règles de calcul, § 14) et
> `doc/prestation-groupee-technique.md` (une visite par employé).

---

## 1. Contexte et objectif

L'écran « Facture assureur / entreprise » permet de choisir un destinataire et une
période libre, puis de cocher les visites une par une. Pour ne facturer qu'une
entreprise d'un assureur, ou que quelques employés, il faut les retrouver à la main.

Rien ne permet non plus de réimprimer une partie de ce qui est déjà facturé, par
exemple les visites d'un seul employé sur trois mois.

L'objectif est de proposer, avec les **mêmes filtres**, deux actions :

| Action | Prestations concernées | Effet |
|---|---|---|
| **Relevé des prestations** | Toutes, facturées ou non | Consultation et impression ; aucune écriture |
| **Générer la facture** (sur le relevé) | Seulement les prestations non facturées affichées | Crée uniquement la facture définitive des prestations non facturées |

### Ce que le système n'est pas

- Le relevé n'est **pas** une facture : sans `?invoice=`, l'impression n'a ni numéro
  ni QR code et ne doit pas être remise à l'assureur. Elle sert à consulter une
  période passée (numéros de factures existants repris par ligne).
- Le bouton **Générer la facture** ne reprend **jamais** une prestation déjà
  facturée ; si toutes les prestations affichées sont déjà facturées, il n'est pas
  proposé et aucune écriture n'a lieu.
- Le relevé ne remplace **pas** la balance client, qui suit les factures et les règlements.
- **Aucune règle de calcul** (prise en charge, remises, totaux) n'est modifiée.

---

## 2. Décisions

### 2.1 Décisions validées (24/12/2026)

| Sujet | Décision |
|---|---|
| Prestations déjà facturées | Elles figurent dans le **relevé des prestations** avec le numéro de leur facture ; jamais refacturées. |
| Plusieurs entreprises ou employés | Choix **au moment de générer** : une seule facture (par défaut), ou une par entreprise ou employé. |

### 2.2 Choix proposés

| Sujet | Choix proposé |
|---|---|
| Période | Dates libres, avec des raccourcis (§ 4.1). |
| Filtres | Plusieurs valeurs possibles ; aucun choix signifie « tous ». |
| Sélection | Les visites filtrées restent cochables une par une. |
| Génération séparée | Tout ou rien : si une facture échoue, aucune n'est créée. |
| Accès | Permissions existantes (§ 7.4). |
| Déploiement | Sandbox d'abord ; production uniquement après validation explicite. |

---

## 3. Situation actuelle

### 3.1 Ce qui existe

- `StatementService::periodicOptions()` liste les factures de visite éligibles d'un
  destinataire sur une période.
- `StatementService::createPeriodic()` les regroupe, avec un verrou qui empêche de
  facturer deux fois la même visite.
- L'impression d'une facture d'assureur est déjà groupée par entreprise, puis par
  assuré.

### 3.2 Défauts corrigés

Reproduits dans un navigateur le 24/12/2026 :

1. **Recherche.** Une facture cochée puis masquée par la recherche n'est pas
   envoyée. Le bouton annonce 2 factures, une seule est facturée.
2. **Changement de destinataire.** Le compteur garde les coches du destinataire
   précédent.
3. **Factures annulées.** Une facture de visite annulée est proposée, alors que
   l'écran « À facturer » l'exclut.

Constaté dans le code, puis couvert par un test :

4. **Facture périodique rétablie.** Une facture annulée peut repasser en brouillon
   sans vérifier si ses visites ont été refacturées entre-temps. Elles seraient
   alors comptées deux fois.

---

## 4. Filtres

### 4.1 Par destinataire

| Destinataire | Filtres | Visites facturables |
|---|---|---|
| **Assureur** | Entreprises ou particuliers assurés, puis assurés | Assurées chez lui : part assureur |
| **Entreprise** | Employés | Non assurées : montant dû par l'entreprise |
| **Particulier** | — | Non assurées : montant dû par le client |

**Raccourcis de période**, pour tous : ce mois, mois dernier, ce trimestre,
trimestre dernier, cette année. Les dates restent modifiables.

La période porte sur la **date de la visite**, comme aujourd'hui.

### 4.2 Identification d'un assuré

Une visite désigne son bénéficiaire de quatre façons, dans cet ordre :

| Cas | Valeur affichée dans le filtre |
|---|---|
| Plusieurs employés sur une même visite (ancien mode) | « Visite collective » |
| Un employé | Nom, et matricule s'il existe |
| Nom libre (`beneficiary_name`) | Le nom saisi, avec la mention « nom libre » |
| Aucun | Le client lui-même |

- Deux employés de même nom restent distincts : le filtre utilise leur identifiant.
- Deux noms libres identiques d'une même entreprise sont regroupés, sans tenir
  compte des majuscules ni des espaces en trop.
- Une visite collective est proposée dès qu'un de ses employés est choisi. Son
  montant **ne peut pas être réparti** : elle est reprise en entier et signalée.

### 4.3 Contenu des listes

Les listes ne proposent que les entreprises et les assurés qui ont des visites sur la
période, avec leur nombre et leur montant. Changer la période ou le destinataire
retire les choix devenus sans objet.

---

## 5. Expérience utilisateur

### 5.1 Générer une facture

L'écran actuel est complété, sans changer de place dans le menu.

```
Destinataire [ Assureur X ▾ ]   Période [Ce mois ▾]  du [01/12] au [31/12]

Entreprises  [✓ Société A (12)]  [  Société B (5)]
Assurés      [ Rechercher…    ]  [✓ Moko Awa (3)]  [✓ Ngoma Jean (2)]

5 visites affichées · 5 cochées sur 17                    [Tout cocher]
──────────────────────────────────────────────────────────────────────
[x] FAC-…   03/12   Moko Awa     Bilan           10 000   → 8 000
…
──────────────────────────────────────────────────────────────────────
Regroupement  (•) Une seule facture
              ( ) Une facture par entreprise
              ( ) Une facture par assuré
Résultat : 1 facture, 40 000 FCFA                       [Générer la facture]
```

- **Seules les visites cochées et affichées sont facturées.** Une visite masquée par
  un filtre ou par la recherche n'est jamais facturée. Le compteur, le total et les
  lignes envoyées correspondent toujours.
- Changer de destinataire ou de période vide la sélection.
- « Une facture par entreprise » n'est proposé que pour un assureur. Un particulier
  n'a pas de choix de regroupement.
- Le nombre de factures et le montant de chacune s'affichent **avant** la validation.
- Après une génération séparée, la liste des factures créées s'affiche, avec un lien
  vers chacune et vers son impression.

### 5.2 Relevé des prestations (`/invoices/releve` et `/invoices/releve/print`)

Écran **« Relevé des prestations »**, avec les mêmes filtres et un filtre
supplémentaire : toutes les prestations de services, déjà facturées ou à facturer.

Il est accessible depuis la liste des factures, la fiche client et l'écran de
facturation. Il est aussi disponible dans le catalogue du menu.

- **Consultation** : chaque ligne indique la facture qui la porte (numéro cliquable
  vers sa fiche) avec un badge **Certifiée SFEC** (vert) ou **À certifier** (ambre),
  ou **Non facturée**. Les totaux distinguent facturées / certifiées / à certifier /
  non facturées.
- **Bouton conditionnel** : **Générer la facture (N)** n'apparaît que s'il reste des
  prestations non facturées dans les lignes affichées ; la mention précise le nombre
  et le montant concernés. Quand tout est déjà facturé, seul **Imprimer le relevé**
  est proposé.
- **Génération** : le bouton ne retient que les lignes `billed_by === null`. Pour un
  assureur ou une entreprise, il crée les factures de visite manquantes
  (`VisitInvoiceService::createFromVisit()`) puis la facture périodique numérotée
  (`StatementService::createPeriodic()`), la passe en `envoyee` **sans la certifier**
  et ouvre sa fiche : la certification SFEC est une étape explicite depuis la fiche
  (bouton **Certifier SFEC**). Pour un particulier, il émet uniquement les factures
  de visite manquantes (document définitif), sans facture périodique. Si rien n'est
  à facturer, aucune écriture n'a lieu et un message guidé distingue les prestations
  certifiées de celles en attente de certification.

Le document imprimé reprend le modèle de la facture de sommation
(`invoices/print.blade.php` et `_statement_print.blade.php`) :

- en-tête du centre, titre **FACTURE ASSUREUR / ENTREPRISE / PATIENT** (ou
  **RELEVÉ DES PRESTATIONS** si toutes les lignes sont déjà facturées et qu'aucune
  facture précise n'est demandée) ;
- date, période, destinataire et filtres choisis ;
- pour chaque prestation : date, assuré, libellé, montant complet, **couverture (%)**,
  **remise de prise en charge (ticket modérateur)** en montant et en taux,
  **net (part assureur)** ; le numéro de facture existant est rappelé sous le libellé ;
- un sous-total lisible par entreprise **et** par assuré, puis la ligne de détail
  de la remise de prise en charge (taux de remise et taux de couverture) ;
- un **total général** mis en évidence : montant complet, remise prise en charge,
  part assureur, remise négociée éventuelle, **NET À PAYER** ;
- le **statut détaillé de paiement du ticket modérateur** par prestation
  (`TICKET PAYÉ`, `PARTIEL`, `IMPAYÉ`, montant encaissé, reste à encaisser, et
  date + mode du dernier règlement quand il est payé), plus un récapitulatif par
  entreprise et en total général (dû / encaissé / reste, nombre de payés,
  partiels et impayés) ;
- le **bloc de certification SFEC** (QR code, N° de certification, signature,
  date/heure) uniquement avec `?invoice={id}` lorsque la facture est certifiée.

Sans `?invoice=`, l'aperçu ne comporte ni numéro ni QR code : il ne présume pas d'une
certification qui n'a pas eu lieu. Si toutes les lignes sont déjà facturées, il
devient un relevé de consultation (« Prestations déjà facturées », numéros de
factures par ligne) et non un « Aperçu — à générer ».

### 5.3 Ce que montre le relevé

| Destinataire | Visites | Montant mis en avant |
|---|---|---|
| Assureur | Assurées chez lui | Part assureur |
| Entreprise | **Toutes** celles de ses employés, assurées ou non | Montant complet, avec le détail des parts |
| Particulier | Toutes les siennes | Part patient |

**Facture indiquée.** Pour un assureur ou une entreprise, c'est la facture périodique
active qui reprend la visite. Pour un particulier, c'est sa facture de visite, puisqu'il
est facturé directement.

Les visites assurées d'un employé figurent dans le relevé de l'entreprise, mais pas
dans sa facture : leur part assureur est facturée à l'assureur.

Les montants sont ceux des visites. La **remise négociée** s'applique au total d'une
facture périodique, pas à une visite : le relevé le précise, car son total peut donc
différer du net à payer d'une facture.

---

## 6. Règles métier

1. Une facture de visite figure dans **une seule** facture périodique active.
   L'annulation de celle-ci la rend de nouveau facturable.
2. Une facture **certifiée** n'est jamais modifiée ni découpée.
3. Une facture filtrée suit les règles existantes : la remise de prise en charge
   reste portée par ligne et la somme des nets reste sans double comptage.
4. Avec un regroupement séparé, chaque facture a son numéro, son total et sa propre
   certification. Toutes gardent le **même destinataire** : une facture « par
   entreprise » reste adressée à l'assureur.
5. La remise négociée (%) s'applique à chaque facture. Les totaux séparés peuvent
   différer de quelques centimes du total unique, à cause des arrondis.
6. L'objet, la nature des échantillons et le site sont repris sur chaque facture. Le
   code et le montant de pré-autorisation ne valent que pour **une seule** facture :
   ils sont désactivés en génération séparée et se complètent ensuite.
7. Les notes de la facture indiquent les entreprises, assurés ou employés retenus
   (cinq noms au plus) quand elle ne reprend pas toutes les visites facturables de la
   période.
8. Une facture périodique annulée ne peut redevenir active que si aucune de ses
   visites n'a été refacturée.
9. La facture périodique d'un particulier reste non certifiable : ses factures de
   visite le sont directement.

---

## 7. Modèle de données et architecture

### 7.1 Stockage

**Aucune migration.** Les entreprises, employés, contrats et liens entre factures
existent déjà. Le relevé n'est pas enregistré : il est recalculé à chaque impression.

### 7.2 Classes

| Classe | Rôle |
|---|---|
| `App\Support\VisitBeneficiary` | **Nouvelle** : identifie l'assuré d'une visite (§ 4.2) |
| `App\Services\StatementService` | `periodicOptions()` renvoie l'entreprise et l'assuré ; `createPeriodicBatch()` pour les factures séparées |
| `App\Services\VisitReportService` | **Nouvelle** : données du relevé, en lecture seule |

`createPeriodicBatch()` réunit les visites par groupe, puis appelle
`createPeriodic()` pour chacun, dans une seule transaction. Le calcul et les contrôles
existants ne sont pas dupliqués.

Dans l'écran de facturation, les filtres s'appliquent dans le navigateur aux visites
déjà chargées. Dans le relevé, ils s'appliquent sur le serveur.

Le serveur vérifie lui-même que les visites reçues appartiennent au destinataire et à
la période. Il calcule les groupes : il ne reçoit que le mode de regroupement.

### 7.3 Routes

| Méthode | URL | Nom |
|---|---|---|
| GET | `/invoices/statement/options` | existante, renvoie en plus l'entreprise et l'assuré |
| POST | `/invoices/statement` | existante, accepte en plus `group_by` |
| GET | `/invoices/releve` | `invoices.report.index` |
| GET | `/invoices/releve/print` | `invoices.report.print` |

`group_by` vaut `none` (par défaut), `company` ou `beneficiary`. Sans ce champ, le
comportement reste celui d'aujourd'hui.

Les nouvelles routes se déclarent avant `/{invoice}`. L'écran est à décrire dans
`PageCatalog`, ce que `PageCatalogTest` vérifie.

### 7.4 Permissions

| Action | Permissions |
|---|---|
| Générer | `view invoices` et `create invoice`, comme aujourd'hui |
| Relevé des prestations (consultation / impression) | `view invoices` et `print invoice` |
| Générer la facture depuis le relevé | `view invoices`, `print invoice` et `create invoice` |

---

## 8. Fichiers concernés

| Fichier | Changement |
|---|---|
| `app/Support/VisitBeneficiary.php`, `app/Services/VisitReportService.php` | **Nouveaux** |
| `app/Http/Controllers/VisitReportController.php` | **Nouveau** |
| `app/Services/StatementService.php` | Filtres, factures séparées, exclusion des factures de visite annulées |
| `app/Http/Controllers/StatementController.php` | Regroupement et page de résultat |
| `app/Http/Controllers/InvoiceController.php` | Contrôle au rétablissement d'une facture périodique |
| `resources/views/invoices/statement-create.blade.php` | Filtres, sélection corrigée, regroupement |
| `resources/views/invoices/report/` (`index`, `print`) | **Nouveaux** |
| `resources/views/components/period-shortcuts.blade.php` | **Nouveau** |
| `resources/views/invoices/index.blade.php`, `resources/views/clients/show.blade.php` | Liens vers le relevé |
| `app/Support/PageCatalog.php`, `app/Support/Navigation.php`, `routes/web.php` | Nouvelle page |
| `resources/views/guide/index.blade.php` | Mode d'emploi |

---

## 9. Tests prévus

### 9.1 Automatiques

- Filtres par entreprise, par assuré et par employé, seuls et combinés.
- Assurés : homonymes, nom libre, visite collective, client lui-même.
- Une seule facture par défaut ; une par entreprise ; une par assuré.
- Génération séparée : la somme des montants inclus égale celle de la facture unique,
  et aucune visite n'est reprise deux fois.
- Échec d'un groupe : aucune facture créée.
- Visite d'un autre destinataire, hors période ou déjà facturée : refusée.
- Facture de visite annulée : ni proposée, ni acceptée.
- Rétablissement d'une facture périodique dont une visite a été refacturée : refusé.
- Relevé : contenu par type de destinataire, visites facturées et non facturées,
  totaux, mention non fiscale, aucune écriture en base.
- Accès refusé sans les permissions du § 7.4.
- Facture d'assureur filtrée : contenu envoyé à la facturation SFEC cohérent, sans
  appel réel à l'API.

`PeriodicInvoiceTest` doit rester au vert sans modification.

### 9.2 Vérifications manuelles

- Dans Chromium, à 1366 px et 390 px : filtres, recherche, compteur, changement de
  destinataire, les trois regroupements.
- Aperçu avant impression du relevé, sur une et plusieurs pages.
- Sur le sandbox SFEC, avec des clients fictifs : certification de deux factures
  issues d'une génération séparée.

---

## 10. Critères d'acceptation

- [ ] Pour un assureur, on facture une seule entreprise sur une période choisie.
- [ ] Pour un assureur, on facture un ou plusieurs assurés choisis.
- [ ] Pour une entreprise, on facture seulement les employés choisis.
- [ ] Pour un particulier, on facture la période choisie.
- [ ] Le choix « une facture par entreprise » crée autant de factures que
      d'entreprises, adressées à l'assureur.
- [ ] Le nombre et le montant annoncés correspondent aux factures créées, même après
      une recherche.
- [ ] On imprime le relevé d'un employé, visites déjà facturées comprises.
- [ ] Le relevé porte la mention « ce document n'est pas une facture » et ne change
      aucun solde.

---

## 11. Déploiement et exploitation

1. Déployer `develop` sur le sandbox, selon `AGENTS.md`, puis faire la recette.
2. Aucune migration et aucune donnée existante modifiée.
3. Les factures périodiques déjà créées restent identiques.
4. En cas d'erreur de regroupement, annuler les factures **non certifiées** : leurs
   visites redeviennent facturables.

---

## 12. Risques et limites connus

| Risque ou limite | Réponse |
|---|---|
| Relevé confondu avec une facture | Mention visible, sans numéro ni QR code. |
| Beaucoup de factures créées d'un coup | Nombre et montants affichés avant la validation. |
| Deux utilisateurs facturent les mêmes visites | Verrou existant : le second reçoit un message, rien n'est créé en double. |
| Visite collective impossible à répartir | Reprise en entier et signalée ; la prestation groupée crée une visite par employé. |
| Nom libre saisi de plusieurs façons | Assurés distincts ; choisir l'employé dans la liste lors de la visite. |
| Anciennes visites facturées sans facture de visite | Présentes dans le relevé ; non proposées dans cet écran de facturation. |

---

## 13. Plan d'implémentation (après validation de ce document)

1. Corriger les défauts du § 3.2, avec leurs tests.
2. `VisitBeneficiary` et filtres de `StatementService`.
3. Écran de facturation : filtres, raccourcis et sélection.
4. Factures séparées et page de résultat.
5. Relevé des prestations : service, écran, impression et génération des seules prestations non facturées (certification SFEC explicite ensuite).
6. Guide d'utilisation et nouveau § 17 de `doc/refonte-facturation-periodique.md`.
7. Suite de tests complète, Pint, `npm run build` si nécessaire, essais Chromium.
8. Fusion dans `develop`, déploiement sur le sandbox et vérifications du § 9.2.
9. Recette du client ; production sur validation explicite.

---

## 13 bis. Avancement

- Implémenté sur `feature/facturation-flexible` (24/12/2026), étapes 1 à 7.
- Tests : `FlexibleBillingTest` (16 tests) ; suite complète au vert (325 tests), dont
  `PeriodicInvoiceTest` sans modification.
- Vérifié dans Chromium à 1366 px et 390 px : filtres, recherche, compteur,
  changement de destinataire, regroupements, relevé et son impression sur plusieurs
  pages.
- Vérifié sur le sandbox SFEC avec des clients fictifs : deux factures issues d'une
  génération séparée, avec remise négociée, ont été certifiées.
- Reste à faire : recette du client sur le sandbox, puis production sur validation
  explicite.

---

## 14. Évolutions possibles (hors périmètre)

- Export Excel du relevé.
- Envoi du document par e-mail.
- Sélections enregistrées, par exemple « Société A, chaque mois ».
- Génération automatique en fin de mois.
- Répartition d'une visite collective entre ses employés.
