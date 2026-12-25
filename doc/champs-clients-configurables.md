# Champs des clients configurables

> Statut : **validée et implémentée le 24/12/2026** — recette sur le sandbox en cours (voir § 13 bis)
> Date : 24 décembre 2026
> Périmètre : création, modification, création rapide et import des clients de
> l'application 4M (Laravel 13 / PHP 8.3)
> Objet : permettre à un administrateur de choisir les champs obligatoires ou
> facultatifs d'un client, en l'avertissant des conséquences pour la facturation SFEC.
> S'appuie sur : `doc/refonte-facturation-periodique.md` (§ 16) et
> `doc/menu-et-identite-configurables.md` (écran de paramètres).

---

## 1. Contexte et objectif

Les champs obligatoires d'un client sont écrits dans le code, et ils diffèrent
d'un écran à l'autre. Le centre ne peut pas les adapter à sa façon de travailler.

De son côté, la facturation SFEC refuse de certifier une facture si certaines informations du
client manquent. Aujourd'hui, l'utilisateur ne l'apprend souvent qu'au moment de
certifier.

L'objectif est double :

- laisser l'administrateur décider de ce qui est obligatoire ;
- signaler **au plus tôt** ce qui empêchera la certification.

### Ce que le système n'est pas

- Ce n'est **pas** un éditeur de formulaire : aucun champ n'est créé, supprimé ou
  renommé.
- Ce n'est **pas** un contournement de la facturation SFEC : une facture dont le client est
  incomplet reste impossible à certifier.
- **Aucune règle de calcul** (prise en charge, remises, totaux) n'est touchée.

---

## 2. Décisions

### 2.1 Décisions validées (24/12/2026)

| Sujet | Décision |
|---|---|
| Champ exigé par la facturation SFEC | L'administrateur **peut le rendre facultatif** ; il est averti des conséquences. |
| Ancienne fiche incomplète | Sa modification **n'est pas bloquée** : un avertissement suffit. |

### 2.2 Choix proposés

| Sujet | Choix proposé |
|---|---|
| Portée du réglage | Un réglage par type de client : particulier, entreprise, assureur. |
| Nom et type | Toujours obligatoires, non configurables. |
| Avertissements | Jamais bloquants à la saisie. |
| Règles communes | Une seule source pour tous les écrans (§ 7). |
| Accès à l'écran | Permission existante `manage settings`. |
| Déploiement | Sandbox d'abord ; production uniquement après validation explicite. |

---

## 3. Exigences réelles de la facturation SFEC

### 3.1 Méthode

Le 24/12/2026, 39 factures fictives ont été envoyées à
`POST /api/v1/invoices` sur le **sandbox** SFEC. Pour chaque type de
destinataire, chaque champ a été retiré à son tour. 20 factures ont été
certifiées (`TEST-REQ-…`) et 19 refusées avec une erreur 400.

### 3.2 Champs exigés

| Champ | `individual` | `business` | `government` | `foreign` |
|---|---|---|---|---|
| Nom | facultatif | **exigé** | **exigé** | **exigé** |
| Téléphone | facultatif | **exigé** | **exigé** | **exigé** |
| E-mail | facultatif | **exigé** | **exigé** | **exigé** |
| NIU | facultatif | **exigé** (même non assujetti) | facultatif | facultatif |
| Adresse | facultatif | facultatif | facultatif | facultatif |
| RCCM | facultatif | facultatif | facultatif | facultatif |

Ces résultats confirment et complètent le § 16 de
`doc/refonte-facturation-periodique.md`.

### 3.3 Écarts avec `openapi.yaml`

| Point | Fichier `openapi.yaml` | API réelle (sandbox) |
|---|---|---|
| Téléphone et e-mail pour `business` | Facultatifs | **Exigés** |
| NIU pour `government` | Exigé | Facultatif |
| Adresse pour `government` et `foreign` | Exigée | Facultative |

Les avertissements suivent l'**API réelle**. Pour les deux derniers points, le
texte précise « demandé par la documentation SFEC », car l'API pourrait un jour
s'aligner sur sa documentation.

### 3.4 Valeurs refusées

Un champ facultatif mais **mal rempli** est refusé, même pour un particulier.

| Valeur envoyée | Résultat |
|---|---|
| Téléphone « - » | Refusé : format invalide |
| Téléphone `060000000` | Accepté |
| E-mail « abc » | Refusé : format invalide |
| NIU de 13 ou 15 caractères | Refusé : 16 ou 17 caractères attendus |
| Numéro fiscal étranger dans le NIU | Refusé pour la même raison |

---

## 4. Situation actuelle

| Écran | Téléphone | E-mail | NIU |
|---|---|---|---|
| Création complète | Exigé sauf `individual` | Exigé sauf `individual` | Facultatif, **sans avertissement** |
| Modification | Exigé sauf `individual` | Exigé sauf `individual` | Exigé par le navigateur, pas par le serveur |
| Création rapide (visite, facture, devis) | **Exigé pour tous** | **Facultatif pour tous** | Facultatif ; non proposé pour un assureur |
| Nouvel assureur depuis un contrat | Exigé | Facultatif | Non proposé |
| Nouvel assuré depuis un assureur | Exigé | Non proposé | Non proposé |
| Import Excel | Vide : remplacé par « - » | Facultatif | Facultatif, **format non vérifié** |

Trois défauts en découlent, à corriger avec ce chantier :

1. Une entreprise peut être créée sans NIU, sans que rien ne le signale.
2. La création rapide exige le téléphone d'un particulier, que la facturation SFEC ne demande
   pas, mais pas l'e-mail d'une entreprise, qu'elle exige.
3. L'import enregistre « - » comme téléphone, ce que la facturation SFEC refuse même pour un
   particulier.

---

## 5. Champs configurables

| Champ | Colonne | Particulier | Entreprise | Assureur |
|---|---|---|---|---|
| Téléphone | `phone` | ✓ | ✓ | ✓ |
| E-mail | `email` | ✓ | ✓ | ✓ |
| Ville | `city` | ✓ | ✓ | ✓ |
| Adresse | `address` | ✓ | ✓ | ✓ |
| NIU | `niu` | ✓ | ✓ | ✓ |
| RCCM | `rccm` | — | ✓ | ✓ |
| Nom du contact | `contact_name` | — | ✓ | ✓ |
| Téléphone du contact | `contact_phone` | — | ✓ | ✓ |
| Nom de l'entreprise | `company_name` | — | ✓ | — |
| NIF | `company_nif` | — | ✓ | — |
| RC | `company_rcs` | — | ✓ | — |

« — » : le champ n'est pas présenté pour ce type de client.

**Réglage d'origine**, tant que l'administrateur n'a rien modifié : **seul le nom
est obligatoire** pour les trois types de client. Tous les autres champs — y
compris téléphone, e-mail, NIU et RCCM — restent **proposés dans les
formulaires mais facultatifs**. Voir § 15 pour la raison de cet assouplissement
(entreprises liées à un assureur, sans contact direct).

**Ce qui change dès la mise en service**, même sans réglage :

- la création rapide n'exige plus le téléphone d'un particulier ;
- elle n'exige plus l'e-mail d'une entreprise ou d'un assureur ;
- un particulier déclaré `government` ou `foreign` n'a plus de champ obligatoire
  en dehors du nom, mais l'avertissement SFEC s'affiche.

**Type de client et type de destinataire.** Le réglage porte sur le type de
client, que l'accueil connaît. Les avertissements se fondent sur le type de
destinataire sous lequel le client sera facturé :

- une entreprise ou un assureur est toujours traité comme `business`, car
  `StatementService` émet ainsi ses factures périodiques, même si sa fiche
  indique un autre type de destinataire ;
- un particulier suit le `recipient_type` de sa fiche.

---

## 6. Expérience utilisateur

### 6.1 Écran « Champs des clients »

Accessible depuis **Paramètres du centre**, et disponible dans le catalogue du
menu.

```
Champs des clients                              [Appliquer les exigences SFEC]
──────────────────────────────────────────────────────────────────────────────
Champ                    Particulier        Entreprise         Assureur
Nom                      Obligatoire 🔒      Obligatoire 🔒      Obligatoire 🔒
Téléphone                [ ] obligatoire    [x] obligatoire    [x] obligatoire
                                            SFEC               SFEC
E-mail                   [ ] obligatoire    [ ] obligatoire    [x] obligatoire
                                            ⚠ SFEC             SFEC
NIU                      [ ] obligatoire    [x] obligatoire    [x] obligatoire
                                            SFEC               SFEC
──────────────────────────────────────────────────────────────────────────────
⚠ E-mail facultatif pour les entreprises : sans e-mail, leurs factures seront
  refusées par la facturation SFEC. La fiche devra être complétée avant la certification.

[Rétablir le réglage d'origine]                                 [Enregistrer]
```

- La mention **SFEC** signale un champ exigé pour la certification.
- L'avertissement apparaît dès qu'on décoche la case, avant l'enregistrement.
- Il indique aussi le nombre de clients existants concernés.
- **Appliquer les exigences SFEC** coche les champs exigés pour les entreprises et
  les assureurs : téléphone, e-mail et NIU. Rien n'est enregistré avant
  « Enregistrer ».
- Les étoiles et les textes sont lisibles sans la couleur, et l'écran est
  utilisable au clavier et sur mobile.

### 6.2 Création et modification

- L'étoile et le caractère obligatoire suivent le réglage et changent avec le type
  de client.
- Un encadré **non bloquant** se met à jour pendant la saisie :

> **Fiche incomplète pour la facturation SFEC**
> E-mail manquant, NIU manquant. Vous pouvez enregistrer ce client, mais ses factures ne
> pourront pas être certifiées avant d'avoir complété sa fiche.

- Un champ obligatoire vide bloque la **création**.
- En **modification**, un champ obligatoire resté vide depuis l'origine ne bloque
  pas : l'avertissement s'affiche. En revanche, **effacer** une valeur obligatoire
  existante est refusé.
- Si la modification **change le type de client**, les exigences du nouveau type
  s'appliquent comme à une création.
- Une valeur mal formée (e-mail, NIU) reste toujours refusée.

### 6.3 Création rapide

- La fenêtre affiche **tous les champs du type choisi**, habituels ou non :
  chacun est remplissable quand on l'a, sans bloquer la création (l'astérisque
  ne suit que le réglage de l'administrateur).
- Le NIU est proposé aussi pour un assureur.
- Le même encadré SFEC s'affiche avant la validation.
- « Nouvel assureur » (contrat) et « Nouvel assuré » (fiche assureur) suivent les
  mêmes règles.

### 6.4 Liste et fiche client

- Badge **« Incomplet pour la facturation SFEC »** dans la liste et sur la fiche.
- Filtre rapide « Incomplets pour la facturation SFEC » dans la liste.
- La fiche détaille ce qui manque, avec un lien « Compléter ».

### 6.5 Certification d'une facture

Avant l'envoi à la facturation SFEC, la facture d'un client incomplet affiche un message en
français avec un lien vers la fiche : « Certification SFEC impossible : e-mail
manquant, NIU manquant. » Auparavant, seul le NIU manquant était contrôlé ; les
autres erreurs revenaient de l'API en anglais. Le même contrôle est refait dans
`SfecService::certify()`, avant tout appel à l'API.

### 6.6 Import Excel

- Une ligne incomplète est **importée**, avec un avertissement qui nomme les
  champs manquants.
- Un téléphone vide reste vide au lieu de « - ».
- Un NIU ou un e-mail mal formé n'est pas enregistré, et la ligne est signalée.

---

## 7. Modèle de données et architecture

### 7.1 Stockage

Nouvelle migration sur `company_settings` (ne jamais modifier une migration
versionnée) :

| Colonne | Type | Rôle |
|---|---|---|
| `client_required_fields` | `json`, nullable | Champs obligatoires par type. Vide : réglage d'origine. |

```json
{
  "particulier": [],
  "entreprise": ["phone", "email", "niu"],
  "assureur": ["phone", "email"]
}
```

Un champ ou un type inconnu est ignoré à la lecture. Un contenu illisible ramène
au réglage d'origine, avec un avertissement dans le journal.

### 7.2 Classes

| Classe | Rôle |
|---|---|
| `App\Support\ClientFields` | Champs configurables par type (§ 5), réglage courant et règles de validation Laravel |
| `App\Support\SfecRecipient` | Exigences SFEC par type de destinataire (§ 3) et liste de ce qui manque pour un client |

Aucun autre fichier ne contient d'exigence : les contrôleurs, les vues, l'import et
`SfecService` utilisent ces deux classes. Si la facturation SFEC change ses règles, un seul
endroit est à modifier.

### 7.3 Routes

Dans le groupe `settings` existant, protégé par `manage settings` :

| Méthode | URL | Nom |
|---|---|---|
| GET | `/settings/champs-clients` | `settings.client-fields.edit` |
| PUT | `/settings/champs-clients` | `settings.client-fields.update` |
| DELETE | `/settings/champs-clients` | `settings.client-fields.reset` |

La page est à décrire dans `PageCatalog`, ce que `PageCatalogTest` vérifie.

---

## 8. Fichiers concernés

| Fichier | Changement |
|---|---|
| `app/Support/ClientFields.php`, `app/Support/SfecRecipient.php` | **Nouveaux** |
| `app/Http/Controllers/ClientFieldsController.php` | **Nouveau** |
| `app/Http/Controllers/ClientController.php` | `store`, `update`, `quickStore`, `quickStoreContract` ; filtre de la liste |
| `app/Http/Controllers/InsurerController.php` | `storeAssure` |
| `app/Services/Import/ClientImporter.php` | Avertissements et téléphone vide |
| `app/Services/SfecService.php` | Contrôle du client avant l'envoi ; téléphone sans chiffre traité comme vide |
| `app/Models/CompanySetting.php` | Nouvelle colonne |
| `app/Support/PageCatalog.php`, `routes/web.php` | Nouvelle page |
| `resources/views/settings/client-fields.blade.php` | **Nouveau** |
| `resources/views/settings/edit.blade.php` | Lien vers l'écran |
| `resources/views/clients/` (`create`, `edit`, `index`, `show`) | Champs obligatoires, encadré, badge et filtre |
| `resources/views/components/quick-client-modal.blade.php`, `quick-contract-modal.blade.php`, `insurers/assures.blade.php` | Mêmes règles |
| `resources/views/invoices/show.blade.php` | Message avant certification |
| `resources/views/guide/index.blade.php` | Mode d'emploi |

---

## 9. Tests prévus

### 9.1 Automatiques

- Sans réglage : règles du § 5 pour chaque type de client.
- Chaque champ configurable, rendu obligatoire puis facultatif, sur la création,
  la création rapide, le nouvel assureur et le nouvel assuré.
- Réglage inconnu, illisible, ou portant sur le nom : ignoré ou refusé.
- Modification : ancienne fiche incomplète acceptée, valeur effacée refusée,
  changement de type contrôlé.
- Exigences du § 3.2 pour les quatre types de destinataire, valeurs du § 3.4
  comprises.
- Certification bloquée avant l'envoi, sans appel à l'API, avec le bon message.
- Import : ligne incomplète importée et signalée, téléphone vide conservé vide.
- Badge et filtre de la liste.
- Accès refusé sans `manage settings`.

Tests existants adaptés :

- `ClientCreateUxTest` : deux assertions portaient sur l'ancien code Alpine
  (`requiresContact()`), remplacé par les règles communes ;
- `QuickCreateUxTest` : l'assureur créé a désormais un e-mail (§ 5) ;
- `PeriodicInvoiceTest` : les entreprises et assureurs fictifs ont un e-mail,
  exigé par l'API réelle.

Les tests automatiques n'appellent **jamais** l'API SFEC.

### 9.2 Vérifications manuelles

- Dans Chromium, à 1366 px et 390 px : réglage, création, création rapide depuis
  une visite, modification d'une ancienne fiche.
- Sur le sandbox SFEC, avec un client fictif : certification refusée avant l'envoi
  quand la fiche est incomplète, puis acceptée une fois complétée.

---

## 10. Critères d'acceptation

- [ ] L'administrateur rend l'adresse obligatoire pour les entreprises : tous les
      écrans de création l'exigent.
- [ ] Il rend l'e-mail facultatif pour les entreprises et voit l'avertissement
      SFEC avant d'enregistrer.
- [ ] L'accueil crée une entreprise sans NIU et voit ce qui manque.
- [ ] Cette entreprise porte le badge « Incomplet pour la facturation SFEC ».
- [ ] La certification de sa facture est refusée avec un message clair et un lien
      vers sa fiche.
- [ ] Une fois la fiche complétée, la facture est certifiée.
- [ ] Une ancienne fiche incomplète reste modifiable.

---

## 11. Déploiement et exploitation

1. Déployer `develop` sur le sandbox, selon `AGENTS.md`, puis faire la recette.
2. La migration ajoute une colonne vide : le réglage d'origine s'applique.
3. Les clients existants ne sont pas modifiés. Les entreprises et assureurs dont
   le téléphone est « - » portent le badge jusqu'à correction ; un particulier
   facturé comme tel n'est pas concerné.
4. Le réglage du sandbox n'est pas copié en production : il sera à ressaisir.
5. Le sandbox de l'application doit garder une clé SFEC de sandbox. Aucune clé ne
   figure dans le code, les tests ou la documentation.

---

## 12. Risques et limites connus

| Risque ou limite | Réponse |
|---|---|
| L'API de production pourrait différer du sandbox | Exigences réunies dans une seule classe ; le refus de l'API reste affiché. |
| La facturation SFEC change ses règles | Reprendre la méthode du § 3.1, puis modifier `SfecRecipient`. |
| Beaucoup de fiches incomplètes si un champ exigé devient facultatif | Avertissement au réglage, badge et filtre pour les retrouver. |
| Le format exact des téléphones acceptés n'est pas documenté | Seule l'absence de chiffres est signalée d'office ; le reste est contrôlé par l'API. |
| Un brouillon enregistré avant un changement de réglage | Les règles en vigueur à l'enregistrement s'appliquent. |

---

## 13. Plan d'implémentation (après validation de ce document)

1. Créer `feature/champs-clients` depuis `develop`.
2. `SfecRecipient` et `ClientFields`, avec leurs tests.
3. Migration, écran de réglage et page au catalogue.
4. Création, modification et créations rapides.
5. Badge, filtre, message avant certification et import.
6. Guide d'utilisation et § 16 de `doc/refonte-facturation-periodique.md`.
7. Suite de tests complète, Pint, `npm run build` si nécessaire, essais Chromium.
8. Fusion dans `develop`, déploiement sur le sandbox et vérifications du § 9.2.
9. Recette du client ; production sur validation explicite.

---

## 13 bis. Avancement

- Implémenté sur `feature/champs-clients` (24/12/2026), étapes 1 à 7.
- Tests : `ClientFieldsTest`, `SfecRecipientTest` et un test de certification dans
  `PeriodicInvoiceTest` ; suite complète au vert (309 tests).
- Vérifié dans Chromium à 1366 px et 390 px : réglage, création, création rapide
  et contrat depuis une visite, ancienne fiche, badge et filtre.
- Vérifié sur le sandbox SFEC avec un client fictif : aucune requête envoyée tant
  que la fiche est incomplète, facture certifiée une fois la fiche complétée.
- Reste à faire : recette du client sur le sandbox, puis production sur validation
  explicite.

---

## 14. Évolutions possibles (hors périmètre)

- Masquer les champs inutilisés.
- Réglage des champs des visites, des devis et des factures.
- Champs personnalisés.
- Relance des clients dont la fiche est incomplète.

---

## 15. Assouplissement du réglage d'origine (25/12/2026)

Constat de la recette : le laboratoire n'a **pas de contact direct** avec les
entreprises liées à un assureur. Exiger leur téléphone, e-mail ou NIU bloquait
la création de ces fiches — et donc l'enregistrement des prestations assurées.

- Le **réglage d'origine** n'exige plus rien en dehors du nom et du type
  (`ClientFields::DEFAULTS` vide pour les trois types). L'administrateur peut
  toujours re-durcir via **Paramètres du centre → Champs des clients**, ou avec
  « Appliquer les exigences SFEC », désormais assorti d'un avertissement.
- Les fenêtres rapides (`quick-client-modal`, `quick-contract-modal`) affichent
  **tous les champs du type**, facultatifs sauf réglage contraire : la fiche se
  crée avec ce qu'on a et se complète plus tard.
- **Pourquoi c'est sans risque pour la certification** : la facture périodique
  d'une entreprise assurée est adressée à l'**assureur** — le destinataire SFEC
  est l'assureur, le NIU de l'entreprise n'est pas exigé pour ce document. Le
  refus de certification ne concerne que les documents adressés **directement**
  à un client incomplet, avec le message existant « Certification impossible :
  … Complétez sa fiche client puis réessayez. » (comportement intentionnel,
  § 6.5 inchangé).
- `SfecRecipient::REQUIRED` n'est **pas modifié** : c'est la réalité de l'API.
  Seule l'exigence *à la saisie* disparaît ; l'avertissement non bloquant reste.

Déploiement : après mise en ligne sur le sandbox, cliquer **« Rétablir le
réglage d'origine »** dans Paramètres → Champs des clients pour effacer un
éventuel réglage personnalisé (preset SFEC appliqué), puis vérifier la création
d'une entreprise assurée sans coordonnées et la certification de sa facture via
l'assureur. Répéter l'opération en production après validation explicite.

Tests de non-régression : `ClientFieldsTest`
(`test_original_setting_requires_only_name_and_type`),
`FlexibleBillingTest`
(`test_insured_company_without_contact_details_bills_and_certifies_through_insurer`).
