# P8 — Collision de numérotation des factures

> **Statut : CORRIGÉ (2026-12-10).**

## Résumé

La génération automatique du numéro de facture pouvait produire un numéro déjà existant et provoquer une erreur SQL `Duplicate entry`, bloquant l'enregistrement d'une facture. Le problème a été découvert pendant la vérification de **P7** (facture directe depuis une prestation).

## Preuve

Base `4m`, deux formats de numéros coexistaient :

```text
F-4M-2026-000003            (format historique)
F-4M-2026-000004
F-4M-2026-000005
F-4M-2026-11-000001         (format mensuel)
...
F-4M-2026-12-000010
F-4M-2026-000011            (facture mensuelle générée)
```

`Invoice::booted()` cherchait le dernier numéro avec :

```php
static::where('number', 'like', "F-4M-{$year}-%")->orderByDesc('number')->first();
```

Or `F-4M-2026-12-000010` est lexicographiquement supérieur à `F-4M-2026-000011` (`1` > `0` après `2026-`). Le code extrayait donc `000010`, calculait `000011` et tentait de réinsérer un numéro déjà utilisé.

## Correction

`app/Models/Invoice.php` : la recherche ne considère plus que le format historique à 6 chiffres, via un `LIKE` à 6 underscores :

```php
$last = static::where('number', 'like', "F-4M-{$year}-______")
    ->orderByDesc('number')
    ->first();
```

Ainsi :
- les anciens numéros mensuels `F-4M-YYYY-MM-NNNNNN` sont ignorés ;
- le prochain numéro continue la série historique `F-4M-2026-000012` ;
- le format documenté dans `doc/workflows-parcours-utilisateurs.md` (`F-4M-YYYY-NNNNNN`) est respecté.

## Vérification

- Création d'une facture directe liée à la visite 28 : enregistrement OK, numéro généré sans collision.
- `php artisan test` : **80 tests / 387 assertions OK**.

## Remarque

Les numéros mensuels déjà présents en base (`F-4M-2026-11-…`, `F-4M-2026-12-…`) restent inchangés ; ils ne bloquent plus la génération des nouveaux numéros.
