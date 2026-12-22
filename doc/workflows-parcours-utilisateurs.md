# Workflows et parcours utilisateurs — Labo 4M

**Projet** : Labo 4M / Centre 4M de santé du diagnostic et de l'expertise
**Stack** : Laravel 13, PHP 8.4, Blade + Alpine.js + Tailwind, Vite, base SQLite (dev)
**Document établi à partir du code** (contrôleurs, modèles, routes et vues) — session du 18/09/2026.
**Portée** : décrit qui fait quoi, dans quel ordre, et à quels endroits du code. Aucun code n'a été modifié.

---

## Sommaire

1. [Vue d'ensemble](#1-vue-densemble)
2. [Rôles et permissions](#2-rôles-et-permissions)
3. [Authentification et accès](#3-authentification-et-accès)
4. [Navigation globale et recherche](#4-navigation-globale-et-recherche)
5. [Tableau de bord](#5-tableau-de-bord)
6. [Clients, agents, sites et contrats](#6-clients-agents-sites-et-contrats)
7. [Assureurs](#7-assureurs)
8. [Visites et examens](#8-visites-et-examens)
9. [Factures](#9-factures)
10. [Devis](#10-devis)
11. [Paiements](#11-paiements)
12. [Services et réactifs](#12-services-et-réactifs)
13. [Paramètres société](#13-paramètres-société)
14. [Profil utilisateur](#14-profil-utilisateur)
15. [Parcours bout-en-bout](#15-parcours-bout-en-bout)
16. [Récapitulatif des états (statuts)](#16-récapitulatif-des-états-statuts)

---

## 1. Vue d'ensemble

Le système gère le cycle de vie complet d'un laboratoire d'analyses :

```
Client / Assureur
      │
      ├── Visite (planifiée → réalisée)  ──► Examens + résultats
      │                                            │
      │                                            ▼
      ├── Devis (brouillon → envoyé → accepté) ──► Facture (brouillon)
      │                                               │
      └──────────────────────────────────────────────►│
                                                      ▼
                                    Facture → envoyée → paiements
                                                      │      │
                                                      ▼      ▼
                                              partiel / payée → SFEC
```

Trois grandes familles de facturation coexistent :

| Famille | Modèle | Déclencheur | Modifiable ? |
|---|---|---|---|
| **Facture ordinaire** | `Invoice` (`invoice_type = standard`) | Formulaire manuel ou depuis un devis | Oui si `brouillon` |
| **Facture contrôle alimentaire** | `Invoice` (`invoice_type = controle_alimentaire`) | Formulaire manuel avec produits alimentaires | Oui si `brouillon` |
| **Facture de sommation d'assurance** | `Invoice` (`is_statement = true`) | Sélection mensuelle de visites réalisées | Non (générée) |

Le module **Devis** réutilise le même moteur de lignes que la facture (items, remises, TVA) mais ne gère ni SFEC ni paiements.

---

## 2. Rôles et permissions

Définis dans `database/seeders/RolesAndPermissionsSeeder.php`.

### Rôles

| Rôle | Droits résumés |
|---|---|
| **admin** | Toutes les permissions + `manage settings` (Paramètres) + gestion utilisateurs/rôles |
| **editor** | Exploitation courante : clients, factures, devis, visites, paiements, services, réactifs |
| **user** | Uniquement `view dashboard` |

### Permissions déclarées

`manage users`, `view users`, `create user`, `edit user`, `delete user`, `manage roles`,
`view roles`, `view dashboard`, `view clients`, `create client`, `edit client`, `delete client`,
`view invoices`, `create invoice`, `edit invoice`, `delete invoice`, `manage payments`, `print invoice`,
`view visits`, `create visit`, `edit visit`, `delete visit`, `manage services`, `manage reagents`,
`manage settings`, `view devis`, `create devis`, `edit devis`, `delete devis`, `print devis`, `convert devis`.

### Rôle d'accès réel des routes (`routes/web.php`)

| Route / groupe | Middleware |
|---|---|
| `/` (accueil) | public |
| `/dashboard` | `auth`, `verified` |
| `/profile/*`, `/search` | `auth` |
| `clients.*`, `assureurs.*`, `invoices.*`, `devis.*`, `payments.*`, `visits.*`, `services.*`, `reagents.*` | `auth` + `role:admin,editor` |
| `settings.*` (Paramètres) | `auth` + `role:admin` |

> Le contrôle d'affichage du menu est également fait côté vue avec `@canany` / `@can` (`resources/views/layouts/navigation.blade.php`).

---

## 3. Authentification et accès

Routes dans `routes/auth.php`.

### 3.1 Connexion

1. L'internaute arrive sur `/` (page publique `welcome.blade.php`).
2. Il clique « Log in » → `GET /login` (`AuthenticatedSessionController@create`).
3. Il saisit email + mot de passe → `POST /login`.
4. Redirection vers `/dashboard`.
5. Déconnexion via le menu utilisateur (sidebar, en bas) → `POST /logout`.

### 3.2 Mot de passe oublié / réinitialisation

- `GET /forgot-password` → saisie de l'email.
- `POST /forgot-password` → envoi du lien de réinitialisation.
- `GET /reset-password/{token}` → nouveau mot de passe.
- `POST /reset-password` → enregistrement.

### 3.3 Vérification d'email et confirmation de mot de passe

- `GET /verify-email`, `GET /verify-email/{id}/{hash}`, `POST /email/verification-notification`.
- `GET|POST /confirm-password` (confirmation avant action sensible).
- `PUT /password` (changement de mot de passe dans le profil).

> `User` par défaut **ne signe pas** `MustVerifyEmail` (ligne commentée dans `app/Models/User.php:5`) : la vérification n'est donc pas obligatoire tant qu'aucun utilisateur n'implémente ce contrat.

---

## 4. Navigation globale et recherche

### 4.1 Menu latéral (`layouts/navigation.blade.php`)

Ordre des entrées, chacune conditionnée par permission :

1. **Dashboard**
2. **Clients**
3. **Factures**
4. **Devis**
5. **Paiements**
6. **Visites**
7. **Services**
8. **Assureurs**
9. **Réactifs**
10. **Paramètres** (admin uniquement)

Le menu est rétractable : large au survol (`w-72`), réduit aux icônes au repos (`w-20`). En bas, le bloc utilisateur donne accès à **Profil** et **Log Out**.

### 4.2 Recherche globale (`layouts/topbar.blade.php`)

- Champ dans la barre supérieure, masqué en mobile (`hidden md:flex`).
- À partir de 2 caractères, appel AJAX `GET /search?q=...` (`SearchController@search`).
- Résultats groupés : **Clients** (nom, téléphone, email, max 5) et **Factures** (numéro, bon, PEC, nom du client, max 5).
- Clic sur un résultat → fiche client ou fiche facture.

### 4.3 Cloche de notifications

- Badge orange = nombre de réactifs en stock bas (`quantity <= min_quantity`).
- Clic → liste des alertes, lien vers `reagents.index`.

---

## 5. Tableau de bord

`InvoiceController@dashboard()` — `resources/views/dashboard.blade.php`. Accessible à tout utilisateur connecté (`view dashboard`).

### Contenu

- **4 cartes KPI** :
  - Chiffre d'affaires total (hors factures annulées) + montant payé.
  - CA du mois + évolution % par rapport au mois précédent + nombre de factures du mois.
  - Factures « en attente » (statuts `envoyee` + `partiel`) + nombre de brouillons.
  - Nombre de clients + nouveaux clients du mois.
- **Graphiques** (Chart.js) : évolution du CA sur 6 mois, répartition des factures par statut (payée / partielle / impayée), évolution du nombre d'examens sur 6 mois.
- **Alertes stock bas** (liste des réactifs).
- **Dernières factures** (10) avec numéro, patient, date, nombre d'examens, montant, dernier mode de paiement, statut, actions Voir / Imprimer.

---

## 6. Clients, agents, sites et contrats

`ClientController` — routes `clients.*` (admin/editor).

### 6.1 Les trois types de clients

| Type | Usage | Champs spécifiques |
|---|---|---|
| **particulier** | Patient individuel | `recipient_type = individual` |
| **entreprise** | Société cliente | `company_name`, `company_nif`, `company_rcs`, `is_taxable`, sites, agents |
| **assureur** | Compagnie d'assurance (modèle `Insurer`, table `clients`) | remise négociée `discount_rate` |

Champs communs : `name`, `email`, `phone`, `address`, `city`, `niu` (normalisé majuscules + règle NIU), `rccm`, `contact_name`, `contact_phone`, `notes`.

### 6.2 Parcours « créer un client »

1. **Clients → Nouveau** (`clients.create`).
2. Choix du type (`particulier`, `entreprise`, `assureur`) — validation `in:assureur,entreprise,particulier`.
3. Saisie des coordonnées. Le NIU est normalisé et validé par `App\Rules\NiuRule`.
   Téléphone et email sont facultatifs pour `recipient_type = individual` et
   obligatoires pour `business`, `government` et `foreign` (exigences de l'API
   SFEC réelle, cf. `doc/refonte-facturation-periodique.md` § 16). Le RCCM est
   facultatif pour tous les types.
4. **Prise en charge assurance optionnelle à la création** (`link_type`) :
   - `assureur` → crée dans la même transaction le client et un `InsuranceContract` actif (`assureur_id`, `coverage_rate`), pour un `particulier` ou une `entreprise` uniquement ; un client `assureur` ne peut pas être rattaché à un contrat ;
   - plus de liaison « à une entreprise » ni de création automatique d'`Agent` depuis la création client (les agents s'ajoutent depuis la fiche client).
5. Enregistrement → retour à la liste.

### 6.3 Fiche client (`clients.show`)

Regroupe :

- **Coordonnées** et informations société.
- **Agents** (employés / assurés) : ajout et suppression à la volée (`storeAgent`, `destroyAgent`).
- **Sites** (lieux de prélèvement) : ajout / suppression (`storeSite`, `destroySite`), ordonnés par `sort_order` puis `name`.
- **Contrats d'assurance** (`storeContract`, `updateContract`, `destroyContract`) : `insurer_id`, `coverage_rate`, `start_date`, `end_date`, `is_active`. Numérotés automatiquement `CTR-YYYY-NNNN` (`InsuranceContract::booted()`).
- **Factures** du client (paginées).

> `Client::activeContract()` retourne le contrat actif (non expiré) le plus récent — utilisé pour préremplir la couverture assurance lors de la facturation/visite.

### 6.4 Parcours « supprimer un client »

Suppression directe (`destroy`) ; à utiliser avec prudence car les factures/visites référencent le client (pas de soft-delete).

---

## 7. Assureurs

`InsurerController` — routes `assureurs.*`. `Insurer` hérite de `Client` avec un *global scope* `type = assureur`.

### 7.1 Liste des assureurs (`assureurs.index`)

Affiche nom, contact, téléphone, email, nombre de contrats, taux de remise négocié, initiales.

### 7.2 Fiche assureur / assurés (`assureurs.assures`)

1. Liste des **contrats** (assurés reliés) avec leur taux de couverture.
2. **Relier un assuré** :
   - soit en choisissant un client existant (`mode = existing`),
   - soit en créant un nouveau particulier (`mode = new` : nom + téléphone).
   - Saisie du `coverage_rate` et de l'état actif.
   - Un même client ne peut pas être relié deux fois au même assureur.
3. **Modifier** un contrat (`updateAssure` : taux + actif) ou **détacher** l'assuré (`destroyAssure`).
4. **Remise négociée** (`updateDiscount`) : taux global de l'assureur. Règle métier : une remise **> 0 doit être ≥ 10 %** (sinon message d'erreur).
5. Historique des **factures de sommation** de l'assureur, avec leurs paiements.

---

## 8. Visites et examens

`VisitController` — routes `visits.*`. Modèle `Visit` (table `visites`).

### 8.1 Statuts d'une visite

| Statut | Signification |
|---|---|
| `planifiee` | Programmée |
| `realisee` | Prélèvement/examen effectué — **seules celles-ci sont facturables en sommation** |
| `annulee` | Annulée |
| `absent` | Client absent |

### 8.2 Parcours « créer une visite »

1. **Visites → Nouvelle** (`visits.create`). Clients éligibles : `entreprise` ou `particulier`.
2. Renseigner :
   - client, agent(s) / bénéficiaire, objet ;
   - date de visite, contrat d'assurance éventuel (`insurance_contract_id`), statut ;
   - remise globale (`discount_value` en %, converti en `pourcentage`/`aucun` par `normalizeDiscount`) ;
   - `patient_paid` (montant déjà réglé par le patient).
   - **Bloc contrôle alimentaire** : `produit_alimentaire`, `numero_lot`, `origine_produit`, `date_prelevement`, `type_controle` (`routine|surveillance|plainte|certification`), `statut_resultat` (`en_attente|conforme|non_conforme`).
   - **Lignes d'examen** : service, quantité, prix unitaire, remise ligne, et champs de résultat (`result`, `resultat_valeur`, `unite_mesure`, `valeur_limite`, `est_conforme`).
3. Contrôles métier :
   - le contrat d'assurance doit correspondre au client sélectionné (`validateVisit` + vérif dans `store`) ;
   - les agents sélectionnés doivent appartenir au client (`agentsBelongToClient`).
4. `syncAgents` + `syncExamLines` puis `Visit::recalculate()`.
5. Redirection vers la fiche visite.

### 8.3 Calcul des montants (`Visit::recalculate()`)

```
sous-total ligne = quantité × prix (prix unitaire sinon prix du service)
remise ligne     = % ou montant fixe, plafonnée au total ligne
net ligne        = total ligne − remise
subtotal         = somme(net lignes)
remise globale   = % ou montant fixe, plafonnée au subtotal
total            = subtotal − remise globale
part assurance   = total × coverage_rate / 100   (si contrat)
part patient     = total − part assurance
```

### 8.4 Fiche visite (`visits.show`)

Affiche le détail, les examens, le contrat, et l'éventuelle facture de sommation liée (`statementItems`). Si la visite est facturée (`isBilled()`), elle ne peut plus être modifiée ni supprimée.

### 8.5 Calendrier (`visits.calendar`)

Vue mensuelle des visites groupées par jour (`visit_date`), paramètre `?month=YYYY-MM`.

---

## 9. Factures

`InvoiceController` + `StatementController` — routes `invoices.*`.

### 9.1 Cycle de vie (statuts)

```
brouillon ──► envoyee ──► partiel ──► payee
    │            │            │
    └────────────┴────────────┴──► annulee
```

| Statut | Défini par |
|---|---|
| `brouillon` | Création / conversion de devis |
| `envoyee` | Passage manuel (`updateStatus`) |
| `partiel` | Calculé automatiquement à chaque paiement insuffisant (`Payment::created`) |
| `payee` | Calculé automatiquement quand `paid_amount >= total` |
| `annulee` | Passage manuel |

La facture passe en `partiel`/`payee` **automatiquement** via les hooks du modèle `Payment` (`app/Models/Payment.php:30-44`) ; aucun passage manuel n'est nécessaire après un encaissement.

### 9.2 Numérotation automatique (`Invoice::booted()`)

- Facture : `F-4M-YYYY-NNNNNN-HHMM-XXXX` (les numéros historiques `F-4M-YYYY-NNNNNN` restent valides)
- Bon : `BON-YYYY-NNNNNN`
- Prise en charge (si contrat d'assurance) : `PEC-YYYY-NNNNNN`

### 9.3 Créer une facture ordinaire (`invoices.create` → `store`)

1. Sélection d'un client existant **ou** d'un client de passage (`walk_in_name`).
2. Choix : agent, date, échéance (`due_date ≥ date`), contrat d'assurance éventuel, type de destinataire (`business|individual|government|foreign`), devise (`XAF|USD`), TVA, remise globale.
3. Optionnel : `subject`, `sample_nature`, `company_site` (métadonnées mission).
4. Ajout dynamique de **lignes** (`items[]`) : service (optionnel), description, type (`analyse|consultation|prelevement|frais`), quantité, prix, remise ligne.
5. `InvoiceItem::booted()` calcule `discount_amount` et `net_amount` par ligne, puis `Invoice::recalculate()` consolide.
6. Redirection vers la fiche facture.

> `invoice_type` : `standard` (défaut) ou `controle_alimentaire` (case à cocher dans le formulaire).

### 9.4 Modifier / supprimer

- **Édition** : uniquement si statut `brouillon` et **pas** une sommation. Les items sont supprimés puis recréés.
- **Suppression** : uniquement si `brouillon` ou `annulee`.

### 9.5 Facture contrôle alimentaire

Même parcours que la facture ordinaire, avec `invoice_type = controle_alimentaire`. Filtrée dans la liste via `?controle_alimentaire=1`. Le catalogue distingue les services alimentaires (`Service::is_alimentaire`, via `ServiceCategory.group = alimentaire`).

### 9.6 Facture de sommation d'assurance

**Parcours** (`StatementController` + `StatementService`) :

1. **Factures → Nouvelle facture de sommation** (`invoices.statement.create`), éventuellement `?insurer_id=...`.
2. Sélection : assureur, mois (`YYYY-MM`), société assurée (ou « toutes »).
3. Chargement AJAX des options (`invoices.statement.options`) :
   - visites `realisee` de la période, reliées à un contrat de l'assureur, **non encore facturées** (`whereDoesntHave('statementItems')`) ;
   - regroupement par agent, ou par client si plusieurs agents, ou si « toutes » (`StatementService@options:69-72`).
4. Coche des visites à facturer + remise (règle : `> 0` ⇒ `≥ 10 %`) + métadonnées de mission (`subject`, `sample_nature`, `company_site`).
5. `StatementService@create` génère **une** facture `is_statement = true` :
   - `client_id = insurer->id`, `recipient_type = business`, `tax_rate = 0` ;
   - une ligne par visite, avec `source_visit_id`, montants, `company_name`, `assured_name`, `coverage_rate`, `insurance_part` ;
   - total recalculé sur la base de la part assurance (`Invoice::recalculateStatement`) ;
   - la visite devient « facturée » (présence d'un `statementItem`).
6. Une visite déjà facturée ne peut plus être sélectionnée ni modifiée/supprimée.
7. Les factures de sommation **ne sont pas modifiables manuellement** ; il faut les supprimer et régénérer.

### 9.7 Encaissement et SFEC

- Enregistrement des paiements directement sur la fiche facture (voir §11).
- **Certification SFEC** (`invoices.certify` → `SfecService`) — conditions préalables :
  1. facture non déjà certifiée ;
  2. statut ≠ `brouillon` ;
  3. au moins un paiement enregistré ;
  4. NIU valide du destinataire si `recipient_type = business`.
- Appel HTTP à l'API SFEC (`production` ou `sandbox` selon `CompanySetting.sfec_environment` et la clé API correspondante). En cas de succès, la facture stocke numéro, date, signatures, QR code et identifiant de certification.

### 9.8 Impression (`invoices.print`)

Vue imprimable `invoices/print.blade.php` (+ partiels `_statement_print`, `_statement_tables` pour les sommations), utilisant `CompanySetting::instance()`.

---

## 10. Devis

`DevisController` — routes `devis.*` (module ajouté le 17/09/2026).

### 10.1 Cycle de vie

```
brouillon ──► envoye ──► accepte ──► converti (crée une facture)
     │           │           │
     └───────────┴───────────┴──► refuse
```

| Statut | Rôle |
|---|---|
| `brouillon` | En cours de rédaction — seul état modifiable/supprimable |
| `envoye` | Transmis au client |
| `accepte` | Accord du client |
| `refuse` | Refusé |
| `converti` | Facture générée (`invoice_id` renseigné) |

Numérotation automatique : `D-4M-YYYY-NNNNNN`.

### 10.2 Parcours

1. **Devis → Nouveau** (`devis.create`) : client existant ou passage, agent, date, échéance (= validité), devise, TVA, remise, notes, lignes d'articles (service + description + quantité + prix + remise).
2. `DevisItem` calcule `discount_amount` / `net_amount`, puis `Devis::recalculate()` consolide.
3. **Fiche devis** : statut modifiable (`devis.status`), impression (`devis.print`).
4. **Conversion en facture** (`devis.convert`) :
   - autorisée seulement depuis `envoye` ou `accepte` ;
   - crée une `Invoice` `brouillon` (mêmes champs + items), numéro `F-4M-...` ;
   - passe le devis en `converti` et lie `invoice_id` ;
   - redirection vers la facture créée.
5. Le devis n'est pas supprimable/modifiable dès qu'il n'est plus `brouillon`.

### 10.3 Impression

Vue `devis/print.blade.php` : mention « DEVIS » et date de validité, sans blocs SFEC ni paiements.

---

## 11. Paiements

`PaymentController` — routes `payments.*`.

### 11.1 Saisie d'un paiement (`payments.store`, sur la fiche facture)

1. Saisie du montant (format français accepté : espaces, virgule décimale — normalisé dans `store`).
2. Choix de la **date**, du **mode** (`especes | virement | mobile_money | cheque | carte`), du **payeur** (`assurance` ou `patient`), référence et notes.
3. Contrôle du plafond :
   - si payeur `assurance` → montant ≤ **part assurance restante** ;
   - si payeur `patient` → montant ≤ **part patient restante** (ticket modérateur).
   - Erreur explicite en cas de dépassement.
4. Enregistrement → les accesseurs `insuranceRemaining` / `patientRemaining` sont recalculés, et les hooks `Payment` mettent à jour `paid_amount` et le statut de la facture.

### 11.2 Suppression d'un paiement

`payments.destroy` → recalcul automatique du `paid_amount` et du statut (retour à `partiel` ou statut précédent).

### 11.3 Suivi des paiements (`payments.index`)

Tableau de bord de trésorerie avec :

- **Filtres** : recherche (n° facture, bon, PEC, client), période, mode, payeur, client, statut de facture.
- **Indicateurs** : total encaissé, nombre de paiements, répartition par payeur et par mode, évolution mensuelle.
- **Onglet/Tableau des impayés** : factures non annulées dont `paid_amount < total`, avec total dû, nombre, montant échu (`due_date < aujourd'hui`) et répartition par client.
- Deux paginations distinctes (`payments` et `impayes_page`).

---

## 12. Services et réactifs

### 12.1 Services (`ServiceController`)

- Catalogue de prestations classées par `ServiceCategory` (`group` = `medical` ou `alimentaire`, `sort_order`).
- Liste filtrable par recherche (nom/code), catégorie et groupe (`?group=medical|alimentaire`).
- CRUD : catégorie, nom, code, `classification_code`, prix, description, actif.
- Dans la vue `alimentaire`, affiche aussi les dernières visites avec `produit_alimentaire` renseigné.
- Les services inactifs (`is_active = false`) n'apparaissent pas dans les formulaires de facture/visite/devis.

### 12.2 Réactifs (`ReagentController`)

- Suivi de stock : nom, référence, unité, quantité, quantité min, quantité max.
- Filtre `?low_stock=1` et compteur global des stocks bas (`quantity <= min_quantity`).
- CRUD complet.
- Le compteur alimente le badge de la cloche et l'encart « Alertes stock bas » du dashboard.

---

## 13. Paramètres société

`CompanySettingController` — routes `settings.*` (admin uniquement). Enregistrement singleton `CompanySetting::instance()`.

Champs éditables :

- Identité : `name`, `logo`, `address`, `phone`, `email`.
- Fiscalité : `niu` (règle NIU, obligatoire), `nif`, `rc`, `patente`, `cnss`.
- Banque : `bank_name`, `bank_rib`.
- **SFEC** : `sfec_api_key` (production), `sfec_api_key_sandbox`, `sfec_environment` (`production|sandbox`).

Ces informations alimentent les impressions de factures/devis et la certification SFEC.

---

## 14. Profil utilisateur

`ProfileController` — routes `profile.*` (tout utilisateur connecté).

- **Modifier** nom/email (`profile.update`) : si l'email change, `email_verified_at` est réinitialisé.
- **Changer le mot de passe** (`password.update`, formulaire séparé).
- **Supprimer son compte** (`profile.destroy`) : confirmation par mot de passe, déconnexion et suppression.

---

## 15. Parcours bout-en-bout

### Parcours A — Patient de passage (facturation au comptoir)

1. Connexion → Dashboard.
2. **Factures → Nouvelle**.
3. Laisser le client vide et saisir le nom du client de passage (`walk_in_name`).
4. Ajouter les examens (lignes), valider.
5. Facture créée en `brouillon`, numéro `F-4M-...`.
6. **Envoyée** puis encaissement partiel/total → statut `partiel`/`payee` automatique.
7. Impression de la facture.

### Parcours B — Client entreprise / assuré

1. Fiche client (existant ou créé) avec contrat d'assurance actif.
2. Créer la facture ou la visite en sélectionnant le contrat.
3. Le système calcule part assurance / part patient selon `coverage_rate`.
4. Encaisser la part patient (ticket modérateur) puis, le cas échéant, la part assurance.
5. Certification SFEC possible si NIU renseigné.

### Parcours C — Laboratoire de terrain : visite → sommation mensuelle

1. Créer les **visites** (planifiées), renseigner prestations et résultats.
2. Passer les visites en `realisee` après prélèvement.
3. Fin de mois : **Factures → Sommation**, choisir assureur + mois.
4. Le service liste les visites réalisées non encore facturées ; cocher et générer.
5. La facture de sommation regroupe les visites (remise assureur ≥ 10 %).
6. Suivre les paiements dans **Paiements** (impayés, échus).

### Parcours D — Devis puis facture

1. **Devis → Nouveau**, saisir les lignes, enregistrer (`brouillon`).
2. Envoyer au client → statut `envoye`.
3. Client accepte → statut `accepte`.
4. **Convertir** → facture `brouillon` liée, devis `converti`.
5. Encaisser la facture.

### Parcours E — Contrôle alimentaire

1. Visite ou facture avec `invoice_type = controle_alimentaire` : produit, lot, origine, date de prélèvement, type de contrôle.
2. Saisie des résultats (valeur, unité, limite, conformité).
3. Facturation des analyses alimentaires (`ServiceCategory.group = alimentaire`).

### Parcours F — Gestion des stocks

1. Dashboard/topbar signale un stock bas.
2. **Réactifs** → filtrer les stocks bas → ajuster la quantité (réapprovisionnement).
3. Le badge disparaît quand `quantity > min_quantity`.

### Parcours G — Administration

1. **Paramètres** : renseigner identité, NIUs, coordonnées bancaires et clés SFEC.
2. Gérer utilisateurs/rôles (permissions déclarées, commandes artisan/tinker selon besoin).
3. Suivre le CA global et les impayés (Dashboard + Paiements).

---

## 16. Récapitulatif des états (statuts)

| Entité | Statuts |
|---|---|
| Facture (`Invoice`) | `brouillon`, `envoyee`, `payee`, `partiel`, `annulee` |
| Devis (`Devis`) | `brouillon`, `envoye`, `accepte`, `refuse`, `converti` |
| Visite (`Visit`) | `planifiee`, `realisee`, `annulee`, `absent` |
| Type de contrôle alimentaire | `routine`, `surveillance`, `plainte`, `certification` |
| Résultat d'analyse | `en_attente`, `conforme`, `non_conforme` |
| Mode de paiement | `especes`, `virement`, `mobile_money`, `cheque`, `carte` |
| Payeur | `assurance`, `patient` |
| Type de facture | `standard`, `controle_alimentaire` |
| Destinataire | `business`, `individual`, `government`, `foreign` |
| Devise | `XAF`, `USD` |

---

## Notes et points d'attention

- **Pas de soft-delete** : la suppression d'un client/service peut laisser des références orphelines ; la suppression d'une visite facturée est bloquée.
- **Règle de remise assureur** : toute remise `> 0` doit être `≥ 10 %` (contrôlé dans `InsurerController@updateDiscount` et `StatementController@store`).
- **Facture de sommation non modifiable** : suppression puis régénération uniquement.
- **Certification SFEC** : prérequis stricts (statut, paiement, NIU). Les clés et l'environnement se règlent dans Paramètres.
- **Recherche globale** : limitée aux clients et factures, pas aux devis ni aux visites.
- Le parcours « **Assureurs** » et le parcours « **contrats d'assurance** » de la fiche client manipulent les mêmes enregistrements `InsuranceContract` par deux entrées différentes.
