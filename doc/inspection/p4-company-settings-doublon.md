# P4 — `company_settings` en double (deux lignes)

> **Statut : CORRIGÉ (2026-12-10).**
> La ligne id 3 (doublon sans clés SFEC) a été supprimée. Il ne reste qu'une seule ligne (id 2), celle utilisée par `CompanySetting::instance()`.

## Résumé
La table `company_settings` contient **deux lignes** alors qu'elle est censée être un singleton. Le code retombe systématiquement sur la première, ce qui peut masquer des paramètres saisis sur la seconde.

## Preuve
```sql
SELECT id, name, sfec_environment FROM company_settings;
-- id 2 : CENTRE 4M ... | sandbox | clé prod "eee"
-- id 3 : CENTRE 4M ... | sandbox | clés NULL
```

## Cause technique
`app/Models/CompanySetting.php:38-49` :
```php
public static function instance(): static
{
    return static::firstOrCreate([], [...]);
}
```
`firstOrCreate` renvoie la **première** ligne (id 2) et ne détecte pas la seconde. Aucune contrainte d'unicité n'empêche la création d'une deuxième ligne.

## Impact
- Paramètres société (en-tête facture, NIU, coordonnées bancaires) : l'application utilise id 2 ;
- Paramètres SFEC : id 2 a une clé de production factice et une clé sandbox ; id 3 n'a rien ;
- Toute mise à jour peut sembler ne pas s'appliquer si l'utilisateur regarde/modifie la mauvaise ligne via un outil SQL.

## Piste de correction (non appliquée)
1. Conserver une seule ligne (id 2) et supprimer/fusionner id 3 ;
2. Ajouter une protection applicative ou une contrainte pour garantir le singleton ;
3. Vérifier l'écran Paramètres qu'il édite bien la ligne utilisée par `instance()`.
