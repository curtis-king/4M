# Audit UI/UX — LABO 4M

> Date : 18 décembre 2026
> Méthode : l'application est lancée en local (base MySQL de dev : 60 factures,
> 52 visites, 608 examens au catalogue). 28 écrans sont capturés en
> 1440 × 900 avec les rôles **administrateur** et **secrétaire**, plus 3 écrans
> mobiles (390 px). Les vues Blade, les routes et le thème sont relus.
> Périmètre : interface et parcours uniquement. Aucun calcul métier n'est remis en
> cause (voir `AGENTS.md`).

---

## 1. Synthèse

L'application est **fonctionnellement riche et techniquement solide** : calculs de
prise en charge, double certification SFEC, export Sage, permissions. Le problème
vient de l'**interface**. Elle reflète la structure interne du code au lieu du
travail réel des équipes du centre. Trois causes expliquent l'impression de
« redondance » et de « perte » :

1. **Plusieurs portes d'entrée pour un même travail.** Pour facturer un patient,
   on peut partir de 5 endroits : *Nouvelle prestation*, *Prestation groupée*,
   *Nouvelle facture*, *Devis → convertir*, *Facture périodique*. Chacun a son
   propre formulaire de lignes, et rien n'indique lequel choisir.
2. **Un vocabulaire instable.** La même personne s'appelle *Agent*, *Employé*,
   *Assuré*, *Patient*, *Employé non référentiel* ou *Destinataire* selon l'écran.
   La même activité s'appelle *Prestation de services*, *Visite*, *Examens* ou
   *Services*.
3. **Une navigation qui cache où l'on est.** La barre latérale n'affiche que
   14 icônes sans libellé tant qu'on ne la survole pas. « Facturation » ouvre
   tantôt les prestations, tantôt les factures, selon les droits. Pour la
   secrétaire, deux titres de section restent affichés sans aucune entrée dessous.

---

## 2. Constats détaillés

Gravité : **P0** bloque ou induit en erreur, **P1** ralentit fortement,
**P2** gêne, **P3** finition.

### 2.1 Architecture et parcours

| # | Constat | Où | Gravité |
|---|---|---|---|
| A1 | Cinq points d'entrée pour facturer, sans guide pour choisir. *Nouvelle prestation* et *Nouvelle facture* produisent toutes deux une facture, mais pas avec les mêmes champs (TVA, type destinataire SFEC, statut de paiement). | `visits/index`, `invoices/index`, `devis/*` | P0 |
| A2 | Prestation simple et prestation groupée sont deux formulaires distincts (627 et 906 lignes), avec deux éditeurs d'examens différents : la version groupée n'a pas le sélecteur « catalogue / désignation libre ». | `visits/create`, `visits/grouped-create` | P1 |
| A3 | L'éditeur de lignes est copié 7 fois (création et édition des visites, factures et devis, plus la version groupée). Les colonnes, les remises et les libellés divergent d'un écran à l'autre. | 7 vues | P1 |
| A4 | « Facturation » mène à `/visits` ou `/invoices` selon les permissions. Les onglets *Prestations / Factures* et les boutons d'en-tête changent à chaque bascule. | `navigation.blade.php` | P1 |
| A5 | La fiche client n'affiche pas les **visites** du client, seulement ses factures. On ne peut pas lancer une visite depuis la fiche. | `clients/show` | P1 |
| A6 | Les assureurs sont des clients (même table), mais ils ont leur propre menu et leur propre fiche, et l'on crée un « Nouveau client » depuis un assureur. Ce double annuaire égare. | `assureurs/*` | P2 |
| A7 | Les deux familles de routes `client/…` et `clients/…`, `invoice/…` et `invoices/…` coexistent (redirections). | `routes/web.php` | P3 |

### 2.2 Navigation et orientation

| # | Constat | Où | Gravité |
|---|---|---|---|
| N1 | La barre latérale est réduite à des icônes au repos (14 icônes, dont 3 « personnes » quasi identiques : Clients, Utilisateurs, Assureurs). Les libellés n'apparaissent qu'au survol, ce qui n'existe pas sur tablette. | layout | P0 |
| N2 | Des titres de section vides restent affichés (« Laboratoire », « Administration » pour la secrétaire). | layout | P2 |
| N3 | Pas de fil d'Ariane. Certaines pages ont une flèche retour (client, assureur), d'autres non (visite, facture). | global | P2 |
| N4 | Le tableau de bord de la secrétaire met « Nouveau client » en action principale, alors que sa tâche n°1 est d'enregistrer une visite. | `dashboard/accueil` | P1 |
| N5 | La recherche globale ne trouve que des clients et des factures, pas les visites, les patients/agents ni les examens. Elle est masquée sur mobile. | topbar | P2 |

### 2.3 Formulaires

| # | Constat | Où | Gravité |
|---|---|---|---|
| F1 | Les dates s'affichent en **mm/dd/yyyy** (format US) dans tous les champs date. | global | P1 |
| F2 | Le jargon interne est exposé : « Employé non référentiel », « Type destinataire SFEC », « Mode de désignation », « Désignation / ticket ». | visites, factures | P1 |
| F3 | Le statut d'une nouvelle visite vaut « Planifiée » par défaut à l'accueil, alors que le patient est présent. La version groupée prend « Réalisée » par défaut : incohérent. | `visits/create` vs `grouped-create` | P1 |
| F4 | La case « Contrôle alimentaire » apparaît à la fois en filtre (onglets *Toutes / Analyses médicales / Contrôle alimentaire*), en case à cocher et en type de facture. Trois mécanismes pour un même concept. | visites, factures | P2 |
| F5 | « Montant reçu du patient » est saisi dans la visite, alors que les paiements s'enregistrent sur la facture : deux endroits pour encaisser. | `visits/create`, `invoices/show` | P1 |
| F6 | Dans la ligne d'examen, la remise se saisit en % pour les visites, mais via une liste (type) plus une valeur pour les factures. | éditeurs de lignes | P2 |
| F7 | Sur mobile, le tableau des examens déborde : la colonne « Désignation » est coupée. | `visits/create` (390 px) | P2 |

### 2.4 Listes et fiches

| # | Constat | Où | Gravité |
|---|---|---|---|
| L1 | La liste des prestations déborde horizontalement : les actions *Voir · Modifier · Facturer* sont coupées à droite en 1440 px. Les noms d'agents passent sur 3 ou 4 lignes. | `visits/index` | P0 |
| L2 | Des statuts s'affichent sans accents : « Realisee », « Envoyee », « Annulee », « Planifiee ». | listes, fiches | P2 |
| L3 | La pagination est en anglais : « Showing 1 to 15 of 52 results ». | toutes les listes | P2 |
| L4 | Le catalogue *Services* affiche les 608 examens sur une seule page (35 000 px de haut), sans pagination ni regroupement. | `services/index` | P1 |
| L5 | La colonne « Entreprise » contient des particuliers ; la colonne « Patient » du tableau de bord contient des assureurs. | `visits/index`, `dashboard` | P2 |
| L6 | La fiche facture propose de changer le statut d'une facture **certifiée SFEC** (liste + « OK »), puis le serveur refuse. L'action ne devrait pas être offerte. | `invoices/show` | P1 |
| L7 | Le numéro SFEC (hash de 64 caractères) déborde de sa carte. | `invoices/show` | P3 |
| L8 | Une facture montre jusqu'à trois indicateurs d'état au même niveau (statut, statut de paiement, certification), dans des couleurs voisines. | `invoices/show`, `invoices/index` | P2 |
| L9 | La devise s'affiche « XAF » sur la fiche facture et « FCFA » partout ailleurs. | `invoices/show` | P3 |
| L10 | Sur le tableau de bord de la secrétaire, une visite affiche deux fois le même nom (« M. MBEMBA Pierre / M. MBEMBA Pierre »). | `dashboard/accueil` | P3 |

### 2.5 Identité visuelle et cohérence

| # | Constat | Gravité |
|---|---|---|
| V1 | La couleur principale de l'interface est le **bleu Tailwind** (`#2563eb`), alors que l'identité du centre est **verte** (logo laboratoire) avec un caducée **rouge**. L'outil ne « ressemble » pas au centre. | P2 |
| V2 | Les boutons d'en-tête n'ont pas de hiérarchie : jusqu'à 4 boutons pleins de 4 couleurs (gris, vert, violet, bleu) sur un même écran. | P1 |
| V3 | Les classes `blue-*` (≈ 100 occurrences) et `primary-*` (≈ 70) sont mélangées : changer la couleur de marque demande de toucher des dizaines de fichiers. | P2 |
| V4 | Les logos sont des scans basse résolution (PNG 180 px), flous sur les impressions A4 et les écrans haute densité. | P2 |
| V5 | La police Inter est chargée depuis `fonts.bunny.net`. Si la connexion tombe, l'affichage bascule sur la police système et la mise en page change. | P3 |
| V6 | La page publique `/` est une page marketing (« facturation simplifiée ») pour un outil interne. Elle mélange les styles bleu et vert. | P3 |
| V7 | Dans les données de test, des caractères sont mal encodés (« OpÃ©rateur tÃ©lÃ©phonique ») : à vérifier sur les imports Excel. | P2 |

---

## 3. Ce qui fonctionne bien (à conserver)

- La **file de facturation** dans la liste des visites (statut « À facturer » / « Facturée » et lien vers la facture).
- Le **récapitulatif financier** de la facture : part assurance, ticket modérateur, déjà payé, reste à payer. Il est clair et juste.
- La **fiche assureur** : KPI, assurés avec taux de couverture, factures périodiques.
- Les **modales de création rapide** (client, contrat) sans quitter le formulaire.
- Le **sélecteur d'examens** avec recherche par nom ou code.
- Les **permissions** déjà alignées sur l'affichage (audit P10).

---

## 4. Captures

Les captures de l'audit sont temporaires (dossier de travail de la session). Elles
sont refaites à chaque lot de la refonte, avant et après, pour la recette.
