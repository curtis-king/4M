<?php

namespace App\Support;

use App\Models\CompanySetting;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * Menu de l'application et fil d'Ariane (Design.md § 4.2).
 *
 * Une seule définition sert au menu latéral et au fil d'Ariane, pour qu'ils
 * restent alignés. Les pages viennent de PageCatalog ; leur organisation peut être
 * personnalisée dans Paramètres › Apparence et menu. Une entrée est visible si
 * l'utilisateur possède toutes les permissions de la page ; un groupe sans entrée
 * visible est masqué.
 */
class Navigation
{
    /** Tracés Heroicons (outline, 24 px). */
    public const ICONS = [
        'home' => ['M3 9.75L12 3l9 6.75V19.5a1.5 1.5 0 01-1.5 1.5h-3.75a.75.75 0 01-.75-.75v-4.5a.75.75 0 00-.75-.75h-3a.75.75 0 00-.75.75v4.5a.75.75 0 01-.75.75H4.5A1.5 1.5 0 013 19.5V9.75z'],
        'clients' => ['M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z'],
        'insurers' => ['M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z'],
        'visits' => ['M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z'],
        'cash' => ['M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z'],
        'tobill' => ['M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z'],
        'invoices' => ['M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z'],
        'payments' => ['M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z'],
        'devis' => ['M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H9.75'],
        'services' => ['M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5.106 14.4c-1.298 1.298-.375 3.6 1.591 3.6h10.606c1.966 0 2.889-2.302 1.591-3.6l-3.985-3.99a2.25 2.25 0 01-.659-1.591V3.104M9.75 3.104A24.301 24.301 0 0112 3c1.152 0 2.286.116 3.375.328M14.25 3.104v5.714c0 .597.237 1.17.659 1.591L15 10.5m0 0l.399.399M15 10.5H9'],
        'reagents' => ['M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9'],
        'balance' => ['M3 6.75A2.25 2.25 0 015.25 4.5h13.5A2.25 2.25 0 0121 6.75v10.5A2.25 2.25 0 0118.75 19.5H5.25A2.25 2.25 0 013 17.25V6.75z', 'M3 9.75h18M7.5 14.25h3m3 0h3'],
        'exports' => ['M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3'],
        'imports' => ['M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z'],
        'users' => ['M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.963 0a9 9 0 1 0-11.963 0m11.963 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z'],
        'roles' => ['M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z'],
        'settings' => ['M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.28z', 'M15 12a3 3 0 11-6 0 3 3 0 016 0z'],
        'guide' => ['M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25'],
        'activity' => ['M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'],
    ];

    /**
     * Menu complet, avant filtrage par permission : organisation enregistrée par
     * l'administrateur, ou menu d'origine à défaut.
     *
     * Les entrées masquées sont conservées avec `hidden` = true.
     *
     * @return array<int, array{key: string, label: string, items: array<int, array<string, mixed>>}>
     */
    public static function groups(): array
    {
        return self::build(self::savedGroups());
    }

    /**
     * @param  array<int, array<string, mixed>>  $savedGroups  organisation enregistrée ; vide : menu d'origine
     * @return array<int, array{key: string, label: string, items: array<int, array<string, mixed>>}>
     */
    private static function build(array $savedGroups): array
    {
        $pages = PageCatalog::pages();
        $groups = [];
        $placed = [];

        foreach ($savedGroups as $saved) {
            $items = [];

            foreach ($saved['items'] ?? [] as $entry) {
                $route = $entry['route'] ?? null;

                // Page retirée de l'application depuis l'enregistrement, ou doublon.
                if (! is_string($route) || ! isset($pages[$route]) || isset($placed[$route])) {
                    continue;
                }

                $placed[$route] = true;
                $items[] = self::customize($pages[$route], $entry);
            }

            $groups[$saved['key']] = [
                'key' => $saved['key'],
                'label' => ($saved['label'] ?? null) ?: (PageCatalog::GROUPS[$saved['key']] ?? 'Menu'),
                'items' => $items,
            ];
        }

        // Pages du menu d'origine absentes de la configuration : menu jamais
        // personnalisé, ou page apportée par une nouvelle version.
        foreach ($pages as $route => $page) {
            if (! $page['default'] || isset($placed[$route])) {
                continue;
            }

            $groups[$page['group']] ??= ['key' => $page['group'], 'label' => PageCatalog::GROUPS[$page['group']], 'items' => []];
            $groups[$page['group']]['items'][] = self::customize($page, []);
        }

        return array_values($groups);
    }

    /**
     * Groupes et entrées visibles pour l'utilisateur courant.
     *
     * @return array<int, array{key: string, label: string, items: array<int, array<string, mixed>>}>
     */
    public static function visibleGroups(): array
    {
        $groups = [];

        foreach (self::groups() as $group) {
            $items = array_values(array_filter(
                $group['items'],
                fn (array $item) => ! $item['hidden'] && self::allowed($item)
            ));

            if ($items !== []) {
                $groups[] = ['items' => $items] + $group;
            }
        }

        return $groups;
    }

    /**
     * Route de l'entrée à mettre en évidence pour la page courante.
     *
     * Une seule entrée est active : celle de la page elle-même si elle est au
     * menu (« Nouvelle visite »), sinon celle de sa rubrique (« Visites »).
     *
     * @param  array<int, array<string, mixed>>  $groups
     */
    public static function activeRoute(array $groups): ?string
    {
        return self::match($groups)['item']['route'] ?? null;
    }

    /**
     * Fil d'Ariane : groupe › entrée › page courante.
     *
     * @return array<int, array{label: string, url: ?string}>
     */
    public static function breadcrumb(): array
    {
        $routeName = (string) Route::currentRouteName();

        // Une page dont l'entrée n'est pas affichée garde ses noms d'origine.
        $match = self::match(self::visibleGroups()) ?? self::match(self::build([]));

        if ($match === null) {
            return [];
        }

        $item = $match['item'];
        $isIndex = $routeName === $item['route'];
        $crumbs = [
            ['label' => $match['group']['label'], 'url' => null],
            ['label' => $item['label'], 'url' => $isIndex ? null : route($item['route'])],
        ];

        if (! $isIndex && ($page = self::pageLabel($routeName)) !== null) {
            $crumbs[] = ['label' => $page, 'url' => null];
        }

        return $crumbs;
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     * @return array{group: array<string, mixed>, item: array<string, mixed>}|null
     */
    private static function match(array $groups): ?array
    {
        $routeName = (string) Route::currentRouteName();
        $section = strtok($routeName, '.');
        $best = null;
        $bestScore = 0;

        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                $score = match (true) {
                    $item['route'] === $routeName => 3,
                    ! self::covers($item) => 0,
                    strtok($item['route'], '.') === $section => 2,
                    default => 1,
                };

                if ($score > $bestScore) {
                    $best = ['group' => $group, 'item' => $item];
                    $bestScore = $score;
                }
            }
        }

        return $best;
    }

    private static function covers(array $item): bool
    {
        return request()->routeIs(...$item['active'])
            && ! (isset($item['except']) && request()->routeIs(...$item['except']));
    }

    /** Applique à une page du catalogue les choix enregistrés par l'administrateur. */
    private static function customize(array $page, array $entry): array
    {
        $icon = $entry['icon'] ?? null;

        return [
            'label' => ($entry['label'] ?? null) ?: $page['label'],
            'icon' => is_string($icon) && isset(self::ICONS[$icon]) ? $icon : $page['icon'],
            'hidden' => ($entry['hidden'] ?? false) === true && $page['route'] !== PageCatalog::PROTECTED_ROUTE,
            'always' => ($entry['always'] ?? false) === true,
        ] + $page;
    }

    /**
     * Organisation enregistrée. Une configuration illisible ne doit jamais
     * bloquer l'application : le menu d'origine est alors affiché.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function savedGroups(): array
    {
        $settings = CompanySetting::current();

        if ($settings->getRawOriginal('navigation') === null) {
            return [];
        }

        $groups = is_array($settings->navigation) ? ($settings->navigation['groups'] ?? null) : null;
        $valid = is_array($groups) && collect($groups)->every(
            fn ($group) => is_array($group)
                && is_string($group['key'] ?? null)
                && is_string($group['label'] ?? '')
                && is_array($group['items'] ?? null)
                && collect($group['items'])->every(fn ($item) => is_array($item) && is_string($item['label'] ?? ''))
        );

        if (! $valid) {
            Log::warning("Configuration du menu illisible : le menu d'origine est affiché.");

            return [];
        }

        return $groups;
    }

    private static function pageLabel(string $routeName): ?string
    {
        $specific = [
            'visits.calendar' => 'Calendrier',
            'visits.grouped.create' => 'Nouvelle visite de groupe',
            'visits.batch.show' => 'Visite de groupe',
            'invoices.statement.create' => 'Facture assureur / entreprise',
            'invoices.report.index' => 'Relevé des prestations',
            'assureurs.assures' => 'Fiche assureur',
            'assureurs.index' => 'Assureurs',
            'settings.appearance.edit' => 'Apparence et menu',
            'settings.client-fields.edit' => 'Champs des clients',
            'settings.invoice-templates.edit' => 'Modèles de factures',
            'settings.invoice-templates.index' => 'Modèles de factures',
        ];

        if (isset($specific[$routeName])) {
            return $specific[$routeName];
        }

        return match (substr($routeName, strrpos($routeName, '.') + 1)) {
            'create' => 'Création',
            'edit' => 'Modification',
            'show' => 'Détail',
            default => null,
        };
    }

    private static function allowed(array $item): bool
    {
        // Entrée en doublon pour qui a déjà la rubrique ; un administrateur voit tout.
        if (isset($item['unless']) && ! $item['always']
            && ! auth()->user()?->hasRole('administrateur')
            && Gate::any($item['unless'])) {
            return false;
        }

        // Mêmes permissions que la route : un lien visible ne mène jamais à un 403.
        return auth()->check() && Gate::check($item['can']);
    }
}
