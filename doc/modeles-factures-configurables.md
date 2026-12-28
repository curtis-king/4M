# Modèles de factures configurables

> Statut : **validée le 28/12/2026 — implémentation en cours, lot par lot** (voir § 13 bis)
> Date : 28 décembre 2026
> Périmètre : factures et relevés imprimés de l'application 4M (Laravel 13 / PHP 8.3)
> Objet : permettre à un administrateur de modifier les désignations, les blocs et leur
> emplacement sur chaque type de facture, sans intervention technique.
> S'appuie sur : `doc/refonte-facturation-periodique.md` (§ 14 et § 22),
> `doc/facturation-flexible.md` (§ 5.2) et `doc/menu-et-identite-configurables.md`
> (écran de paramètres).

---

## 1. Contexte et objectif

Le 26/12/2026, la cliente a annoté une facture imprimée : titre à changer, colonnes à
renommer, tableau « Situation du ticket modérateur » à retirer. Chaque remarque a
demandé une modification du code et un déploiement.

L'objectif est qu'un administrateur fasse ces changements lui-même :

- modifier les **désignations** (titre, colonnes, totaux, mentions, signature) ;
- **ajouter, supprimer et remettre** des blocs, dont le tableau du ticket modérateur ;
- changer l'**emplacement** des blocs, puis des colonnes ;
- ajouter des **textes libres** ;
- le faire séparément pour chaque type de facture.

### Ce que le système n'est pas

- Ce n'est **pas** un moteur de calcul : aucun montant ni aucune règle du § 14 n'est touché.
- Ce n'est **pas** une modification de la facturation SFEC : la requête envoyée est inchangée.
- Ce n'est **pas** un éditeur libre façon Word : on assemble des blocs connus, pour ne
  casser ni l'impression ni les mentions obligatoires.
- Ce n'est **pas** un renommage des écrans : seuls les documents imprimés suivent le modèle.

---

## 2. Décisions

### 2.1 Décisions validées (28/12/2026)

| Sujet | Décision |
|---|---|
| Principe | Un modèle modifiable, associé à chaque type de facture. |
| Blocs | On peut en **ajouter** et en **supprimer**. |
| Ticket modérateur | Le tableau est absent par défaut et peut être remis quand le besoin se présente. |
| Libellé de la part patient | « Acompte (part patient) ». |
| Méthode | Document d'abord, puis travail découpé en lots. |

### 2.2 Choix proposés

| Sujet | Choix |
|---|---|
| Accès | Permission existante `manage settings`. |
| Portée | Un modèle par type de facture, pas par client. |
| Réorganisation | Boutons « Monter » / « Descendre », comme pour le menu : clavier et mobile, aucune dépendance nouvelle. |
| Sans réglage | Factures identiques à celles d'aujourd'hui. |
| Factures certifiées | Elles gardent le modèle en vigueur à leur certification. |
| Retour en arrière | « Rétablir le modèle d'origine », type par type. |

### 2.3 Points tranchés (28/12/2026)

| # | Question | Décision |
|---|---|---|
| 1 | Quels blocs sont impossibles à supprimer ? | Ceux marqués « obligatoire » au § 4.1 ; liste à faire confirmer par le comptable. |
| 2 | Les documents non certifiés suivent-ils toujours le dernier modèle ? | Oui, y compris lors d'une réimpression. |

---

## 3. Situation actuelle

Les textes et l'ordre des blocs sont écrits dans trois vues :

| Vue | Document |
|---|---|
| `invoices/print.blade.php` | Toute facture enregistrée |
| `invoices/_statement_print.blade.php` | Tableau des factures périodiques, inclus dans la précédente |
| `invoices/report/print.blade.php` | Aperçu et relevé des prestations |

Conséquences :

- un même texte est à changer à plusieurs endroits ;
- une facture certifiée réimprimée prend les nouveaux textes, et diffère donc du
  document déjà remis ;
- le tableau du ticket modérateur, retiré le 28/12/2026, n'existait que sur l'aperçu,
  pas sur la facture enregistrée.

---

## 4. Ce qui est modifiable

### 4.1 Blocs

| Bloc | Statut | Types |
|---|---|---|
| Date et référence | Obligatoire | Tous |
| Client et références de facturation | Obligatoire | Tous |
| Objet de la facture | Facultatif | Tous |
| Tableau des prestations | Obligatoire | Tous |
| Totaux | Obligatoire | Tous |
| Certification SFEC | Obligatoire | Tous |
| Paiement et signature | Facultatif | Tous |
| Situation du ticket modérateur | Facultatif, absent par défaut | Factures d'une période et relevé |
| Texte libre (titre, texte, position, cadre) | Ajoutable plusieurs fois | Tous |
| Ligne de séparation | Ajoutable plusieurs fois | Tous |

Un bloc obligatoire se déplace mais ne se supprime pas. L'en-tête (logo, identité et NIU
du centre, titre, numéro) reste en haut.

### 4.2 Éléments à afficher ou masquer

- Factures d'une période et relevé : colonnes Date, Couverture et Acompte ; mention
  Payé / Partiel / Impayé de chaque ligne ; ligne d'acompte sous le sous-total ; mention
  de bas de page.
- Factures patient et simple : colonnes Remise et Prise en charge.
- Partout : caducée, bon, état du paiement, logo ISO, mode de paiement, observations,
  adresse IP, signature.

Masquer une colonne ne change pas les totaux.

### 4.3 Désignations

Titre, cartouches, colonnes, totaux, tableau du ticket modérateur, mode de paiement,
mentions et signature. Un champ vide garde le texte d'origine, affiché en gris.

---

## 5. Types de factures

| Modèle | S'applique à | Titre d'origine |
|---|---|---|
| Facture de vente | Facture d'une période adressée à un assureur, et son aperçu | FACTURE DE VENTE |
| Facture entreprise | Facture d'une période adressée à une entreprise, et son aperçu | FACTURE ENTREPRISE |
| Facture patient | Facture de visite | FACTURE PATIENT |
| Facture simple | Autres factures, dont le contrôle alimentaire | FACTURE |
| Relevé des prestations | Relevé imprimé quand tout est déjà facturé | RELEVÉ DES PRESTATIONS |

---

## 6. Expérience utilisateur

Écran **Paramètres du centre › Modèles de factures** :

1. choisir le type de facture ;
2. **Blocs** : Monter, Descendre, Supprimer, Modifier (textes libres), et
   « Ajouter un bloc » avec la liste des blocs disponibles ;
3. **Colonnes et éléments affichés** : cases à cocher ;
4. **Désignations** : un champ par texte ;
5. **Aperçu** à côté, mis à jour pendant la saisie, avec des données fictives ;
6. **Enregistrer le modèle** ou **Rétablir le modèle d'origine** (avec confirmation).

Une mention signale les modifications non enregistrées. Après un refus, la saisie est conservée.

**Exemple : le tableau du ticket modérateur.** « + Situation du ticket modérateur » le
remet, « Monter » le place où l'on veut, « Supprimer » le retire. Aucun déploiement.

---

## 7. Modèle de données et architecture

### 7.1 Stockage

| Colonne | Contenu |
|---|---|
| `company_settings.invoice_templates` (JSON, vide par défaut) | Réglages par type ; vide = modèle d'origine |
| `invoices.print_template` (JSON, vide par défaut) | Modèle et type de facture figés à la certification |

Forme d'un modèle :

```json
{
  "labels": {"title": "FACTURE DE VENTE"},
  "hidden": ["print_ip"],
  "blocks": [{"type": "meta"}, {"type": "text", "title": "", "body": "Merci.", "align": "left", "boxed": false}]
}
```

Seuls les textes différents de l'origine sont enregistrés.

### 7.2 Classes

- `App\Support\InvoiceTemplate` : catalogue des types, blocs, éléments et désignations ;
  lecture et nettoyage d'un réglage. Un réglage abîmé ne peut pas retirer un bloc obligatoire.
- `App\Support\InvoiceTemplateSample` : données fictives de l'aperçu, sans accès à la base.
- `App\Http\Controllers\InvoiceTemplateController` : écran, enregistrement, aperçu, rétablissement.
- `VisitReportService::ticketSummary()` : totaux du ticket modérateur d'une facture enregistrée.
- `Invoice::storeSfecCertification()` : fige le modèle.

### 7.3 Routes

Sous `/settings`, permission `manage settings` :

| Méthode | Adresse | Rôle |
|---|---|---|
| GET | `/modeles-factures` et `/modeles-factures/{type}` | Écran |
| PUT | `/modeles-factures/{type}` | Enregistrer |
| DELETE | `/modeles-factures/{type}` | Rétablir l'origine |
| POST | `/modeles-factures/{type}/apercu` | Aperçu, sans écriture |

### 7.4 Validation et sécurité

- Types, blocs, éléments et désignations limités au catalogue ; longueurs limitées.
- Blocs obligatoires contrôlés sur le serveur, pas seulement à l'écran.
- Textes libres toujours échappés : aucun HTML ni script accepté.
- Enregistrer un type ne modifie jamais les autres.

---

## 8. Fichiers concernés

- **Nouveaux :** les trois classes du § 7.2, une migration,
  `settings/invoice-templates.blade.php`, `invoices/_template_block.blade.php`,
  `invoices/_ticket_summary.blade.php`, `tests/Feature/InvoiceTemplateTest.php`.
- **Modifiés :** les trois vues du § 3, `Invoice`, `CompanySetting`, `VisitReportService`,
  `PageCatalog`, `Navigation`, `settings/edit.blade.php`, `routes/web.php`, le guide.

---

## 9. Tests prévus

### 9.1 Automatiques

- Sans réglage, chaque type de facture est identique à l'actuel.
- Chaque type : écran, aperçu sans écriture, tous les éléments masqués.
- Un modèle ne s'applique qu'à son type ; le rétablissement ne touche pas les autres.
- Bloc du ticket modérateur ajouté, déplacé, supprimé, avec des montants justes sur une
  facture enregistrée.
- Refus : bloc obligatoire absent, bloc en double, bloc inconnu, texte trop long, envoi illisible.
- Facture certifiée : garde son modèle ; certifiée avant les modèles : garde l'origine.
- Texte libre contenant du HTML : échappé.
- Accès refusé sans `manage settings`.

### 9.2 Vérifications manuelles

- Dans Chromium, à 1366 px et 390 px : ajout, déplacement, suppression, aperçu, enregistrement.
- Impression PDF d'une facture longue : en-têtes répétés, lignes non coupées.
- Sur le site de test : reproduction des remarques de la cliente depuis l'écran seul.

---

## 10. Critères d'acceptation

- [ ] La cliente change le titre de la facture de vente sans intervention technique.
- [ ] Elle supprime le tableau du ticket modérateur, puis le remet.
- [ ] Elle ajoute un texte libre et le place où elle veut.
- [ ] Elle ne peut pas supprimer un bloc obligatoire.
- [ ] Elle voit le résultat avant d'enregistrer et peut revenir à l'origine.
- [ ] Une facture déjà certifiée se réimprime à l'identique.
- [ ] Les montants et la requête SFEC sont inchangés.

---

## 11. Déploiement et exploitation

1. Déployer `develop` sur le sandbox uniquement, puis faire la recette.
2. La migration ajoute deux colonnes vides : rien ne change tant qu'aucun modèle n'est réglé.
3. Au 28/12/2026, `sandbox.labo4m.com` est servi par `~/repositories/4M-develop`, et non
   par `4M-sandbox` comme l'indique `AGENTS.md` : à corriger dans `AGENTS.md` ou sur le serveur.
4. Les modèles du sandbox ne sont pas copiés en production : ils seront à ressaisir.
5. Production sur validation explicite.

---

## 12. Risques et limites connus

| Risque ou limite | Réponse |
|---|---|
| Une mention légale supprimée ou renommée par erreur | Blocs obligatoires verrouillés, liste à valider par le comptable, retour à l'origine. |
| Régression sur les factures actuelles | Comparaison automatique avant / après, lot par lot. |
| Texte d'origine changé plus tard dans le code | Il changerait aussi les factures certifiées non réglées : passer par l'écran. |
| « Acompte » alors que rien n'est encaissé | La mention Payé / Impayé reste visible, sauf si elle est masquée. |
| Logo et coordonnées du centre | Non figés à la certification, comme aujourd'hui. |

---

## 13. Plan d'implémentation (après validation de ce document)

Un lot à la fois sur `feature/moteur-factures`. Chaque lot se termine par ses tests, un
commit, la mise à jour du § 13 bis et un court compte rendu, avant de passer au suivant.

| Lot | Contenu | Terminé quand |
|---|---|---|
| **1. Socle** | Catalogue, migration, lecture et nettoyage d'un réglage | Tests du catalogue au vert ; aucun changement visible |
| **2. Impression** | Les trois vues lisent le modèle ; bloc du ticket modérateur et textes libres | Factures identiques à l'actuel sans réglage |
| **3. Écran** | Blocs, éléments, désignations, aperçu, rétablissement | Parcours vérifié dans Chromium |
| **4. Certification** | Modèle figé sur la facture certifiée | Réimpression identique après changement de modèle |
| **5. Mise en service** | Guide, suite complète, fusion dans `develop`, sandbox | Recette de la cliente |
| **6. Emplacements fins** | Ordre et largeur des colonnes, blocs côte à côte | Après la recette du lot 5 |

---

## 13 bis. Avancement

- 28/12/2026 : corrections de la cliente (titre, colonnes, tableau retiré, aperçu sans
  double facturation) en ligne sur le site de test, hors de ce moteur (commit `ba01e7e`).
- 28/12/2026 : un **brouillon de code** a été écrit avant ce document, sur
  `feature/moteur-factures`, sans commit ni déploiement. Il couvre l'essentiel des lots 1 à 4.
  Il sera relu et livré lot par lot selon ce plan, et corrigé là où il s'en écarte.
- État de ce brouillon : 11 documents comparés, identiques à l'actuel sans réglage ;
  l'écran d'édition n'a **pas encore** été vérifié dans un navigateur ; la suite de tests
  est à relancer après la dernière correction de route.
- 28/12/2026 : document validé. **Lot 1 (socle) livré** : `InvoiceTemplate`, migration
  `2026_12_28_000001_add_invoice_templates`, colonne `invoice_templates` de
  `CompanySetting`, tests `InvoiceTemplateCatalogTest`. Aucune facture ne lit encore le
  modèle : rien ne change à l'impression.
- 28/12/2026 : **Lot 2 (impression) livré** : les trois vues lisent le modèle ; bloc du
  ticket modérateur (aperçu et facture enregistrée), textes libres et séparations.
  Sans réglage, 11 documents comparés avant / après : identiques. Sur une ancienne
  facture sans visites liées, le bloc du ticket modérateur ne s'affiche pas. Pas encore
  d'écran : un modèle ne se règle qu'à partir du lot 3.
- 28/12/2026 : **Lot 3 (écran) livré** : blocs, éléments, désignations, aperçu et
  rétablissement ; accès depuis « Paramètres du centre » et le catalogue du menu.
  Vérifié dans un navigateur Chromium à 1366 px et 390 px avec une base jetable : ajout,
  aperçu, enregistrement, suppression, rétablissement, sans erreur JavaScript.
  Reste à vérifier au lot 5 : impression PDF d'une facture longue.
- 28/12/2026 : **Lot 4 (certification) livré** : `Invoice::storeSfecCertification()`, seul
  point de certification, fige le modèle et le type de facture. Une certification refusée
  ne fige rien. Réimpression comparée avant / après changement de modèle : identique.
- 28/12/2026 : **Lot 5 (mise en service), partie locale** : rubrique « Modèles de factures »
  du guide avec capture. Impression PDF vérifiée sur 90 prestations (un patient, puis 30
  patients), aperçu et facture enregistrée : toutes les lignes présentes et dans l'ordre,
  en-têtes répétés, aucune ligne coupée. Défaut antérieur au moteur corrigé à cette
  occasion : la cellule du patient (`rowspan`) empêchait de couper son tableau, qui sautait
  en page 2 en laissant la première presque vide.
- 28/12/2026 : **Lot 5 déployé sur le site de test** (`develop`, `9e3b5c6`), après sauvegarde
  de sa base. Les 69 factures existantes gardent un contenu identique avant / après ; les
  5 écrans de modèles, le guide et l'impression répondent, sans nouvelle erreur au journal.
  **En attente : recette de la cliente**, puis accord avant la production et le lot 6.

---

## 14. Évolutions possibles (hors périmètre)

- Modèle propre à un client (par exemple un assureur).
- Devis, balances et autres documents imprimés.
- Couleurs et polices.
- Historique des versions d'un modèle.
