# Design.md — Système de design LABO 4M

> Référence visuelle et rédactionnelle de l'application de gestion du
> **Centre 4M de Santé du Diagnostic et de l'Expertise** (Pointe-Noire, Congo).
> Version 1.0 — 18 décembre 2026.
> À lire avant toute création ou modification d'écran. Les règles métier
> (calculs, SFEC) sont décrites dans `AGENTS.md` et
> `doc/refonte-facturation-periodique.md`, pas ici.

---

## 1. Pour qui on dessine

### 1.1 Le centre

- **Laboratoire d'analyses médicales et centre médical** : biologie (biochimie,
  hématologie, sérologie, hormonologie…), anatomopathologie, examens
  toxicologiques, et **contrôle alimentaire** (analyses microbiologiques,
  chimiques et physico-chimiques de produits et d'eaux). Le catalogue compte
  environ 600 examens.
- **Certifié ISO 9001 (Bureau Veritas)** : la traçabilité, la rigueur
  documentaire et la reproductibilité font partie de l'identité du centre.
  L'interface doit *montrer* cette rigueur : qui a fait quoi, quand, avec quel
  statut.
- **Clientèle mixte** : patients particuliers payant au comptoir, entreprises
  (Airtel, Ecobank, Bralico…) qui envoient leurs employés pour des bilans, et
  assureurs qui prennent en charge une part (80 %, 85 %…) facturée chaque mois.
- **Facturation légale** en FCFA (XAF), certifiée **SFEC**, exportée vers **Sage**.

### 1.2 Les utilisateurs

| Profil | Moment d'usage | Ce qui compte pour lui |
|---|---|---|
| **Secrétaire d'accueil** | En continu, patient en face, file d'attente | Enregistrer une visite en moins d'une minute, encaisser le ticket modérateur, imprimer. Aucun jargon comptable. |
| **Comptable** | Par séries, en fin de journée ou de mois | Factures périodiques des assureurs et entreprises, paiements, relances, export Sage, certification SFEC. Des chiffres justes et vérifiables. |
| **Direction / administrateur** | Quelques fois par jour | Vue d'ensemble : activité du jour, chiffre d'affaires, impayés, stock. Gestion des utilisateurs et des paramètres. |

### 1.3 Contraintes de terrain

- **Postes de bureau partagés**, écrans souvent **1366 × 768** : tout écran clé
  doit tenir sans défilement horizontal à cette largeur.
- **Connexion variable et coupures de courant** : pages légères, aucune ressource
  externe indispensable (polices locales), et la saisie longue ne se perd pas
  (brouillon conservé).
- **Impression A4 quotidienne** : factures, tickets, devis, relevés. Une facture
  est un document officiel, son rendu imprimé compte autant que l'écran.
- **Moyens de paiement locaux** : espèces, Mobile Money (MTN MoMo, Airtel Money),
  virement, chèque.
- Usage **100 % en français**, formats congolais (voir § 6).

---

## 2. Principes

1. **Une tâche, une porte.** Chaque travail a un seul point d'entrée évident. Si
   deux boutons mènent au même résultat, on en supprime un.
2. **Le patient avant le document.** On part de la personne et de la visite, la
   facture en découle. L'utilisateur ne choisit jamais « quel type de document
   créer » avant d'avoir dit pour qui et pour quoi.
3. **Dire où l'on est.** Titre explicite, fil d'Ariane, menu avec libellés,
   statut visible. On ne se perd pas dans un outil qui nomme les choses.
4. **Les mots du métier, pas ceux du code.** « Patient », « Visite »,
   « Examen », « Part assurance », « Reste à payer ». Jamais « agent non
   référentiel », « destinataire SFEC » ou « mode de désignation ».
5. **Calme et précision.** Un fond clair, peu de couleurs, des chiffres alignés.
   La couleur sert à signaler un état, pas à décorer.
6. **Rien d'irréversible sans le dire.** Certification SFEC, annulation,
   suppression : une confirmation qui nomme l'objet et ses conséquences.
7. **Montrer seulement ce qui est permis.** Une action qu'on ne peut pas faire
   n'est pas affichée (droits, facture certifiée, visite facturée).

---

## 3. Identité visuelle

### 3.1 Marque

- **Logo laboratoire** : verrerie blanche sur fond **vert**. C'est le symbole
  principal de l'application.
- **Médaille caducée** : caducée **rouge** sur médaille argentée. Elle sert
  d'élément d'identité médicale, sur les documents imprimés et la page de
  connexion.
- **Nom complet** : « Centre 4M de Santé du Diagnostic et de l'Expertise ». Nom
  court dans l'interface : **« 4M Santé »**.
- **Logo ISO 9001 Bureau Veritas** : seulement sur les documents imprimés et la
  page de connexion.
- À faire : **vectoriser les logos** (SVG). Les PNG actuels (180 px, scannés)
  sont flous à l'impression.

### 3.2 Couleurs

La couleur principale de l'interface est le **vert du logo**. Le bleu Tailwind
actuel disparaît. Le rouge du caducée reste une couleur d'**identité** : il
n'est jamais utilisé pour un bouton ni pour un statut, afin de ne pas être
confondu avec une erreur.

#### Vert « 4M » (`brand`), couleur d'action

| Jeton | Hex | Usage |
|---|---|---|
| `brand-50` | `#EEF8F2` | Fond d'élément actif (menu, onglet), survol de ligne |
| `brand-100` | `#D6EFE0` | Fond de badge, surbrillance |
| `brand-200` | `#AEDFC2` | Bordure de focus douce |
| `brand-300` | `#7CC89E` | Illustrations, graphiques |
| `brand-400` | `#46AC77` | Graphiques |
| `brand-500` | `#21935B` | Icônes actives |
| **`brand-600`** | **`#17854F`** | **Bouton principal, liens.** Contraste 4,7:1 sur blanc (AA) |
| `brand-700` | `#136A40` | Survol du bouton principal, texte de lien sur fond teinté |
| `brand-800` | `#125535` | Texte fort sur `brand-50` |
| `brand-900` | `#10452C` | Titres de documents imprimés |

#### Rouge caducée (`seal`), identité uniquement

| Jeton | Hex | Usage |
|---|---|---|
| `seal-600` | `#C8102E` | Filet d'en-tête des documents imprimés, médaille. Jamais dans l'interface interactive. |

#### Neutres (`ink`), base de l'interface

| Jeton | Hex | Usage |
|---|---|---|
| `ink-0` | `#FFFFFF` | Cartes, champs |
| `ink-25` | `#F7F8F7` | Fond d'application |
| `ink-100` | `#ECEEEC` | Séparateurs, fonds d'en-tête de tableau |
| `ink-200` | `#DADDDA` | Bordures de champ |
| `ink-400` | `#9AA19C` | Placeholders, icônes inactives |
| `ink-600` | `#5B635E` | Texte secondaire, libellés |
| `ink-900` | `#1A201C` | Texte principal, titres |

Les neutres sont très légèrement verdis pour s'accorder à la marque. N'utilisez
pas de `gray-*` Tailwind brut.

#### Couleurs sémantiques, réservées aux états

| Rôle | Texte | Fond | Signification |
|---|---|---|---|
| `success` | `#15703F` | `#E7F6EC` | Payée, réalisée, conforme, certifiée |
| `warning` | `#9A5B00` | `#FFF4DB` | À facturer, partiel, en attente, stock bas |
| `danger` | `#B42318` | `#FDECEA` | Impayée échue, annulée, non conforme, erreur |
| `info` | `#1F5FA8` | `#E8F1FB` | **Part assurance**, planifiée, information |
| `patient` | `#B54708` | `#FEF0E6` | **Part patient / ticket modérateur** |
| `neutral` | `#5B635E` | `#ECEEEC` | Brouillon, inactif |

La paire **bleu = assurance / orangé = patient** est déjà comprise par les
utilisateurs sur la fiche facture. Elle s'applique partout : fiche visite,
facture, relevé, ticket imprimé, graphiques.

**Règle** : jamais plus de **deux couleurs vives** dans une même zone. Une couleur
d'état est toujours accompagnée d'un libellé ou d'une icône (daltonisme).

### 3.3 Typographie

- **Police : Inter**, **auto-hébergée** dans `public/fonts` (fini
  `fonts.bunny.net`), graisses 400, 500, 600 et 700. Repli :
  `system-ui, "Segoe UI", Roboto, Arial, sans-serif`.
- **Chiffres tabulaires** (`font-variant-numeric: tabular-nums`, classe
  `tabular-nums`) pour tous les montants, quantités, dates et numéros.

| Style | Taille / interligne | Graisse | Usage |
|---|---|---|---|
| `display` | 28 / 36 | 700 | Montant clé d'un KPI |
| `h1` | 22 / 30 | 600 | Titre de page |
| `h2` | 17 / 26 | 600 | Titre de carte ou de section |
| `h3` | 15 / 22 | 600 | Sous-section, titre de groupe |
| `body` | 14 / 22 | 400 | Texte courant, cellules |
| `label` | 13 / 18 | 500 | Libellés de champ |
| `caption` | 12 / 16 | 400 | Aides, métadonnées |
| `overline` | 11 / 16 | 600, majuscules, interlettrage +0,06em | En-têtes de tableau, titres de groupe du menu |

Pas de texte en dessous de **12 px** à l'écran (aujourd'hui : 10 px dans le menu).
Les majuscules restent réservées aux `overline` et aux numéros de documents.

### 3.4 Espacements, formes, ombres

- **Grille de 4 px** : 4, 8, 12, 16, 20, 24, 32, 40, 48.
- **Rayons** : 6 px (champs, boutons, badges), 10 px (cartes), 9999 px (puces).
  Moins arrondi qu'aujourd'hui (`rounded-xl` partout), pour un rendu plus sobre
  et plus « document ».
- **Ombres** : une seule pour les cartes (`0 1px 2px rgb(16 24 20 / .06)`), une
  pour les éléments flottants (menus, modales). Les cartes se distinguent du fond
  par la bordure `ink-100` plutôt que par l'ombre.
- **Densité** : hauteur de ligne de tableau 44 px (confort) ou 36 px (mode compact
  pour les listes comptables).

### 3.5 Icônes

- **Heroicons Outline 24 px, trait 1,5**, une seule famille (aujourd'hui, Lucide
  et Heroicons se mélangent).
- Une icône par concept, toujours la même :

| Concept | Icône |
|---|---|
| Aujourd'hui | `home` |
| Visites | `clipboard-document-list` |
| Patients | `user` |
| Entreprises | `building-office-2` |
| Assureurs | `shield-check` |
| Factures | `document-text` |
| Encaissements | `banknotes` |
| Devis | `document-duplicate` |
| Catalogue d'examens | `beaker` |
| Stock et réactifs | `archive-box` |
| Comptabilité | `calculator` |
| Administration | `cog-6-tooth` |

- Une icône seule (sans texte) est permise uniquement dans les actions de ligne
  de tableau, avec un `aria-label` et une infobulle.

---

## 4. Mise en page

### 4.1 Gabarit d'application

```
┌───────────┬────────────────────────────────────────────────────┐
│  4M Santé │ Fil d'Ariane                Recherche     🔔  (AB) │
│           ├────────────────────────────────────────────────────┤
│ Menu      │ Titre de page                [Secondaire] [Principal]│
│ avec      │ Sous-titre / statut                                │
│ libellés  │                                                    │
│ (240 px)  │ Contenu (largeur max. 1280 px)                     │
│           │                                                    │
│ Profil    │                                                    │
└───────────┴────────────────────────────────────────────────────┘
```

- **Menu latéral ouvert par défaut, avec libellés** (240 px). Il est repliable
  manuellement en icônes (64 px), le choix étant mémorisé. On n'ouvre plus le
  menu au survol.
- En dessous de 1024 px, le menu devient un tiroir, ouvert par un bouton ☰.
- **Barre supérieure** : fil d'Ariane à gauche, recherche globale (raccourci `/`),
  notifications, profil.
- **En-tête de page** : titre (h1), statut éventuel (badge), puis à droite
  **un seul bouton principal** et au plus deux secondaires. Les autres actions
  vont dans un menu « ⋯ Plus ».

### 4.2 Organisation du menu (par travail, pas par table)

```
AUJOURD'HUI
  Tableau du jour
ACCUEIL
  Visites                (liste + nouvelle visite)
  Patients & clients     (particuliers, entreprises, assureurs)
FACTURATION
  Factures
  Encaissements
  Devis
LABORATOIRE
  Catalogue d'examens
  Stock & réactifs
COMPTABILITÉ
  Balance clients
  Exports Sage
  Imports Excel
ADMINISTRATION
  Utilisateurs & rôles
  Paramètres du centre
```

Un groupe dont toutes les entrées sont interdites **n'est pas affiché**.

### 4.3 Grilles de page

| Type de page | Disposition |
|---|---|
| **Liste** | Barre de filtres sur une ligne (recherche + 2 ou 3 filtres + période), tableau, pagination. Les KPI, s'ils existent, sont au-dessus et sur une seule ligne. |
| **Fiche** (visite, facture, client) | Colonne principale (2/3) pour le contenu et l'historique ; colonne latérale (1/3) pour le résumé financier, le statut et les actions. Sur un écran étroit, la colonne latérale passe au-dessus. |
| **Formulaire** | Une colonne de sections numérotées. Un **résumé collant** (total, part assurance, part patient) reste visible à droite ou en bas pendant la saisie. Boutons Annuler et Enregistrer en bas, et rappelés dans l'en-tête si le formulaire est long. |
| **Tableau de bord** | « Ce qui demande une action » d'abord (à facturer, impayés échus, stock bas), puis l'activité du jour, puis les tendances. |

---

## 5. Composants

Chaque composant existe **une seule fois** en composant Blade (`resources/views/components/ui/…`),
et aucune vue ne recrée un bouton ou un badge à la main.

### 5.1 Boutons — `<x-ui.button>`

| Variante | Style | Usage |
|---|---|---|
| `primary` | Fond `brand-600`, texte blanc | L'action principale de l'écran. **Un seul par zone.** |
| `secondary` | Fond blanc, bordure `ink-200`, texte `ink-900` | Actions secondaires |
| `ghost` | Sans fond, texte `brand-700` | Actions tertiaires, liens d'action |
| `danger` | Fond blanc, bordure et texte `danger` ; fond plein seulement dans la modale de confirmation | Supprimer, annuler un document |

- Tailles : `md` 40 px de haut (par défaut), `sm` 32 px dans les tableaux.
- Libellé = **verbe + objet** : « Enregistrer la visite », « Encaisser 20 000 FCFA »,
  « Certifier la facture ». Pas de « OK », ni de « Valider » seul.
- Pendant l'envoi, le bouton est désactivé et affiche « Enregistrement… », pour
  éviter les doubles factures.

### 5.2 Badges de statut — `<x-ui.status :value="…" />`

Un seul composant, qui traduit le code en libellé **accentué** et en couleur. Les
vues n'écrivent jamais `ucfirst($status)`.

| Domaine | Code | Libellé affiché | Ton |
|---|---|---|---|
| Visite | `planifiee` | Planifiée | info |
| Visite | `realisee` | Réalisée | success |
| Visite | `absent` | Absent | neutral |
| Visite | `annulee` | Annulée | danger |
| Facturation de visite | à facturer | À facturer | warning |
| Facturation de visite | facturée | Facturée | success |
| Facture | `brouillon` | Brouillon | neutral |
| Facture | `envoyee` | Émise | info |
| Facture | `partiel` | Payée en partie | warning |
| Facture | `payee` | Payée | success |
| Facture | `annulee` | Annulée | danger |
| Facture | échéance dépassée et reste > 0 | En retard | danger |
| Devis | `envoye` / `accepte` / `refuse` / `converti` | Envoyé / Accepté / Refusé / Converti | info / success / danger / neutral |
| Résultat (contrôle alimentaire) | `conforme` / `non_conforme` / `en_attente` | Conforme / Non conforme / En attente | success / danger / warning |

**Facture : un seul état visible.** Le statut et le statut de paiement sont
fusionnés en un badge (« Brouillon », « Émise », « Payée en partie », « Payée »,
« En retard », « Annulée »). La certification SFEC est un **sceau** à part
(icône bouclier et « Certifiée SFEC »), pas un troisième badge coloré.

### 5.3 Montants — `<x-ui.money :amount="…" />`

- Format : `20 000 FCFA`, avec une espace insécable fine comme séparateur des
  milliers, sans décimales.
- Aligné à droite, chiffres tabulaires.
- Négatif (remise) : `− 80 000 FCFA` avec le vrai signe moins. On n'écrit jamais
  « -80 000 » collé.
- Unité « FCFA » partout à l'écran. « XAF » n'apparaît que dans les exports et
  le XML SFEC.
- Les parts suivent les tons sémantiques : **Part assurance** en `info`,
  **Part patient** en `patient`, **Reste à payer** en `danger` s'il est supérieur
  à 0, sinon « Soldé » en `success`.

### 5.4 Champs de formulaire

- Libellé **au-dessus**, aide en dessous (`caption`), erreur en dessous en
  `danger`, avec une icône. L'astérisque `*` signale un champ obligatoire, avec
  la mention « * obligatoire » en haut du formulaire.
- **Dates** : saisie et affichage en **jj/mm/aaaa**. On utilise un composant
  `<x-ui.date>` (Flatpickr en français ou équivalent) ; le `input type=date` natif
  s'affiche en format US sur les postes en anglais.
- **Téléphone** : préfixe `+242` affiché ; format `06 777 00 11` ou `05 551 07 78`.
- **Recherche dans une liste** (client, patient, examen) : champ avec
  autocomplétion, recherche sur nom, téléphone ou code, et dernier choix proposé
  en premier.
- **Pourcentages** : suffixe `%` dans le champ ; les montants ont le suffixe `FCFA`.
- Largeur de champ proportionnée au contenu attendu (quantité étroite, désignation
  large).

### 5.5 Éditeur d'examens — `<x-exam-lines>`

Un composant **unique**, utilisé pour la visite, la facture et le devis.

| Examen (recherche catalogue) | Qté | Prix unitaire | Remise % | Part assurance | Net patient | |
|---|---|---|---|---|---|---|

- La recherche porte sur le catalogue (nom ou code). Une désignation libre reste
  possible via « + Ligne libre », sans bascule par ligne.
- Le prix vient du catalogue et reste modifiable si le rôle le permet.
- La famille (biologie, contrôle alimentaire…) est déduite de l'examen et
  affichée en petite étiquette. Plus de filtre « Toutes / Analyses médicales /
  Contrôle alimentaire » au-dessus du tableau.
- Raccourcis clavier : `Entrée` ajoute la ligne, `Suppr` dans une ligne vide la
  supprime.
- Sur mobile, chaque ligne devient une carte empilée.

### 5.6 Tableaux

- En-tête `overline` sur fond `ink-25` ; lignes séparées par `ink-100` ; survol en `brand-50`.
- **Première colonne = identifiant cliquable** (n° de facture, nom du patient).
  Toute la ligne est cliquable vers la fiche.
- Actions de ligne à droite : au plus 2 icônes visibles, le reste dans un menu `⋯`.
  **Jamais de défilement horizontal à 1366 px** : on masque des colonnes
  secondaires avant cela.
- Texte long tronqué sur une ligne avec infobulle (noms d'agents multiples :
  « MOUKALA D. +1 »).
- Pagination en français : « 1–15 sur 52 », sélecteur 15/50/100.
- État vide : une phrase et l'action qui débloque (« Aucune visite aujourd'hui.
  [Nouvelle visite] »).

### 5.7 Retours et confirmations

- **Messages flash** en haut du contenu, qui disparaissent après 6 s (le succès)
  ou restent affichés (l'erreur).
- **Confirmation modale** (`<x-ui.confirm>`) à la place du `confirm()` natif :
  titre = l'action et l'objet (« Annuler la facture F-4M-2026-000037 ? »), une
  phrase sur la conséquence, un bouton `danger` libellé avec le verbe.
- **Certification SFEC** : modale de récapitulatif (destinataire, total, part
  assurance, part patient), puis « Certifier définitivement ».

### 5.8 Historique — `<x-ui.timeline>`

Sur chaque fiche de visite et de facture : *Créée par Directeur · 18/12 09:12 →
Réalisée · 09:40 → Facturée F-4M-… · 09:41 → Encaissé 20 000 FCFA (Espèces) ·
09:43 → Certifiée SFEC · 13:40*. Pour un centre ISO 9001, c'est la preuve de
traçabilité.

---

## 6. Rédaction et formats

### 6.1 Glossaire (un mot par concept)

| On écrit | On n'écrit plus | Définition |
|---|---|---|
| **Patient** | agent, employé, assuré, bénéficiaire, employé non référentiel | La personne examinée |
| **Client** | destinataire, société / assuré | Celui qui paie : un particulier ou une entreprise |
| **Entreprise** | société | Un client personne morale, qui a des employés (patients) |
| **Assureur** | — | L'organisme qui prend en charge une part |
| **Prise en charge** | contrat d'assurance, PEC (dans les libellés) | Le lien patient–assureur avec un taux |
| **Visite** | prestation, prestation de services | Le passage d'un patient (ou d'un groupe d'employés) au centre |
| **Visite de groupe** | prestation groupée, lot | Plusieurs employés d'une entreprise lors d'une même campagne |
| **Examen** | service, prestation, désignation | Une ligne du catalogue (analyse, acte) |
| **Catalogue d'examens** | services | La liste des examens et de leurs prix |
| **Facture patient** | facture de visite, ticket client | La facture de la part patient (ou du total s'il n'est pas assuré) |
| **Facture assureur** / **Facture entreprise** | facture périodique, facture mensuelle, sommation | La facture qui regroupe les visites d'une période |
| **Part assurance** | remise de prise en charge, insurance_part | Le montant payé par l'assureur |
| **Part patient** | ticket modérateur (garder entre parenthèses la première fois) | Le montant payé par le patient |
| **Encaissement** | paiement (au sens d'action) | Le montant reçu |
| **Émise** | envoyée | Une facture validée et remise au client |

### 6.2 Formats

| Donnée | Format |
|---|---|
| Date | `18/12/2026` ; en titre : `vendredi 18 décembre 2026` |
| Date et heure | `18/12/2026 à 13:40` |
| Période | `du 01/12/2026 au 31/12/2026` (pas de `01/12/26 — 31/12/26`) |
| Montant | `116 800 FCFA` |
| Pourcentage | `80 %` (avec une espace insécable) |
| Téléphone | `+242 06 777 00 11` |
| N° de facture | `F-4M-2026-000037` (police à chasse fixe facultative) |
| Nom de personne | `NOM Prénom` (usage local : `MBEMBA Pierre`) ; civilité facultative |

### 6.3 Ton

- Vouvoiement, phrases courtes, verbes d'action.
- Les erreurs disent quoi faire : « Choisissez un patient avant d'ajouter des
  examens », pas « Le champ client_id est obligatoire ».
- Pas d'emoji dans l'interface (aujourd'hui : « Bonjour, Audit 👋 »).

---

## 7. Documents imprimés (A4)

- Marges de 15 mm. En-tête : logo laboratoire, nom complet, adresse, téléphone,
  NIU/RCCM, filet **rouge caducée** `seal-600` de 1 pt. Pied de page : mentions
  légales, n° de page, sceau SFEC et QR code s'il est certifié, logo ISO 9001.
- Titre du document en `brand-900` : « FACTURE PATIENT », « FACTURE ASSUREUR »,
  « DEVIS », « RELEVÉ DE COMPTE ».
- Tableau des examens identique à l'écran (mêmes colonnes et mêmes libellés).
- Récapitulatif : Total → Part assurance → **Part patient** → Déjà payé →
  **Reste à payer**, en gras.
- Noir et blanc lisible : aucune information portée par la couleur seule.
- La page fait une seule feuille pour 15 examens maximum ; l'en-tête des
  colonnes est répété sur les pages suivantes.

---

## 8. Accessibilité et robustesse

- Contraste **AA** au minimum (4,5:1 pour le texte, 3:1 pour les composants).
- Focus visible : anneau `brand-200` de 2 px plus bordure `brand-600`.
- Toutes les actions au clavier ; ordre de tabulation logique dans les formulaires.
- Zones cliquables de 32 px au minimum (40 px sur tablette).
- `prefers-reduced-motion` respecté ; animations ≤ 150 ms.
- **Formulaires longs** : sauvegarde automatique locale (brouillon) toutes les
  10 s, et proposition de reprise au retour sur la page.
- Aucune ressource externe nécessaire à l'affichage (polices, icônes, graphiques
  servis par l'application).

---

## 9. Mise en œuvre technique

### 9.1 Tailwind

```js
// tailwind.config.js (extrait cible)
colors: {
  brand: { 50:'#EEF8F2',100:'#D6EFE0',200:'#AEDFC2',300:'#7CC89E',400:'#46AC77',
           500:'#21935B',600:'#17854F',700:'#136A40',800:'#125535',900:'#10452C' },
  seal:  { 600:'#C8102E' },
  ink:   { 0:'#FFFFFF',25:'#F7F8F7',100:'#ECEEEC',200:'#DADDDA',400:'#9AA19C',600:'#5B635E',900:'#1A201C' },
  success:{ DEFAULT:'#15703F', soft:'#E7F6EC' },
  warning:{ DEFAULT:'#9A5B00', soft:'#FFF4DB' },
  danger: { DEFAULT:'#B42318', soft:'#FDECEA' },
  info:   { DEFAULT:'#1F5FA8', soft:'#E8F1FB' },
  patient:{ DEFAULT:'#B54708', soft:'#FEF0E6' },
},
borderRadius: { DEFAULT:'6px', card:'10px' },
```

- `primary-*` devient un alias de `brand-*` pendant la transition, puis disparaît.
- Les couleurs Tailwind brutes (`blue-*`, `green-*`, `purple-*`, `indigo-*`,
  `emerald-*`) sont **interdites dans les vues**. Une vérification CI
  (`grep`) le contrôle.

### 9.2 Composants Blade

```
resources/views/components/ui/
  button.blade.php      status.blade.php     money.blade.php
  date.blade.php        field.blade.php      card.blade.php
  page-header.blade.php table.blade.php      empty.blade.php
  confirm.blade.php     timeline.blade.php   breadcrumb.blade.php
resources/views/components/exam-lines.blade.php
```

Les libellés de statuts et les formats sont centralisés côté PHP (`app/Support/Ui.php`
ou des enums avec une méthode `label()` et `tone()`). Les vues ne contiennent
aucun libellé de statut écrit en dur.

### 9.3 Vérifications à chaque écran livré

- [ ] Aucun défilement horizontal à 1366 px.
- [ ] Un seul bouton `primary` par zone.
- [ ] Statuts via `<x-ui.status>`, montants via `<x-ui.money>`, dates en jj/mm/aaaa.
- [ ] Vocabulaire conforme au glossaire § 6.1.
- [ ] Actions masquées si interdites (permission, certification, facturation).
- [ ] Rendu imprimé vérifié si l'écran a une version imprimable.
- [ ] Capture avant/après jointe à la recette.
