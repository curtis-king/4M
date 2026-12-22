# Proposition de refonte UI/UX — LABO 4M

> Date : 18 décembre 2026 — **validée le 18/12/2026** (options recommandées retenues, voir § 5)
> S'appuie sur : `doc/audit-ui-ux.md` (constats) et `Design.md` (système de design).
> Environnement de travail : branche `develop`, déploiement sur
> https://sandbox.labo4m.com, recette par le client, puis passage en prod.

---

## 1. Objectif

Faire de l'application un outil que la secrétaire, la comptable et la direction
utilisent **sans formation ni hésitation**, en supprimant les doublons de parcours
et en alignant l'interface sur l'identité du centre.

### Ce qui ne change pas

- **Aucune règle de calcul** : prise en charge, ticket, facture assureur, remise
  commerciale, SFEC. Tout ce que décrit `AGENTS.md` reste identique, avec les
  tests de régression actuels.
- **Aucune table fusionnée** : visites et factures restent distinctes (raisons
  dans `doc/inspection/p9-facturation-unifiee.md`).
- Les URL existantes continuent de fonctionner (redirections si besoin).

### Indicateurs de réussite (mesurés en recette sur le sandbox)

| Indicateur | Aujourd'hui (estimé) | Cible |
|---|---|---|
| Enregistrer une visite d'un patient assuré, encaisser et imprimer | 3 écrans, environ 25 clics | **1 écran, ≤ 12 clics** |
| Points d'entrée pour « facturer un patient » | 5 | **1** (plus « Facture sans visite » en action secondaire) |
| Formulaires de lignes d'examens | 7 copies | **1 composant** |
| Écrans avec défilement horizontal à 1366 px | ≥ 2 | **0** |
| Termes différents pour « la personne examinée » | 6 | **1** (Patient) |

---

## 2. Les parcours cibles

### 2.1 Accueil : « Un patient arrive »

Aujourd'hui, on choisit entre *Nouvelle prestation*, *Prestation groupée* et
*Nouvelle facture*. On saisit une visite dont le statut par défaut est
« Planifiée », on revient la passer en « Réalisée », on clique « Facturer »,
puis on ouvre la facture pour enregistrer le paiement.

**Demain : un seul formulaire « Nouvelle visite », en 3 sections sur une page.**

```
Nouvelle visite                                          [Enregistrer et encaisser]
──────────────────────────────────────────────────────────────────────────────────
① Patient                                        │  Résumé
   [ Rechercher : nom, téléphone…        ] [+ Nouveau]  │  Total          100 000 FCFA
   MBEMBA Pierre · +242 06 777 00 11             │  Part assurance  80 000 FCFA
   Employé de BETD SARL · Assuré OASIS 80 %  ✓   │  Part patient    20 000 FCFA
   (prise en charge détectée automatiquement)    │  ─────────────────────────
                                                 │  Encaissement
② Examens                                        │  Montant [ 20 000 ] FCFA
   [ Rechercher un examen ou un code…          ]  │  Mode   (•) Espèces
   ANALYSE TOXICOLOGIQUE URINES  1  100 000  0 % │         ( ) Mobile Money
   + Ligne libre                                 │         ( ) Virement / chèque
                                                 │
③ Détails (repliés par défaut)                   │  ☐ Imprimer la facture patient
   Date (aujourd'hui) · Objet · Notes · Remise   │
──────────────────────────────────────────────────────────────────────────────────
                                  [Enregistrer sans encaisser]  [Enregistrer et encaisser]
```

- **Le patient porte le payeur.** En choisissant le patient, l'application
  propose son entreprise et sa prise en charge active. Le champ « Contrat
  d'assurance » disparaît comme étape séparée.
- **Statut « Réalisée » par défaut** à l'accueil. « Planifiée » devient une
  option, via le calendrier, pour les rendez-vous et les campagnes.
- **Facture patient générée à l'enregistrement** (comportement P9 actuel, sans
  changement de calcul) et encaissement enregistré sur cette facture. Le champ
  « Montant reçu du patient » de la visite disparaît : il n'y a plus qu'un seul
  endroit pour encaisser.
- **Visite de groupe** (campagne entreprise) : même écran, avec en tête un
  sélecteur « Visite individuelle / Visite de groupe ». En mode groupe, la
  section ① devient une liste de patients (employés de l'entreprise), chacun avec
  ses examens. Le formulaire `grouped-create` à part disparaît.

### 2.2 Comptabilité : « Facturer les assureurs du mois »

Aujourd'hui, « Facture périodique » se trouve dans l'en-tête des factures, dans la
fiche assureur et dans la fiche visite. Le formulaire est vide tant que l'on n'a
pas choisi de destinataire.

**Demain : un écran « À facturer » qui fait le travail préparatoire.**

```
Factures › À facturer (décembre 2026)                      Période [ 01/12 – 31/12 ]
────────────────────────────────────────────────────────────────────────────────
Assureurs                     Visites   Part assurance    
  OASIS ASSURANCES CONGO        12       960 000 FCFA     [Préparer la facture]
  NASSIMA ASSURANCES             6       116 800 FCFA     [Préparer la facture]
Entreprises (non assurées)
  ECOBANK CONGO                  4       220 000 FCFA     [Préparer la facture]
────────────────────────────────────────────────────────────────────────────────
```

- « Préparer la facture » ouvre l'assistant actuel, déjà prérempli (destinataire,
  période, visites cochées).
- Ce même écran est atteignable depuis la fiche assureur (« Facturer la période »).

### 2.3 Direction : « Comment va le centre aujourd'hui ? »

Le tableau de bord commence par **ce qui demande une action**, puis l'activité,
puis les tendances.

```
Aujourd'hui · vendredi 18 décembre 2026
┌ À traiter ───────────────────────────────────────────────────────────────┐
│ 3 visites à facturer · 5 factures en retard (412 000 FCFA) · 3 stocks bas │
└──────────────────────────────────────────────────────────────────────────┘
[Visites du jour 6]  [Encaissé aujourd'hui 125 000]  [CA du mois 2,98 M]  [Impayés 4,2 M]
Visites du jour (liste)                    │ Encaissements par mode (Espèces / MoMo / …)
Évolution sur 6 mois (CA + nombre d'examens, un seul graphique)
```

Chaque rôle a sa variante : la secrétaire voit visites et encaissements du jour,
la comptable les factures à émettre, les retards et les certifications SFEC en
attente.

---

## 3. Écran par écran

| Écran | Changements principaux |
|---|---|
| **Menu** | Libellés visibles et menu ouvert par défaut ; groupes par travail (`Design.md` § 4.2) ; groupes vides masqués ; icônes distinctes. |
| **Barre supérieure** | Fil d'Ariane ; la recherche couvre aussi les patients, les visites et les examens ; raccourci `/` ; disponible sur mobile. |
| **Visites (liste)** | Colonnes : Date · Patient · Client / Assureur · Examens · Montant · État · actions `⋯`. Aucun débordement. Filtres rapides en puces : *Aujourd'hui*, *À facturer*, *Planifiées*. Pagination en français. |
| **Visite (fiche)** | Colonne principale : patient, examens, résultats (contrôle alimentaire). Colonne latérale : résumé financier, facture liée, encaissement, actions. Historique en bas. |
| **Factures (liste)** | Un seul badge d'état et un sceau SFEC ; onglets *Toutes / À émettre / En retard / Assureurs et entreprises / Certifiées*. Les 3 boutons d'en-tête deviennent « Nouvelle facture » (secondaire, pour les ventes sans visite), « À facturer » (principal) et « Exporter » (dans `⋯`). |
| **Facture (fiche)** | Actions contextuelles à la place des listes + « OK » : *Émettre*, *Encaisser*, *Certifier SFEC*, *Annuler*, *Imprimer*. Ce qui est interdit n'est pas affiché (facture certifiée). Le n° SFEC est tronqué avec un bouton « Copier ». Historique visible. |
| **Patients & clients** | Annuaire unique avec onglets *Particuliers / Entreprises / Assureurs*. La fiche client montre ses **visites** et ses factures, son solde, ses prises en charge, et un bouton « Nouvelle visite ». La fiche assureur garde ses KPI et ses assurés. |
| **Catalogue d'examens** | Pagination, regroupement par famille, recherche instantanée, filtre actif/inactif. Les 608 examens ne sont plus sur une seule page. |
| **Devis** | Même éditeur d'examens. « Convertir » propose « en visite » ou « en facture ». |
| **Encaissements** | Liste du jour par défaut, totaux par mode (espèces, MoMo…), clôture de caisse imprimable (à confirmer, voir § 5). |
| **Page publique `/`** | Remplacée par la page de connexion aux couleurs du centre (logo, caducée, ISO 9001). |
| **Mobile / tablette** | Formulaire de visite et listes utilisables à 390 px (lignes d'examens en cartes). |

---

## 4. Découpage en lots

Chaque lot est livré sur `develop`, déployé sur le sandbox, recetté par le client,
puis fusionné dans `main`. Chaque lot est utilisable seul : on peut s'arrêter
après n'importe lequel.

| Lot | Contenu | Effort estimé | Risque |
|---|---|---|---|
| **0 · Corrections rapides** | Dates en jj/mm/aaaa ; pagination en français ; statuts accentués ; liste des visites sans débordement ; groupes de menu vides masqués ; actions interdites masquées sur une facture certifiée ; « FCFA » partout ; pagination du catalogue ; police auto-hébergée. | 2 à 3 j | Très faible |
| **1 · Socle visuel** | Jetons de couleurs (vert 4M) ; composants `ui/*` (bouton, statut, montant, date, champ, en-tête de page, confirmation) ; nouveau menu avec libellés, groupes et fil d'Ariane ; page de connexion. | 4 à 5 j | Faible (visuel) |
| **2 · Une seule visite** | Composant `<x-exam-lines>` unique ; formulaire « Nouvelle visite » (individuelle et de groupe) ; patient → prise en charge automatique ; « Réalisée » par défaut ; enregistrement avec encaissement et impression ; suppression de `grouped-create` et du champ « montant reçu ». | 7 à 9 j | **Moyen** : touche la création des visites. Couvert par les tests existants et de nouveaux tests de bout en bout. |
| **3 · Facturation** | Fiche facture à actions contextuelles et historique ; écran « À facturer » ; liste des factures avec un seul état ; même éditeur de lignes dans la facture et le devis. | 5 à 6 j | Moyen |
| **4 · Pilotage et annuaire** | Tableaux de bord par rôle (« À traiter » d'abord) ; annuaire unique ; fiche client avec ses visites ; recherche étendue ; encaissements du jour. | 5 à 6 j | Faible |
| **5 · Documents imprimés** | Facture patient, facture assureur, devis et relevé alignés sur `Design.md` § 7 ; logos vectorisés. | 3 j | Faible (rendu PDF à vérifier avec SFEC) |

**Total estimé : 26 à 32 jours de développement**, recette comprise, hors aller-retours client.

Recommandation : **lot 0 tout de suite** (gain immédiat, sans risque), puis
**lot 1 et lot 2**, qui portent l'essentiel du ressenti « on se perd », puis le
reste selon les retours.

---

## 5. Décisions validées (18/12/2026)

| # | Décision | Choix retenu |
|---|---|---|
| 1 | Couleur principale | **Vert du logo** `#17854F` ; rouge caducée réservé à l'identité et aux documents imprimés |
| 2 | Vocabulaire | **Visite**, **Patient**, **Catalogue d'examens**, **Facture assureur / entreprise** |
| 3 | Statut d'une nouvelle visite à l'accueil | **Réalisée** par défaut |
| 4 | Encaissement dans le formulaire de visite | **Oui** ; suppression du champ « Montant reçu du patient » |
| 5 | Visite de groupe intégrée au formulaire de visite | **Oui** |
| 6 | Annuaire unique Particuliers / Entreprises / Assureurs | **Oui** |
| 7 | Page publique `/` remplacée par la connexion | **Oui** |
| 8 | Clôture de caisse journalière | **Incluse au lot 4** |
| 9 | Ordre des lots | **0 → 1 → 2 → 3 → 4 → 5** |

## 5 bis. Avancement

### Lot 0 — corrections rapides : ✅ livré sur `develop` (18/12/2026)

- Dates saisies et affichées en **jj/mm/aaaa** sur tous les champs date
  (Flatpickr en français, valeur ISO conservée pour le serveur et Alpine ;
  `data-native-date` pour garder le sélecteur natif).
- Police **Inter auto-hébergée** (`@fontsource/inter`), plus d'appel à `fonts.bunny.net`.
- Libellés de statuts centralisés et accentués (`App\Support\Ui::label()`) :
  Réalisée, Envoyée, Annulée, Planifiée, À crédit…
- Pagination en français (« 1–15 sur 52 »).
- Liste des visites : colonnes Client / Patient(s) / Facturation (n° de facture
  intégré) ; patients multiples abrégés (« MOUKALA Didier +1 ») ; « Facturer » en
  bouton ; Modifier / Supprimer / Facture périodique dans un menu `⋯`. Plus de
  débordement à 1366 px (visites, factures, paiements).
- Hiérarchie des boutons d'en-tête des visites (un seul bouton principal).
- Fiche facture : actions de statut contextuelles (« Marquer comme envoyée »,
  « Repasser en brouillon », « Annuler la facture » avec confirmation nommée) ;
  **aucune action de statut sur une facture certifiée SFEC** ; n° SFEC tronqué
  avec bouton « Copier » ; « FCFA » au lieu de « XAF ».
- Menu : titres de section masqués quand ils sont vides ; « Réactifs » visible avec
  la seule permission `manage reagents` (il dépendait à tort de `manage services`).
- Catalogue : familles d'examens repliables (repliées par défaut, ouvertes lors
  d'une recherche) au lieu d'une page de 35 000 px.
- Tableau de bord : nom de patient plus répété ; emoji retiré.
- Correctif JS existant : la modale « Corriger le service » et le prix d'un service
  absent provoquaient 8 erreurs JavaScript au chargement des formulaires de
  facture, visite et devis.
- Tests : `tests/Feature/UiLotZeroTest.php` (5 tests).

### Lot 1 — socle visuel et navigation : ✅ livré sur `develop` (18/12/2026)

- **Couleurs du centre** : jetons Tailwind `brand` (vert du logo `#17854F`), `seal`,
  `ink` et tons sémantiques (`success`, `warning`, `danger`, `info`, `patient`).
  Tous les boutons, liens et contours de focus passent du bleu/indigo au vert.
- **Classes communes** (`resources/css/app.css`) : `.btn-primary`, `.btn-secondary`,
  `.btn-ghost`, `.btn-danger`, `.link`, `.badge-*`.
- **Composants** `resources/views/components/ui/` : `status` (badge coloré selon le
  sens du statut, via `Ui::tone()`), `money` (`Ui::money()` : « 80 000 », vrai
  signe moins), `button`, `page-header`, `breadcrumb`, `confirm-host`.
- **Menu** (`App\Support\Navigation`) : libellés toujours visibles, regroupés par
  métier (Aujourd'hui, Accueil, Facturation, Laboratoire, Comptabilité,
  Administration), repliable (choix mémorisé), entrées filtrées par permission.
  Menu profil en bas (Mon profil, Se déconnecter).
- **Fil d'Ariane** dans la barre du haut (« Facturation › Factures › Détail ») ;
  raccourci clavier `/` vers la recherche.
- **Confirmations** : les 18 `confirm()` du navigateur sont remplacés par une
  fenêtre commune qui nomme l'objet et l'action (« Supprimer », « Certifier »,
  « Convertir ») — attribut `data-confirm` sur le formulaire ou le bouton.
- **Vocabulaire** : Visites (au lieu de Prestations), Visite de groupe, Patients &
  clients, Encaissements, Catalogue d'examens, Stock & réactifs, Paramètres du
  centre, « Facture assureur / entreprise ». Un seul bouton principal par en-tête.
- Onglets « Prestations / Factures » supprimés (doublon du menu).
- Liste des visites : colonne « État » unique (Planifiée, À facturer, Facturée +
  n° de facture) au lieu de deux colonnes Statut / Facturation.
- **Connexion** aux couleurs du centre (nom complet, Pointe-Noire, ISO 9001) ; la
  racine `/` redirige vers la connexion ou le tableau du jour (l'ancienne page
  vitrine `welcome` est supprimée).
- Tests : `tests/Feature/UiLotOneTest.php` (5 tests) ; libellés mis à jour dans
  les tests existants.

### Lot 2 — une seule visite : ✅ livré sur `develop` (18/12/2026)

- Formulaire « Nouvelle visite » en 3 sections (Patient, Examens, Détails repliés)
  et résumé fixe à droite (total, part assurance, part patient).
- **« Enregistrer et encaisser »** : visite + facture patient émise + encaissement
  (mode Espèces / Mobile Money / Carte / Virement / Chèque) + bandeau « Imprimer
  la facture » (impression automatique). « Enregistrer sans facturer » reste
  possible. Détails : `doc/refonte-facturation-periodique.md` § 15.
- « Réalisée » par défaut ; prise en charge active détectée et affichée.
- Bascule **Visite individuelle / Visite de groupe** (un seul bouton « Nouvelle
  visite » dans la liste).
- Champ « Montant reçu du patient » supprimé des formulaires.
- Lignes d'examens en cartes (`visits/_exam-lines`, partagé création /
  modification) ; filtres rapides Aujourd'hui / À facturer / Planifiées.
- Non fait : éditeur de lignes commun à la facture manuelle, au devis et à la
  visite de groupe (le formulaire de groupe garde son propre éditeur).

### Lot 3 — facturation : ✅ livré sur `develop` (18/12/2026)

- **Facturation › À facturer** : par mois, ce qui reste à facturer à chaque
  assureur et entreprise, « Préparer la facture » ouvre l'assistant prérempli.
- Liste des factures : onglets Toutes / À émettre / En retard / Assureurs et
  entreprises / Certifiées SFEC / Contrôle alimentaire.
- Fiche facture : **historique** (création, visite d'origine, paiements,
  certification, reprise dans une facture assureur, annulation).

### Lot 4 — pilotage et annuaire : ✅ livré sur `develop` (18/12/2026)

- Bloc **« À traiter »** en tête des tableaux de bord, selon les droits.
- Annuaire unique : Particuliers / Entreprises / Assureurs dans « Patients &
  clients ».
- Fiche client : onglet Visites, solde dû, bouton « Nouvelle visite ».
- Recherche globale : patients, employés, visites, factures, examens.
- **Caisse du jour** avec clôture imprimable (totaux par mode, signatures).

### Lot 5 — documents imprimés : ✅ livré sur `develop` (18/12/2026)

- Titres FACTURE PATIENT / FACTURE ASSUREUR / FACTURE ENTREPRISE / RELEVÉ DE
  COMPTE ; filet rouge caducée ; en-têtes de tableau répétés ; FCFA.
- Non fait : logos vectorisés (pas de fichier source vectoriel fourni).

### À décider par le client

- **Droits du rôle Secrétaire** : aujourd'hui il n'a ni `create invoice` ni
  `manage payments` ; à l'accueil il ne voit donc que « Enregistrer la visite ».
  Pour encaisser au comptoir, lui ajouter ces droits (et `print invoice`) dans
  Administration › Rôles & permissions.

## 6. Recette type (pour chaque lot, sur le sandbox)

- Secrétaire : enregistrer 3 visites (patient particulier, patient assuré, groupe
  de 3 employés), encaisser, imprimer.
- Comptable : préparer et émettre la facture d'un assureur du mois, enregistrer un
  paiement partiel, certifier SFEC (environnement sandbox), exporter vers Sage.
- Direction : lire le tableau de bord, retrouver une facture en retard via la
  recherche.
- Vérifier que la somme de la facture patient et de la facture assureur
  reconstitue toujours le montant complet (exemple : 2 000 + 8 000 = 10 000).
- Captures avant/après à 1366 px et 390 px.
