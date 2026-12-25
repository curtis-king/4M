# Rapport des travaux : application 4M Santé

> Date : 24 décembre 2026
> Destinataires : centre 4M et équipe du projet
> État : en ligne sur le site de test (https://sandbox.labo4m.com), **pas encore en production**

## 1. En bref

Cinq évolutions ont été livrées sur le site de test :

1. le menu, le logo et le nom de l'application se règlent sans développeur ;
2. l'administrateur choisit les champs obligatoires d'une fiche client ;
3. on peut facturer une partie seulement des visites, et imprimer un relevé détaillé ;
4. les remises sont présentées correctement sur les factures certifiées ;
5. le guide se feuillette et explique la facturation SFEC.

La mise en production attend l'accord du centre. Avant cela, deux points sont à confirmer auprès du support
de la facturation SFEC : l'homologation de l'application et la présentation des remises (§ 5).

## 2. Ce qui a été livré

### 2.1 Menu, logo et nom configurables

*Paramètres du centre → Personnaliser*

- Renommer, déplacer, masquer ou regrouper les entrées du menu, et ajouter des pages choisies dans une liste décrite.
- Changer le logo, le nom et le sous-titre. Le logo apparaît aussi à la connexion et sur les documents imprimés.
- Rétablir le menu d'origine à tout moment.
- Ajouter une page au menu ne donne jamais le droit d'y accéder.

Après les retours de l'équipe, les administrateurs voient toujours « Assureurs », et un badge
« Affichage limité » signale les entrées que certains rôles ne voient pas.

### 2.2 Champs obligatoires des clients

*Paramètres du centre → Champs des clients → Régler*

- Chaque champ est obligatoire ou facultatif, séparément pour les particuliers, les entreprises et les assureurs.
- Un avertissement s'affiche si l'on rend facultative une information nécessaire à la certification.
- Une fiche incomplète peut être enregistrée. Elle porte la mention « Incomplet pour la facturation SFEC »,
  et un filtre permet de la retrouver.
- L'application dit ce qui manque **avant** d'envoyer une facture à certifier.

**Changement à annoncer à l'accueil :** en création rapide, le téléphone d'un particulier n'est plus obligatoire,
mais l'e-mail d'une entreprise ou d'un assureur le devient.

### 2.3 Facturation flexible et facture assureur

*À facturer → Préparer la facture*, et *Factures → Facture assureur*

- Assureur : choix des entreprises, des assurés et de la période.
- Entreprise : choix des employés et de la période.
- Particulier : choix de la période, avec des raccourcis (ce mois, trimestre dernier…).
- Une seule facture par défaut, ou une par entreprise, assuré ou employé selon le destinataire.
- **Facture assureur** (25/12/2026) : `/invoices/releve/print` reprend le modèle de la
  facture de sommation, avec couverture, ticket modérateur, réduction, sous-totaux par
  entreprise/assuré et total général. Les mentions « Relevé d'information — ce document
  n'est pas une facture », « Déjà facturé (part assureur) » et « Pas encore facturé
  (part assureur) » sont retirées ; le terme « visite » est remplacé par « prestation de services ».
- **Générer et certifier la facture** crée la facture périodique numérotée depuis les
  prestations non facturées et la certifie SFEC (sandbox) ; le QR code et le N° de
  certification apparaissent sur la facture imprimée.
- **Paiement différé du ticket modérateur** (25/12/2026) : `/visits/create` permet de
  valider et facturer une prestation sans encaissement immédiat. La facture assureur
  indique alors le statut détaillé du ticket modérateur par prestation (Payé / Partiel /
  Impayé, montant encaissé, reste, date et mode si payé) et un récapitulatif par
  entreprise et en total général, mis à jour sans recertification lors d'un règlement tardif.

### 2.4 Remises sur les factures certifiées

L'équipe a constaté que le total envoyé à la facturation SFEC était déjà diminué des remises. Il est maintenant
envoyé avant remise. Exemple de la facture signalée :

| | Avant | Maintenant |
|---|---:|---:|
| Total HT | 219 000 | 292 500 |
| Remises | 73 500 | 73 500 |
| Net à payer | 219 000 | 219 000 |

Les factures déjà certifiées gardent leur ancien affichage.

### 2.5 Guide d'utilisation

*Aide → Guide d'utilisation*

- Le guide se feuillette : 14 rubriques, une feuille chacune, avec les boutons, le clavier ou le doigt.
- Une nouvelle rubrique explique la facturation SFEC en français simple : obligations, sanctions, bonnes pratiques,
  problèmes courants, vocabulaire et contacts.
- Le manuel PDF a été mis à jour (version 1.1, 32 pages).

## 3. Défauts corrigés en chemin

| Défaut | Correction |
|---|---|
| Des liens du menu menaient à une page interdite | Ils ne s'affichent plus sans les droits nécessaires |
| Des factures cochées, puis masquées par une recherche, n'étaient pas facturées | Seules les factures affichées et cochées comptent, et l'écran signale les autres |
| La sélection restait active après un changement de destinataire | Elle est vidée |
| Une facture de visite annulée était encore proposée | Elle est écartée |
| Une facture périodique annulée pouvait être rétablie alors que ses visites avaient été refacturées | Le rétablissement est refusé |
| L'import remplaçait un téléphone vide par « - », refusé à la certification | Le champ reste vide et la ligne est signalée |

## 4. Vérifications

- **Tests automatiques :** 328 tests, tous réussis.
- **Navigateur :** les parcours principaux ont été testés dans Chromium, sur ordinateur et en format mobile.
- **Facturation SFEC :** des factures fictives ont été certifiées sur la plateforme d'essai. Elles n'ont aucune valeur fiscale.
- **Site de test :** les pages concernées ont été ouvertes après les mises en ligne, avec les rôles concernés.

L'équipe du centre a testé les champs des clients, le menu et la facturation. Ses retours ont été traités.
La version feuilletable du guide reste à tester par l'équipe.

## 5. À décider ou à confirmer

### Avant la mise en production

| Sujet | Pourquoi | Qui |
|---|---|---|
| **Homologation de l'application** | Le décret n° 2026-101 exige un logiciel de facturation homologué (art. 4) et prévoit des sanctions sinon (art. 25). La situation de l'application n'est pas connue. | Centre 4M et éditeur, auprès du support : 06 134 08 08 |
| **Total envoyé avant remise** | La plateforme d'essai l'accepte, mais ne contrôle pas ces montants. L'exemple de sa documentation est différent. | Support de la facturation SFEC |
| **Accord de mise en production** | Aucun de ces travaux n'est sur labo4m.com. | Centre 4M |
| **Mots de passe** | Un mot de passe administrateur simple a été communiqué pendant les échanges. Le changer sur le site de test, et en production s'il y est utilisé. | Administrateur |

### Ensuite

- **Factures certifiées avec une erreur :** il faut un « avoir », que l'application ne sait pas encore émettre.
  C'est la prochaine évolution conseillée.
- **Bouton « Réparer les accès » :** il enregistre les paramètres au lieu de réparer les accès. Il n'est pas corrigé.
- **Relevé détaillé pour la secrétaire :** elle n'y a pas accès. Le droit nécessaire permet aussi de certifier une facture :
  il faudrait créer un droit séparé.
- **Montant de l'amende (50 millions de FCFA) :** il vient de trois publications concordantes. Le Journal officiel n'a pas pu
  être consulté directement : à confirmer par le comptable.
- **Fichiers `PENTEST_*.md` :** présents dans le dépôt du serveur de production. Vérifier qu'ils ne sont pas accessibles
  depuis le web.

## 6. Informations techniques

| Travail | Branche | Fusion dans `develop` |
|---|---|---|
| Menu et identité | `feature/menu-configurable` | `08d4068`, `0bc56ae`, `d5c99bd`, `aa250bb` |
| Champs des clients | `feature/champs-clients` | `a327dd5` |
| Libellé « la facturation SFEC » | `fix/libelle-facturation-sfec` | `51da5d0` |
| Facturation flexible et relevé | `feature/facturation-flexible` | `14b902a` |
| Total avant remise | `fix/sfec-total-brut` | `d466a3f` |
| Guide et sensibilisation | `feature/guide-sfec` | `30c0b5f` |
| Guide feuilletable | `feature/guide-feuilletable` | `bc9d794` |

- **Emplacements :** `develop` est identique sur GitHub et sur le site de test. La production est restée à `8529a28` (22 décembre).
- **Mise en production :** la fusion de `develop` dans la branche de production, simulée le 24 décembre, ne crée aucun conflit.
  Trois migrations sont à appliquer : brouillons de formulaires (travail antérieur), apparence et champs des clients.
  Sauvegarder la base avant.
- **Documents détaillés :** `menu-et-identite-configurables.md`, `champs-clients-configurables.md`,
  `facturation-flexible.md`, `sensibilisation-sfec.md` et `refonte-facturation-periodique.md` (§ 16 à 18), dans `doc/`.
