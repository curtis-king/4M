# P6 — Clé API SFEC de production factice dans les paramètres

> **Statut : CORRIGÉ (2026-12-10).**
> La clé de production factice (`eee`) a été mise à `NULL` sur la ligne id 2. La clé sandbox (64 caractères) est conservée et l'environnement reste `sandbox`. Une bascule en production échouera désormais avec un message explicite (« Aucune clé API SFEC (production) configurée ») au lieu d'un appel avec une clé bidon.

## Résumé
La ligne `company_settings` utilisée par l'application (id 2) contient une clé API SFEC de **production factice : `eee`**. L'environnement est actuellement `sandbox`, donc la clé sandbox est utilisée. Mais tout passage en production échouera.

## Preuve
```sql
SELECT id, sfec_environment, sfec_api_key, sfec_api_key_sandbox FROM company_settings;
-- id 2 : sandbox | sfec_api_key = "eee" | sfec_api_key_sandbox = 52bbf67... (64 hex)
-- id 3 : sandbox | NULL | NULL
```

## Comportement du code
`app/Services/SfecService.php:36-45` :
```php
$environment = $company->sfec_environment ?: 'sandbox';
$apiKey = $environment === 'production' ? $company->sfec_api_key : $company->sfec_api_key_sandbox;
if (empty($apiKey)) { throw new SfecException("Aucune clé API SFEC ({$environment}) configurée dans Paramètres."); }
$baseUrl = $environment === 'production' ? 'https://api.sfec.gouv.cg' : 'https://sandbox.api.sfec.gouv.cg';
```
- En `sandbox` : la clé sandbox est bien présente → pas de blocage immédiat.
- En `production` : la clé `eee` est utilisée → l'API SFEC rejettera la certification (401 / clé invalide).

## Impact
- La certification d'une facture fonctionne potentiellement en sandbox mais échouera en production.
- Risque de fausse confiance : l'interface affiche une clé renseignée alors qu'elle est invalide.

## Piste de correction (non appliquée)
- Renseigner une vraie clé de production dans Paramètres avant tout basculement ;
- OU vider `sfec_api_key` en attendant, pour que l'erreur soit explicite (« Aucune clé API SFEC (production) configurée ») au lieu d'un appel réseau avec une clé bidon ;
- Vérifier également la ligne id 3 (doublon, voir P4).
