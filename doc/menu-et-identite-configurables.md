# Menu et identité configurables

> Statut : **validée et implémentée le 24/12/2026** — recette sur le sandbox en cours (voir § 13 bis)
> Date : 24 décembre 2026
> Périmètre : menu latéral, fil d'Ariane, logo et nom affichés par l'application
> 4M (Laravel 13 / PHP 8.3)
> Objet : permettre à un administrateur de renommer, réorganiser et compléter le
> menu, et de changer le logo et le nom, sans intervention technique.
> S'appuie sur : `doc/proposition-refonte-ui.md` (lot 1, menu actuel).

---

## 1. Contexte et objectif

Le menu est défini dans le code, à un seul endroit : `App\Support\Navigation`.
Cette définition alimente la barre latérale et le fil d'Ariane. Changer un libellé
ou ajouter une entrée demande donc une modification du code et un déploiement.

Le logo et le nom du menu (« 4M Santé », « Diagnostic & expertise ») sont écrits
en dur dans les vues. Le champ `logo` des paramètres existe, mais il attend une
adresse web et ne sert qu'aux documents imprimés.

L'objectif est de rendre ces éléments modifiables depuis l'écran
**Paramètres du centre › Apparence et menu**.

### Ce que le système n'est pas

- Ce n'est **pas** une gestion des droits : ajouter une page au menu ne donne
  jamais accès à cette page. Les droits restent dans « Rôles & permissions ».
- Ce n'est **pas** un éditeur d'URL : l'administrateur choisit une page décrite
  dans un catalogue, il ne saisit pas d'adresse.
- Ce n'est **pas** un changement de vocabulaire général : renommer « Visites »
  change le menu et le fil d'Ariane, pas les titres, boutons et textes des pages.
- **Aucune règle de calcul** ni règle SFEC n'est touchée.

---

## 2. Décisions

### 2.1 Décisions validées

| Sujet | Décision |
|---|---|
| Portée du menu | **Un menu commun** à tous ; les permissions le filtrent pour chaque utilisateur. |
| Source des entrées | **Catalogue de pages décrites**, construit à partir des URL de l'application. |
| Identité | Le **logo** est configurable, en plus du menu. |

### 2.2 Choix techniques retenus

| Sujet | Choix |
|---|---|
| Nom affiché | Nom court et sous-titre du menu configurables avec le logo. |
| Stockage du menu | Une colonne JSON dans `company_settings` ; vide = menu par défaut. |
| Réorganisation | Boutons « Monter » / « Descendre » : utilisables au clavier et sur mobile, **aucune dépendance nouvelle**. |
| Accès à l'écran | Permission existante `manage settings`. |
| Déploiement | Sandbox d'abord ; production uniquement après validation explicite. |

### 2.3 Points tranchés (24/12/2026)

| # | Question | Décision |
|---|---|---|
| 1 | Le logo envoyé remplace-t-il aussi celui des documents imprimés (factures, devis, balance) ? | **Oui**, un seul logo partout. Une ancienne facture réimprimée portera le nouveau logo, comme c'était déjà le cas avec l'ancien champ. |
| 2 | Aligner la visibilité des entrées sur les droits réels des pages (§ 3.4) ? | **Oui** : le menu ne propose plus de lien menant à une erreur 403. |

---|---|---|
| 1 | Le logo envoyé remplace-t-il aussi celui des documents imprimés (factures, devis, balance) ? | **Oui**, un seul logo partout. À savoir : une ancienne facture réimprimée portera le nouveau logo, comme c'est déjà le cas avec le champ actuel. |
| 2 | Aligner la visibilité des entrées sur les droits réels des pages (§ 3.4) ? | **Oui** : cela retire du menu des liens qui mènent aujourd'hui à une erreur 403. |

---

## 3. Catalogue des pages

### 3.1 Tri des URL existantes

Relevé du 24/12/2026 sur la branche `develop` du sandbox :

| Routes GET | Nombre | Au catalogue |
|---|---|---|
| Avec paramètre (`/clients/{client}`…) | 24 | Non : inutilisables sans enregistrement précis |
| Techniques (§ 3.3) | 19 | Non |
| Pages accessibles directement | 30 | **Oui** |

L'écran « Apparence et menu » s'y ajoute, soit **31 pages**.

### 3.2 Pages proposées

Les descriptions ci-dessous sont celles que verra l'administrateur. Elles sont à
relire par le centre. « Menu » indique la présence dans le menu par défaut.

| Nom par défaut | Route | Description | Permissions de la route | Menu |
|---|---|---|---|---|
| **Aujourd'hui** | | | | |
| Tableau du jour | `dashboard` | Activité du jour et points à traiter, selon le rôle. | — | ✓ |
| **Accueil** | | | | |
| Visites | `visits.index` | Liste des visites, avec leur état et leur facturation. | `view visits` | ✓ |
| Nouvelle visite | `visits.create` | Enregistrer la visite d'un patient et ses examens. | `view visits`, `create visit` | |
| Nouvelle visite de groupe | `visits.grouped.create` | Enregistrer plusieurs patients en une seule saisie. | `view visits`, `create visit` | |
| Calendrier des visites | `visits.calendar` | Visites présentées par date. | `view visits` | |
| Patients & clients | `clients.index` | Annuaire des particuliers et des entreprises. | `view clients` | ✓ |
| Nouveau client | `clients.create` | Créer un particulier ou une entreprise. | `view clients`, `create client` | |
| Assureurs | `assureurs.index` | Liste des assureurs et accès à leurs assurés. | `manage insurers` | ✓ (1) |
| **Facturation** | | | | |
| Factures | `invoices.index` | Liste des factures et de leur état. | `view invoices` | ✓ |
| Nouvelle facture | `invoices.create` | Créer une facture sans passer par une visite. | `view invoices`, `create invoice` | |
| À facturer | `invoices.to-bill` | Ce qui reste à facturer aux assureurs et aux entreprises. | `view invoices`, `create invoice` | ✓ |
| Facture assureur / entreprise | `invoices.statement.create` | Préparer la facture d'une période. | `view invoices`, `create invoice` | |
| Relevé des prestations | `invoices.report.index` | Prestations de services facturées ou non, à consulter et à imprimer ; génération de la facture des prestations non facturées. | `view invoices`, `print invoice` | ✓ |
| Encaissements | `payments.index` | Liste des paiements reçus. | `manage payments` | ✓ |
| Caisse du jour | `payments.daily` | Totaux du jour par mode de paiement et clôture imprimable. | `manage payments` | ✓ |
| Devis | `devis.index` | Liste des devis. | `view devis` | ✓ |
| Nouveau devis | `devis.create` | Créer un devis. | `view devis`, `create devis` | |
| **Laboratoire** | | | | |
| Catalogue d'examens | `services.index` | Examens proposés et leurs tarifs. | `manage services` | ✓ |
| Nouvel examen | `services.create` | Ajouter un examen au catalogue. | `manage services` | |
| Stock & réactifs | `reagents.index` | Quantités en stock et seuils d'alerte. | `manage reagents` | ✓ |
| Nouveau réactif | `reagents.create` | Ajouter un réactif au stock. | `manage reagents` | |
| **Comptabilité** | | | | |
| Balance clients | `finance.balance.index` | Situation des comptes clients. | `view financial data` | ✓ |
| Exports Sage | `finance.exports` | Exporter les ventes et les encaissements vers Sage. | `view financial data`, `export financial data` | ✓ |
| Imports Excel | `finance.imports` | Importer des données à partir des modèles Excel. | `view financial data`, `import financial data` | ✓ |
| **Administration** | | | | |
| Utilisateurs | `users.index` | Comptes des utilisateurs de l'application. | `manage users` | ✓ |
| Nouvel utilisateur | `users.create` | Créer un compte utilisateur. | `manage users` | |
| Rôles & permissions | `roles.index` | Droits accordés à chaque rôle. | `manage roles` | ✓ |
| Nouveau rôle | `roles.create` | Créer un rôle et choisir ses droits. | `manage roles` | |
| Paramètres du centre | `settings.edit` | Coordonnées, banque, SFEC et codes comptables. | `manage settings` | ✓ (2) |
| Apparence et menu | `settings.appearance.edit` | Logo, nom affiché et organisation du menu (nouvelle page). | `manage settings` | |
| **Aide** | | | | |
| Guide d'utilisation | `guide.index` | Mode d'emploi de l'application. | — | ✓ |
| Mon profil | `profile.edit` | Nom, e-mail et mot de passe de l'utilisateur connecté. | — | |

(1) Affiché aux administrateurs, qui voient toutes les entrées, et aux
utilisateurs qui n'ont pas accès à « Patients & clients », où les assureurs sont
déjà un onglet. Une case « Toujours afficher »
permettra de lever cette condition.
(2) Ne peut pas être masqué (§ 7).

### 3.3 Routes exclues

| Motif | Routes |
|---|---|
| Connexion et compte | `login`, `register`, `password.request`, `password.confirm`, `verification.notice` |
| Redirections | `/`, `/client`, `/client/create`, `/invoice`, `/invoice/create` |
| Variantes du tableau de bord par rôle | `dashboard.administrateur`, `dashboard.comptabilite`, `dashboard.accueil` |
| Téléchargements et impressions | `finance.exports.sales`, `finance.exports.receipts`, `finance.balance.print` |
| Données pour les formulaires et la recherche | `search`, `services.options`, `invoices.statement.options` |

### 3.4 Écart corrigé sur les permissions

Auparavant, une entrée s'affichait si l'utilisateur possède **au moins une** des
permissions listées dans `Navigation`, alors que la route les exigeait **toutes**.
Exemples :

- « Visites » s'affichait avec la seule permission `create visit`, mais la page
  exige `view visits` ;
- « À facturer » s'affichait avec la seule permission `create invoice`, mais la
  page exige aussi `view invoices`.

Dans ces cas, le lien visible menait à une erreur 403. Le catalogue reprend les
permissions réelles des routes, et un test vérifie qu'elles restent identiques
(§ 9.1).

### 3.5 Classe `App\Support\PageCatalog`

Chaque page est décrite dans le code, avec pour clé le nom de sa route :

```php
'visits.calendar' => [
    'label' => 'Calendrier des visites',
    'description' => 'Visites présentées par date.',
    'keywords' => ['agenda', 'planning', 'rendez-vous'],
    'icon' => 'visits',
    'group' => 'reception',
    'default' => false,                 // absente du menu par défaut
    'can' => ['view visits'],           // toutes exigées
    'active' => ['visits.calendar'],
],
```

Les mots-clés servent à la recherche : « agenda » trouve « Calendrier des
visites ». Les routes exclues sont listées dans la même classe avec leur motif.

---

## 4. Modèle de données

Nouvelle migration sur `company_settings` (ne jamais modifier une migration
versionnée) :

| Colonne | Type | Rôle |
|---|---|---|
| `app_name` | `string(40)`, nullable | Nom court. Vide : « 4M Santé ». |
| `app_tagline` | `string(60)`, nullable | Sous-titre. Vide : « Diagnostic & expertise ». |
| `logo_path` | `string`, nullable | Fichier envoyé, sur le disque privé (`storage/app/private/identity`). |
| `navigation` | `json`, nullable | Organisation du menu. Vide : menu par défaut. |

La colonne `logo` existante (adresse web) est conservée. Ordre de priorité du
logo : `logo_path`, puis `logo`, puis `public/img/logo.png`.

Exemple de contenu de `navigation` :

```json
{
  "version": 1,
  "groups": [
    {
      "key": "reception",
      "label": "Réception",
      "items": [
        { "route": "visits.index", "label": "Consultations" },
        { "route": "visits.calendar", "icon": "visits" },
        { "route": "clients.index", "hidden": true }
      ]
    },
    { "key": "custom-1", "label": "Raccourcis", "items": [] }
  ]
}
```

- `label` et `icon` ne sont enregistrés que s'ils diffèrent du catalogue.
- Une entrée retirée du menu par défaut est conservée avec `hidden: true`, pour
  la distinguer d'une page ajoutée par une nouvelle version.

**Pourquoi une colonne JSON plutôt que des tables ?** Le menu est lu et
enregistré d'un seul bloc, et il n'est jamais interrogé entrée par entrée. Le
rétablissement du menu par défaut consiste à vider la colonne.

---

## 5. Construction du menu

`Navigation::groups()` reste le point d'entrée unique :

1. `navigation` vide : renvoyer le menu par défaut, identique à l'actuel.
2. Sinon, appliquer l'ordre, les libellés et les icônes enregistrés.
3. Ignorer une route qui n'existe plus dans le catalogue.
4. Ajouter à la fin de son groupe d'origine toute page du menu par défaut absente
   de la configuration (page apportée par une nouvelle version). Si ce groupe a
   été supprimé, il est recréé en fin de menu.
5. Filtrer par permission et masquer les groupes vides, comme aujourd'hui.

Si la configuration est illisible, le menu par défaut est affiché et un
avertissement est écrit dans le journal : l'application reste utilisable.

**Entrée active.** Avec « Visites » et « Nouvelle visite » au menu, les deux
correspondraient à la page de création. L'entrée dont la route est exactement
celle de la page l'emporte ; à défaut, la règle actuelle s'applique.

**Fil d'Ariane.** Il utilise les libellés personnalisés. Une page masquée du menu
garde son fil d'Ariane, avec son groupe et son nom par défaut.

---

## 6. Interface d'administration

### 6.1 Routes

Dans le groupe `settings` existant, protégé par `manage settings` :

| Méthode | URL | Nom | Rôle |
|---|---|---|---|
| GET | `/settings/apparence` | `settings.appearance.edit` | Afficher l'écran |
| PUT | `/settings/apparence/identite` | `settings.appearance.identity` | Enregistrer le nom et le logo |
| PUT | `/settings/apparence/menu` | `settings.appearance.menu` | Enregistrer le menu |
| DELETE | `/settings/apparence/menu` | `settings.appearance.menu.reset` | Rétablir le menu par défaut |

Une route publique, `GET /identite/logo/{file}` (`identity.logo`), sert le logo
envoyé, y compris sur la page de connexion. Elle ne donne accès à aucun autre
fichier. Le dossier `storage` n'est pas accessible au serveur web de
l'hébergement (`~/repositories` est privé) : le lien `storage` y répond 403.

Un lien depuis « Paramètres du centre » mène à cet écran.

### 6.2 Écran

```
Apparence et menu
──────────────────────────────────────────────────────────────────────────
Identité
  [logo]  [ Choisir une image ]  [ Revenir au logo d'origine ]
  Nom affiché [ 4M Santé            ]   Sous-titre [ Diagnostic & expertise ]
                                                              [Enregistrer]
──────────────────────────────────────────────────────────────────────────
Menu                                              [Rétablir le menu d'origine]
  ▾ Accueil                                  [Renommer] [Monter] [Descendre]
      Consultations   (d'origine : Visites)  [Modifier] [Monter] [Descendre] [Masquer]
      Patients & clients                     [Modifier] [Monter] [Descendre] [Masquer]
      + Ajouter une page
  + Ajouter un groupe
                                                      [Enregistrer le menu]
```

- **Ajouter une page** ouvre une liste avec recherche : nom, description et
  « Visible par » (rôles ayant les permissions requises). Les pages déjà au menu
  y sont signalées et ne peuvent pas être ajoutées deux fois.
- **Modifier** permet de changer le nom, l'icône (parmi celles du projet) et le
  groupe. Le nom d'origine reste affiché.
- **Affichage limité** : ce badge signale, sans ouvrir « Modifier », une entrée
  réservée à une partie des utilisateurs (« Assureurs », § 3.2). Le bouton
  « Toujours afficher », sur la même ligne, lève la limite.
- **Supprimer un groupe** n'est possible que s'il est vide.
- **Rétablir le menu d'origine** demande une confirmation (`data-confirm`) et ne
  touche pas à l'identité.
- Rien n'est appliqué avant « Enregistrer le menu ».

### 6.3 Emplacements de l'identité

| Emplacement | Logo | Nom |
|---|---|---|
| Barre latérale | ✓ | Nom court et sous-titre |
| Onglet du navigateur (icône et titre) | ✓ | Nom court ; vide : `APP_NAME`, comme avant |
| Page de connexion | ✓ | Titre de l'onglet : nom court. Page : nom complet du centre (`company_settings.name`) |
| Factures, devis et balance imprimés | ✓ (§ 2.3, point 1) | Inchangé |

Le caducée rouge et le logo ISO 9001 des documents imprimés ne changent pas.

---

## 7. Validation et sécurité

| Donnée | Règle |
|---|---|
| Route d'une entrée | Présente au catalogue, une seule fois dans le menu |
| Libellés | Obligatoires pour un groupe ; 40 caractères au plus ; échappés à l'affichage |
| Icône | Présente dans `Navigation::ICONS` |
| Taille du menu | 12 groupes au plus |
| « Paramètres du centre » | **Ne peut pas être masqué** : sinon l'administrateur perdrait l'accès à cet écran par le menu |
| Logo | PNG ou JPEG, 1 Mo au plus, de 64 à 2 000 px de côté |

- Le **SVG est refusé** : il peut contenir du code exécuté par le navigateur.
- Le type du logo est vérifié sur son contenu, et le fichier reçoit un nom
  aléatoire. L'ancien fichier n'est supprimé qu'après l'enregistrement du nouveau.
- La limite de 1 Mo reste sous celle du serveur (`upload_max_filesize` = 2 Mo).
- Les contrôles d'accès restent portés par les routes, sans changement.

---

## 8. Fichiers concernés

| Fichier | Changement |
|---|---|
| `app/Support/PageCatalog.php` | **Nouveau** : pages décrites et routes exclues |
| `app/Support/Navigation.php` | Menu construit depuis le catalogue et la configuration |
| `app/Models/CompanySetting.php` | Nouvelles colonnes, `logoUrl()`, nom et sous-titre avec valeurs par défaut |
| `app/Http/Controllers/AppearanceController.php` | **Nouveau** |
| `routes/web.php` | 5 routes (§ 6.1) |
| `resources/views/settings/appearance.blade.php` | **Nouveau** |
| `resources/views/settings/edit.blade.php` | Lien vers l'écran ; champ « logo » (adresse web) retiré du formulaire |
| `resources/views/layouts/navigation.blade.php`, `app.blade.php`, `guest.blade.php` | Logo et nom configurables |
| `resources/views/invoices/print.blade.php`, `devis/print.blade.php`, `finance/balance-statements/print.blade.php` | `logoUrl()` (§ 2.3, point 1) |
| `resources/views/guide/index.blade.php` | Mode d'emploi du nouvel écran |

Le retrait du champ « logo » du formulaire ne doit pas effacer la valeur déjà
enregistrée : elle reste utilisée tant qu'aucun fichier n'est envoyé.

---

## 9. Tests prévus

### 9.1 Catalogue (`tests/Feature/PageCatalogTest.php`)

- Toute route GET nommée et sans paramètre est **décrite ou exclue** : l'ajout
  d'une page non décrite fait échouer les tests.
- Toute page du catalogue a un nom, une description et une icône existante.
- Les permissions du catalogue sont celles des routes.

### 9.2 Menu et identité (`tests/Feature/AppearanceTest.php`)

- Sans configuration, le menu est identique à l'actuel.
- Renommer, déplacer, masquer et ajouter une page ; créer un groupe.
- Un utilisateur sans permission ne voit pas une page ajoutée et reçoit toujours
  403 sur son URL.
- Page inconnue, doublon et masquage de « Paramètres du centre » refusés.
- Une nouvelle page par défaut apparaît malgré une configuration enregistrée.
- Configuration illisible : menu par défaut affiché.
- Une seule entrée active sur « Nouvelle visite ».
- Rétablissement du menu par défaut, sans effet sur l'identité.
- Logo : envoi, remplacement, retour à l'origine ; SVG et fichier trop lourd refusés.
- Accès refusé sans `manage settings`.

### 9.3 Non-régression

Les tests existants du menu (`UiLotOneTest`, `UiLotFourTest`) et la suite complète
doivent rester au vert.

### 9.4 Vérifications manuelles (sandbox)

- Menu à 1366 px et 390 px, déplié et replié, avec un libellé de 40 caractères.
- Logo horizontal, vertical et carré dans le menu, la connexion et une facture.
- Connexion avec chaque rôle après une personnalisation du menu.

---

## 10. Critères d'acceptation

- [ ] L'administrateur renomme « Visites » : le menu et le fil d'Ariane changent.
- [ ] Il ajoute « Calendrier des visites » en cherchant « agenda ».
- [ ] Il réordonne et masque des entrées, et crée un groupe.
- [ ] Il change le logo et le nom sans intervention technique.
- [ ] Il rétablit le menu d'origine en une action.
- [ ] Aucun utilisateur n'obtient un accès qu'il n'avait pas.
- [ ] Sans personnalisation, le menu ne change pas, hormis les liens qui
      menaient à une erreur 403 (§ 3.4).

---

## 11. Déploiement et exploitation

1. Déployer `develop` sur le sandbox, selon `AGENTS.md`, puis faire la recette.
2. La migration ajoute des colonnes vides : le logo et le nom restent identiques
   avant la première personnalisation (le champ `logo` actuel est vide sur le
   sandbox et en production, vérifié le 24/12/2026).
3. Le lien `storage` n'est pas utilisé : aucun droit à modifier sur le serveur
   (§ 6.1).
4. Le logo envoyé est stocké hors de Git : l'inclure dans les sauvegardes.
5. Le sandbox et la production ont chacun leur configuration : le menu validé
   en recette sera à ressaisir en production.

---

## 12. Risques et limites connus

| Risque ou limite | Réponse |
|---|---|
| Le nom du menu diffère du titre de la page (« Consultations » / « Visites ») | Nom d'origine affiché dans l'éditeur. Le vocabulaire général est une évolution possible (§ 14). |
| Le guide et le manuel PDF citent les noms d'origine | À signaler au client ; ils ne suivent pas les changements. |
| Deux administrateurs modifient le menu en même temps | Le dernier enregistrement l'emporte. |
| Pas d'historique des modifications | Le menu d'origine peut toujours être rétabli. |

---

## 13. Plan d'implémentation (après validation de ce document)

**Préalable** : partir du `develop` du serveur sandbox. Au 24/12/2026, il contient
des travaux absents de GitHub, dont la page « Guide d'utilisation ».

1. Créer `feature/menu-configurable` depuis ce `develop`.
2. Catalogue, tests du § 9.1 et menu par défaut construit depuis le catalogue.
3. Migration, modèle et fusion de la configuration (§ 5).
4. Identité : logo, nom et emplacements du § 6.3.
5. Écran « Apparence et menu », puis mise à jour du guide.
6. `php artisan test`, Pint et `php -l` sur les fichiers touchés ;
   `npm run build` si les styles compilés doivent changer.
7. Fusion dans `develop`, déploiement sur le sandbox, vérifications du § 9.4.
8. Recette du client ; production sur validation explicite.

---

## 13 bis. Avancement

- Implémenté sur `feature/menu-configurable` (24/12/2026), étapes 1 à 6.
- Tests : `PageCatalogTest` (3 tests) et `AppearanceTest` (20 tests) ; suite
  complète au vert.
- Vérifié dans un navigateur à 1366 px et 390 px : renommage, ajout par
  recherche, déplacement, masquage, nouveau groupe, logo, nom, rétablissement.
- Reste à faire : recette du client sur le sandbox, puis production sur
  validation explicite.

---

## 14. Évolutions possibles (hors périmètre)

- Vocabulaire configurable dans toute l'application (« Patient », « Visite »…).
- Couleur principale configurable.
- Menu différent par rôle.
- Liens vers des sites externes ou vers des listes déjà filtrées.
- Listes de choix et textes des documents imprimés configurables.
