# Modifier un service depuis une visite groupée

> Statut : **validée et en ligne sur le site de test le 28/12/2026 — recette de la cliente en attente** (voir § 13 bis)
> Date : 28 décembre 2026
> Périmètre : écran de création d'une visite groupée (Laravel 13 / PHP 8.3)
> Objet : proposer « Modifier » et « Nouvel onglet » sous chaque service choisi, comme
> dans la visite simple.
> S'appuie sur : `doc/prestation-groupee-technique.md`.

---

## 1. Contexte et objectif

Dans une visite simple, une facture ou un devis, deux liens apparaissent sous le service
choisi : **✎ Modifier** (correction rapide dans une fenêtre) et **↗ Nouvel onglet** (fiche
complète). La visite groupée ne les a pas : pour corriger un nom ou un prix, il faut quitter
la saisie de tous les employés.

Objectif : retrouver ces deux liens dans « Prestations / examens de cet employé ».

## 2. Décisions

| Sujet | Décision proposée |
|---|---|
| Emplacement | Sous le service choisi, sur chaque ligne de chaque employé |
| Fonctionnement | Le même que dans la visite simple, avec le même code |
| Droit | `manage services`, comme ailleurs ; sans ce droit, les liens sont absents |
| Prix déjà saisi à la main | **Conservé** (§ 5) |
| Libellé libre | Pas de lien : aucun service du catalogue n'y est rattaché |

## 3. Situation actuelle

- Les formulaires simples partagent `servicePickerMixin` (`service-picker-scripts`), la
  fenêtre `service-picker-modal` et les liens de `service-picker-field`.
- `visits/grouped-create.blade.php` a sa propre recherche de service, sans ce code : ses
  lignes sont rangées par employé, alors que le code partagé attend une seule liste.
- Les routes, les droits et l'enregistrement existent déjà (`services.quick-update`,
  `services.edit`, `services.options`).
- Il n'existe pas d'écran de modification groupée : une visite se modifie ensuite seule, dans
  `visits/edit`, qui a déjà les liens.

## 4. Expérience utilisateur

1. L'utilisateur choisit un service : les deux liens apparaissent dessous.
2. **Modifier** ouvre la fenêtre « Corriger le service sélectionné » (nom, code, catégorie,
   prix). Après l'enregistrement, le lien affiche brièvement « ✓ Modifié ».
3. **Nouvel onglet** ouvre la fiche complète. Après l'enregistrement, l'onglet se ferme et la
   visite groupée se met à jour.
4. Tous les employés qui ont ce service sont mis à jour en même temps. Le reste de la saisie
   ne bouge pas.

## 5. Règles

- La correction porte sur le **catalogue** : elle vaut pour les prochaines saisies de tous les
  utilisateurs. Les visites et factures déjà enregistrées ne changent pas.
- Une ligne suit le nouveau nom et le nouveau prix **seulement si** elle portait encore ceux du
  catalogue. Un prix négocié, saisi à la main, est conservé.
- Le code partagé remplace aujourd'hui le prix dans tous les cas, y compris au simple retour
  sur l'onglet. La visite groupée ne reprendra pas ce comportement. Les autres formulaires ne
  sont pas modifiés ici (§ 14).
- Quantités, remises, employés et totaux : règles de calcul inchangées.

## 6. Architecture

- `groupedVisitForm()` reprend `servicePickerMixin`. `pickerItems()` y renvoie les lignes de
  tous les employés à la suite, ce qui suffit au code partagé pour toutes les mettre à jour.
- L'ouverture de la fenêtre ou de l'onglet retrouve la ligne à partir de l'employé et de son
  rang.
- La règle de prix du § 5 est une option du code partagé, inactive par défaut : les factures,
  devis et visites simples gardent leur comportement.

## 7. Modèle de données

Aucune migration, aucune nouvelle route, aucun nouveau droit.

## 8. Fichiers concernés

| Fichier | Changement |
|---|---|
| `resources/views/visits/grouped-create.blade.php` | Liens, fenêtre, reprise du code partagé |
| `resources/views/components/service-picker-scripts.blade.php` | Option « conserver le prix saisi » |
| `tests/Feature/ServicePickerEditTest.php` | Présence des liens et de la fenêtre selon le droit |

## 9. Tests prévus

- Liens et fenêtre présents avec `manage services`, absents sans ce droit.
- Navigateur, base jetable, deux employés avec le même service : modification rapide, puis
  par nouvel onglet ; les deux lignes suivent.
- Prix saisi à la main conservé après une modification et après un retour sur l'onglet.
- Totaux justes et enregistrement de la visite toujours bons ; brouillon : voir § 13 bis.
- Non-régression : visite simple, facture et devis ; suite complète.

## 10. Critères d'acceptation

- Les deux liens se comportent comme dans la visite simple.
- Aucune donnée déjà saisie dans la visite groupée n'est perdue.

## 11. Déploiement et exploitation

Sandbox d'abord, sans migration ; production sur validation explicite.

## 12. Risques et limites connus

| Risque | Réponse |
|---|---|
| Changer un prix du catalogue en pensant ne changer que la visite | La colonne « Prix unit. » sert à cela ; la fenêtre est réservée au droit `manage services` |
| Régression des autres formulaires, qui partagent le code | Option inactive par défaut, essai de chacun |

## 13. Plan d'implémentation (après validation de ce document)

| Lot | Contenu | Terminé quand |
|---|---|---|
| **1. Liens** | Modifier et Nouvel onglet dans la visite groupée, tests | Parcours du § 9 vérifié dans un navigateur |
| **2. Mise en service** | Fusion dans `develop`, sandbox | Recette de la cliente |

## 13 bis. Avancement

- 28/12/2026 : document rédigé, puis validé.
- 28/12/2026 : **Lot 1 (liens) livré.** Parcours vérifié dans un navigateur, base jetable, deux
  employés : fenêtre, touche Entrée (enregistre le service, pas la visite), nouvel onglet qui
  se ferme seul, prix saisi à la main conservé, totaux et visite enregistrée justes. Visite
  simple, facture et devis : comportement inchangé.
- **Défaut antérieur constaté, non corrigé ici** : le brouillon automatique ne garde rien, dans
  la visite groupée comme dans la visite simple, la facture et le devis. `form-drafts.js`
  appelle `collect` sans le contexte du formulaire : l'état relevé est toujours vide. Le point
  « brouillon » du § 9 n'est donc pas vérifiable avant cette correction, à traiter à part.
- 28/12/2026 : **Lot 2 (mise en service)** : fusion dans `develop`, avec le journal d'activité
  déjà présent sur le site de test, puis déploiement sur ce site (`e79ea21`), sans migration.
  Liens présents avec le droit `manage services`, absents sans ce droit. Reste la recette.

## 14. Évolutions possibles (hors périmètre)

- Conserver aussi le prix saisi à la main dans la visite simple, les factures et les devis.
- Créer un nouveau service sans quitter la saisie.
- Réparer le brouillon automatique (§ 13 bis).
