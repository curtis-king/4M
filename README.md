<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Présentation du projet

Application de gestion de laboratoire d'analyses médicales (Laravel 13 / PHP 8.3) :
visites, prestations groupées, clients et assureurs, factures de visite,
factures périodiques (assureurs, entreprises, particuliers), paiements, exports
comptables et certification fiscale **SFEC**.

Principales règles de facturation en vigueur :

- **Facture de visite** : document individuel numéroté et imprimable par visite.
  Pour une visite assurée, elle sert de ticket client : la remise de prise en
  charge par ligne porte la part assureur, le net la part patient.
- **Facture périodique** : regroupe des factures de visite sur une période libre.
  Pour un assureur, la remise de prise en charge par ligne porte la part patient
  (`100 − couverture`), le net la part assureur. La somme des nets des deux
  documents reconstitue le montant complet, sans double comptage.
- **Certification SFEC** : les factures de visite assurées et leurs factures
  périodiques assureur sont certifiables ; pas de `third_party_coverage` ni de
  `is_third_party_share` en v1.

Documentation métier et technique : [`doc/refonte-facturation-periodique.md`](doc/refonte-facturation-periodique.md)
(cadrage, décisions, modèle de données, certification SFEC et remise de prise en
charge par ligne au § 14).

## Tests

```bash
php artisan test
```

Les tests utilisent SQLite en mémoire (`phpunit.xml`) et couvrent notamment la
facturation périodique, les factures de visite, les payloads SFEC et les exports
comptables.

## Démarrage (sans `npm run dev`)

Les assets CSS/JS sont déjà compilés dans `public/build` : aucun serveur Vite n'est nécessaire pour utiliser l'application.

```bash
php artisan serve
```

Ouvrez ensuite `http://127.0.0.1:8000` (ou l'hôte configuré dans Laragon).

> Si vous avez déjà lancé `npm run dev`, supprimez le fichier `public/hot` : sa présence force Laravel à charger les assets depuis `http://[::1]:5173` au lieu du build compilé.

### Modifier le CSS ou le JavaScript

Uniquement après une modification de `resources/css/app.css` ou `resources/js/app.js`, régénérer le build :

```bash
cmd /c npm ci
cmd /c npm run build
```

`cmd /c` est nécessaire sur cette machine car l'exécution de `npm.ps1` est bloquée par la stratégie PowerShell. Les fichiers générés dans `public/build` doivent ensuite être conservés avec le projet.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
