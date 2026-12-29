# AGENTS.md — Règles projets 4M

Ce dépôt est une application Laravel 13 (PHP 8.3) de gestion de laboratoire
d'analyses médicales. Ces consignes complètent les règles globales et
s'appliquent à toute intervention automatisée.

## Commandes de référence

- Tests complets : `php artisan test` (SQLite en mémoire via `phpunit.xml`).
- Test ciblé : `php artisan test --filter=NomDuTest`.
- Vérification syntaxe : `php -l chemin/fichier.php`.
- Style PHP : `vendor/bin/pint --test <fichiers>` (ne reformater que les
  fichiers touchés ; ne pas lancer `pint` sur tout le dépôt).
- Migrations locales : `php artisan migrate --force` ; ne jamais modifier une
  migration déjà versionnée, créer une nouvelle migration.
- Assets : `public/build` est versionné et déjà compilé. Ne lancer
  `npm run build` que si `resources/css/app.css` ou `resources/js/app.js` est
  modifié, puis conserver les fichiers générés. Ne pas lancer `npm run dev`
  (créerait `public/hot`).

## Méthode : documenter d'abord, puis livrer par lots

Règle permanente, valable pour chaque session et chaque nouvelle fonctionnalité :

1. **Écrire d'abord le document de la solution** dans `doc/`, avant tout code, sur le
   modèle de `doc/champs-clients-configurables.md` : statut, contexte, décisions,
   situation actuelle, règles, architecture, fichiers concernés, tests, critères
   d'acceptation, déploiement, risques, plan d'implémentation et avancement (§ 13 bis).
2. **Attendre la validation explicite** de ce document par l'utilisateur.
3. **Découper le travail en lots courts** dans le plan d'implémentation et n'en
   livrer **qu'un seul à la fois**, en suivant le document.
4. **Terminer chaque lot** par ses tests, un commit, la mise à jour du § 13 bis et un
   court compte rendu, avant de passer au suivant.
5. Si le code doit s'écarter du document, corriger d'abord le document et le signaler.

## Déploiement : toujours le sandbox d'abord

Règle permanente, valable pour chaque session : **tout déploiement se fait
d'abord sur le sandbox**, jamais directement en production.

| | Sandbox (préproduction) | Production |
|---|---|---|
| URL | https://sandbox.labo4m.com | https://labo4m.com |
| Branche | `develop` | `main` |
| Dépôt serveur | `~/repositories/4M-develop` | `~/repositories/4M` |
| Dossier web | `~/sandbox.labo4m.com` | `~/public_html` |

1. Travailler sur une branche `feature/...` créée depuis `develop`, puis la
   fusionner dans `develop` (`--no-ff`) une fois les tests au vert.
2. Déployer **`develop` sur le sandbox uniquement**, puis vérifier les pages
   touchées (réponses HTTP, `storage/logs/laravel.log`).
3. **Ne fusionner `develop` dans `main` et ne déployer en production qu'après
   validation explicite** de l'utilisateur (recette du client sur le sandbox).
   Une demande de « déployer » sans autre précision vise le sandbox.

Points techniques (accès SSH, procédure détaillée : `doc/guide-deploiement.md`
§ 13, fichier local non versionné — ne jamais recopier ici d'hôte,
d'identifiant ni de mot de passe) :

- Le serveur ne joint pas GitHub : pousser depuis le poste local vers le dépôt
  du serveur (`git push ssh://…/repositories/4M-develop develop:refs/remotes/origin/develop`),
  puis sur le serveur `git merge --ff-only origin/develop`.
- Sur le serveur : `composer install --no-dev --optimize-autoloader`,
  `php artisan migrate --force`, copier `public/build` dans le dossier web,
  `optimize:clear`, `config:cache`, `view:cache`. **Jamais `route:cache`**
  (routes en closure) ni `migrate:fresh` / `db:seed`.
- Vérifier le dépôt réellement servi avant de déployer :
  `grep repositories ~/sandbox.labo4m.com/index.php` (depuis le 25/12/2026,
  `4M-develop` ; l'ancien `4M-sandbox` n'est plus servi).
- `php` en SSH doit être PHP 8.3 (`~/bin/php` → ea-php83).
- `public/build` est ignoré par `.gitignore` mais versionné : `git add -f public/build`
  après `npm run build`, sur `develop` comme sur `main`.
- Le sandbox a sa propre base (copie de la prod), sa propre `APP_KEY`, SFEC en
  mode sandbox et les e-mails en log : ne pas y brancher les accès de production.

## Règles métier à ne pas casser

- **Facture de visite assurée (ticket client)** : remise de prise en charge par
  ligne = part assureur (`coverage_discount_rate` = couverture) ; net = part
  patient. `Invoice::recalculate()` et `InvoiceItem` portent ces calculs.
- **Facture périodique assureur** : remise de prise en charge par ligne = part
  patient (`coverage_discount_rate = 100 − couverture`) ; net = part assureur ;
  `included_amount` fige le net (part assureur).
- Les deux documents sont certifiables SFEC. Pas de `third_party_coverage` ni de
  `is_third_party_share` en v1.
- La remise de prise en charge est distincte de la remise commerciale
  (`discount_amount`). Ne pas fusionner les deux dans les calculs de base.
- La somme des nets des deux documents reconstitue le montant complet sans
  double comptage (ex. visite 10 000 à 80 % : ticket 2 000 + périodique 8 000).
- Le blocage SFEC de la facture périodique d'un particulier non assuré et de la
  facture de visite d'entreprise non assurée est intentionnel.
- Ne pas supprimer l'ancien relevé historique NASSIMA ni modifier le devis sans
  demande explicite.

## Modèle de données et vues

- Champs de prise en charge : `invoice_items.coverage_discount_rate`,
  `invoice_items.coverage_discount_amount`, à côté de `coverage_rate`,
  `insurance_part`, `discount_amount`, `net_amount`.
- Toute évolution des totaux doit rester cohérente entre `Invoice::recalculate()`,
  `StatementService`, `VisitInvoiceService`, `SfecService::buildPayload()` (et
  son `assertPayloadConsistency()` actif) et `AccountExportService`.
- Vues à garder alignées si les colonnes changent :
  `resources/views/invoices/show.blade.php`, `print.blade.php`,
  `_statement_tables.blade.php`, `_statement_print.blade.php`.
- Les migrations et règles détaillées sont dans
  `doc/refonte-facturation-periodique.md` (§ 14 pour la remise de prise en
  charge).

## Hygiène et sécurité

- Aucun secret, clé API ou identifiant dans le code, les tests, les logs ou la
  documentation ; utiliser `.env` / `CompanySetting`.
- Préserver les modifications et fichiers non suivis qui ne concernent pas la
  tâche en cours.
- Valider les entrées aux frontières et ne jamais avaler une exception en
  silence.
- Documenter les changements de comportement métier dans
  `doc/refonte-facturation-periodique.md` et mettre à jour les tests de
  régression correspondants.
