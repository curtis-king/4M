# P5 — Migration `payment_status` affichée « Pending » alors que la colonne existe

> **Statut : CORRIGÉ (2026-12-10).**
> `php artisan migrate --force` exécuté : la migration est passée en `Ran` (batch 3) sans recréer la colonne (garde `hasColumn`). `migrate:status` ne signale plus de migration en attente.

## Résumé
`php artisan migrate:status` indique que la migration
`2026_11_21_000002_add_payment_status_to_invoices_table` est **Pending**, alors que la colonne `invoices.payment_status` **existe déjà** en base (importée via le dump SQL).

## Preuve
- `php artisan migrate:status` → dernière ligne : `2026_11_21_000002_add_payment_status_to_invoices_table .. Pending`
- `DESCRIBE invoices` → colonne `payment_status varchar(20) NOT NULL DEFAULT 'a_credit'` présente.

## Cause
Le dump `4m-complete.sql` a été généré depuis une base dont le schéma contenait déjà la colonne, mais la table `migrations` du dump ne contient pas l'enregistrement de cette migration. D'où le décalage schéma ↔ historique de migrations.

## Impact
- Aucun impact fonctionnel immédiat : la migration est protégée par `if (!Schema::hasColumn('invoices','payment_status'))` (`database/migrations/2026_11_21_000002_...php:12`).
- En revanche, l'état affiché est trompeur et toute automatisation qui se base sur `migrate:status` peut signaler à tort une base non à jour.

## Piste de correction (non appliquée)
- Exécuter `php artisan migrate` une fois (la migration sera marquée comme exécutée sans recréer la colonne) ;
- ou corriger le dump pour inclure l'enregistrement dans `migrations` ;
- vérifier les autres migrations récentes (les 4 dernières sont en batch 2, cohérentes).
