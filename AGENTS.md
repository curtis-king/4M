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
