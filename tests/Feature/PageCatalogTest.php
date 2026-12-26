<?php

namespace Tests\Feature;

use App\Support\Navigation;
use App\Support\PageCatalog;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Le catalogue du menu doit rester aligné sur les routes de l'application
 * (doc/menu-et-identite-configurables.md § 3 et 9.1).
 */
class PageCatalogTest extends TestCase
{
    /** Routes GET nommées, sans paramètre, définies par l'application. */
    private function pageRoutes(): Collection
    {
        return collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => in_array('GET', $route->methods(), true)
                && $route->getName() !== null
                && $route->parameterNames() === []
                && str_starts_with($route->getActionName(), 'App\\'))
            ->keyBy(fn (Route $route) => $route->getName());
    }

    public function test_every_page_is_described_or_explicitly_excluded(): void
    {
        $known = array_merge(array_keys(PageCatalog::pages()), array_keys(PageCatalog::EXCLUDED));
        $routes = $this->pageRoutes()->keys();

        $this->assertGreaterThan(30, $routes->count());
        $this->assertSame([], $routes->diff($known)->values()->all(), 'Page à décrire dans PageCatalog::pages() ou à lister dans EXCLUDED.');
        $this->assertSame([], array_values(array_intersect(array_keys(PageCatalog::pages()), array_keys(PageCatalog::EXCLUDED))));
    }

    public function test_every_catalogued_page_is_usable(): void
    {
        foreach (PageCatalog::pages() as $name => $page) {
            $this->assertTrue(Router::has($name), "Route inconnue : $name");
            $this->assertSame([], Router::getRoutes()->getByName($name)->parameterNames(), "Route avec paramètre : $name");
            $this->assertNotEmpty($page['label'], $name);
            $this->assertLessThanOrEqual(40, mb_strlen($page['label']), $name);
            $this->assertNotEmpty($page['description'], $name);
            $this->assertArrayHasKey($page['icon'], Navigation::ICONS, $name);
            $this->assertArrayHasKey($page['group'], PageCatalog::GROUPS, $name);
        }
    }

    public function test_catalogue_permissions_match_the_routes(): void
    {
        foreach (PageCatalog::pages() as $name => $page) {
            $required = collect(Router::getRoutes()->getByName($name)->gatherMiddleware())
                ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'permission:'))
                ->flatMap(fn (string $middleware) => explode(',', substr($middleware, strlen('permission:'))))
                ->unique()->sort()->values()->all();

            $this->assertSame($required, collect($page['can'])->sort()->values()->all(), "Permissions différentes de la route : $name");
        }
    }
}
