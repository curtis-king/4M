# P1 — Redirection vers la connexion à l'expiration du cookie de session

> Statut : **implémenté et vérifié**
> Branche : `feature/mise-a-jour-1`

## Résumé
Lorsque le cookie de session (`labo-4m-session`) expire ou est invalide, l'application doit rediriger l'utilisateur vers la page de connexion (`/login`). Actuellement, l'appel à `GET /invoices/statement/create` avec un cookie expiré retourne un `302` (redirection), mais il faut vérifier que cette redirection cible bien la page de connexion et non une autre destination, et que l'expérience utilisateur est claire (message d'information, préservation de l'URL demandée pour redirection après login).

## Contexte
- Projet : Labo 4M — Laravel 13 + Breeze (Blade) + Tailwind + Alpine.js
- Fichier concerné : `routes/web.php` (routes protégées par middleware `auth` + `permission:`)
- Contrôleur : `app/Http/Controllers/StatementController.php`
- Endpoint testé : `GET /invoices/statement/create`
- Endpoint lié : `GET /invoices/statement/options`

## Reproduction
Requête curl avec un cookie de session expiré/invalide :

```bash
curl -I -b 'XSRF-TOKEN=...; labo-4m-session=...' \
  http://127.0.0.1:8000/invoices/statement/create
```

Résultat observé : `HTTP 302` (redirection).
Résultat attendu : redirection vers `http://127.0.0.1:8000/login`.

## Analyse technique
- Les routes `/invoices/statement/*` sont déclarées dans un groupe `Route::middleware('permission:view invoices')->prefix('invoices')` (voir `routes/web.php` ligne 118).
- Le middleware `auth` est appliqué plus haut dans la chaîne (groupe global ou middleware de route), donc une session expirée doit déclencher une redirection `auth.login`.
- Le contrôleur `StatementController@create` injecte `StatementService` et retourne la vue `invoices.statement-create` — il n'est jamais atteint si la session est invalide.
- Le cookie `XSRF-TOKEN` est également présent dans la requête ; s'il est expiré, Laravel peut rejeter la requête CSRF pour les méthodes POST, mais pour un GET simple ce n'est pas bloquant.

## Critères d'acceptation
1. Cookie de session expiré → redirection vers `/login`.
2. Après connexion réussie → redirection vers l'URL initialement demandée (intended URL).
3. Message utilisateur clair indiquant que la session a expiré.
4. L'endpoint `GET /invoices/statement/options` (requête XHR/JSON) doit retourner une réponse `401 Unauthorized` ou `419 Session Expired` (et non un HTML de login) lorsque appelé en AJAX avec une session expirée.

## Implémentation

- `bootstrap/app.php` :
  - `AuthenticationException` → redirection vers `/login` avec `status`
    « Votre session a expiré… » et mémorisation de l'URL demandée
    (`redirect()->guest()`) pour les GET ; réponse JSON `401` pour les XHR.
  - Jeton CSRF expiré (`TokenMismatchException`, converti en HTTP 419) →
    redirection vers `/login` avec le même message ; réponse JSON `419` pour
    les XHR.
- `resources/views/invoices/statement-create.blade.php` : les appels `fetch`
  vers `invoices.statement.options` envoient `Accept: application/json` et
  redirigent le navigateur vers `/login` sur `401`/`419`.
- La page de connexion affiche déjà `session('status')` via
  `x-auth-session-status`.

## Vérification

- `tests/Feature/SessionExpirationTest.php` : 5 tests — message affiché sur
  la page de connexion, URL intended conservée, redirection après connexion
  vers l'URL demandée, réponse JSON `401` en AJAX, redirection sur CSRF `419`.
- Suite complète : **103 tests / 474 assertions**.

## Priorité
P1 — Bloquant pour l'expérience utilisateur et la sécurité des routes protégées.

## Liens
- Routes : `routes/web.php` lignes 118-122
- Contrôleur : `app/Http/Controllers/StatementController.php`
- Service : `app/Services/StatementService.php`
- Données de test déjà injectées : 20 factures pour le client M. MBEMBA Pierre (id=30) via `doc/inspection/` scripts SQL (batch 1 à 4)
