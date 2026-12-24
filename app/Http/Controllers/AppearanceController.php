<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Support\Navigation;
use App\Support\PageCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Apparence et menu : logo, nom affiché et organisation du menu
 * (doc/menu-et-identite-configurables.md).
 */
class AppearanceController extends Controller
{
    private const MAX_GROUPS = 12;

    public function edit(): View
    {
        $settings = CompanySetting::current();

        // Après un refus, l'administrateur retrouve l'organisation qu'il a soumise.
        $submitted = json_decode((string) old('navigation'), true);

        return view('settings.appearance', [
            'settings' => $settings,
            'pages' => $this->pagesForEditor(),
            'groups' => is_array($submitted) ? $submitted : $this->groupsForEditor(),
            'isCustomized' => $settings->navigation !== null,
        ]);
    }

    public function updateIdentity(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'app_name' => 'nullable|string|max:40',
            'app_tagline' => 'nullable|string|max:60',
            'logo' => 'nullable|file|mimes:png,jpg,jpeg|max:1024|dimensions:min_width=64,min_height=64,max_width=2000,max_height=2000',
            'remove_logo' => 'sometimes|boolean',
        ], [
            'logo.mimes' => 'Le logo doit être une image PNG ou JPEG.',
            'logo.max' => 'Le logo ne doit pas dépasser 1 Mo.',
            'logo.uploaded' => "Le logo n'a pas pu être envoyé : vérifiez qu'il ne dépasse pas 1 Mo.",
            'logo.dimensions' => 'Le logo doit mesurer entre 64 et 2 000 pixels de côté.',
        ], [
            'app_name' => 'nom affiché',
            'app_tagline' => 'sous-titre',
        ]);

        $settings = CompanySetting::instance();
        $previous = $settings->logo_path;
        $attributes = [
            'app_name' => $validated['app_name'] ?? null,
            'app_tagline' => $validated['app_tagline'] ?? null,
        ];
        $uploaded = null;

        if ($request->hasFile('logo')) {
            $uploaded = $request->file('logo')->store('identity', CompanySetting::LOGO_DISK);

            if ($uploaded === false) {
                return back()->withInput()->with('error', "Le logo n'a pas pu être enregistré sur le serveur.");
            }

            $attributes['logo_path'] = $uploaded;
        } elseif ($request->boolean('remove_logo')) {
            $attributes['logo_path'] = null;
            $attributes['logo'] = null;
        }

        try {
            $settings->update($attributes);
        } catch (Throwable $e) {
            if ($uploaded) {
                Storage::disk(CompanySetting::LOGO_DISK)->delete($uploaded);
            }

            throw $e;
        }

        // L'ancien fichier n'est supprimé qu'une fois le changement enregistré.
        if ($previous && $previous !== $settings->logo_path) {
            Storage::disk(CompanySetting::LOGO_DISK)->delete($previous);
        }

        return redirect()->route('settings.appearance.edit')->with('success', 'Identité mise à jour.');
    }

    /**
     * Logo envoyé par l'administrateur, visible sans connexion (page de connexion).
     *
     * Le dossier storage n'est pas accessible au serveur web de production : le
     * fichier passe par l'application, et seul le logo en cours est servi. Son nom
     * change à chaque envoi, il peut donc rester en cache dans le navigateur.
     */
    public function logo(string $file): StreamedResponse
    {
        $settings = CompanySetting::current();

        abort_unless($settings->uploadedLogoExists() && basename($settings->logo_path) === $file, 404);

        return Storage::disk(CompanySetting::LOGO_DISK)->response($settings->logo_path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updateMenu(Request $request): RedirectResponse
    {
        $groups = json_decode((string) $request->input('navigation'), true);

        $validated = Validator::make(['groups' => $groups], [
            'groups' => ['required', 'array', 'list', 'max:'.self::MAX_GROUPS],
            'groups.*.key' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', 'distinct'],
            'groups.*.label' => ['required', 'string', 'max:40'],
            'groups.*.items' => ['present', 'array', 'list'],
            'groups.*.items.*.route' => ['required', 'string', 'distinct', Rule::in(array_keys(PageCatalog::pages()))],
            'groups.*.items.*.label' => ['nullable', 'string', 'max:40'],
            'groups.*.items.*.icon' => ['nullable', 'string', Rule::in(array_keys(Navigation::ICONS))],
            'groups.*.items.*.hidden' => ['sometimes', 'boolean'],
            'groups.*.items.*.always' => ['sometimes', 'boolean'],
        ], [
            'groups.required' => 'Le menu envoyé est vide ou illisible.',
            'groups.array' => 'Le menu envoyé est illisible.',
            'groups.max' => 'Le menu ne peut pas dépasser '.self::MAX_GROUPS.' groupes.',
            'groups.*.label.required' => 'Chaque groupe doit avoir un nom.',
            'groups.*.label.max' => "Le nom d'un groupe ne doit pas dépasser 40 caractères.",
            'groups.*.items.*.label.max' => "Le nom d'une entrée ne doit pas dépasser 40 caractères.",
            'groups.*.items.*.route.in' => "Une des pages n'existe pas dans l'application.",
            'groups.*.items.*.route.distinct' => 'Une page ne peut figurer qu\'une seule fois dans le menu.',
        ])->after(function ($validator) use ($groups) {
            $protected = collect(is_array($groups) ? $groups : [])
                ->flatMap(fn ($group) => is_array($group['items'] ?? null) ? $group['items'] : [])
                ->first(fn ($item) => is_array($item) && ($item['route'] ?? null) === PageCatalog::PROTECTED_ROUTE);

            if ($protected['hidden'] ?? false) {
                $validator->errors()->add('groups', '« Paramètres du centre » ne peut pas être masqué : il donne accès à cet écran.');
            }
        });

        if ($validated->fails()) {
            return redirect()->route('settings.appearance.edit')->withErrors($validated)->withInput();
        }

        CompanySetting::instance()->update([
            'navigation' => ['version' => 1, 'groups' => $this->normalize($groups)],
        ]);

        return redirect()->route('settings.appearance.edit')->with('success', 'Menu enregistré.');
    }

    public function resetMenu(): RedirectResponse
    {
        CompanySetting::instance()->update(['navigation' => null]);

        return redirect()->route('settings.appearance.edit')->with('success', "Menu d'origine rétabli.");
    }

    /**
     * Ne conserve que les champs connus et les écarts avec le catalogue, pour que
     * les libellés d'origine suivent les évolutions de l'application.
     */
    private function normalize(array $groups): array
    {
        $pages = PageCatalog::pages();

        return array_map(function (array $group) use ($pages) {
            $label = trim($group['label']);

            return array_filter([
                'key' => $group['key'],
                'label' => $label === (PageCatalog::GROUPS[$group['key']] ?? null) ? null : $label,
            ]) + ['items' => array_map(function (array $item) use ($pages) {
                $page = $pages[$item['route']];
                $label = trim($item['label'] ?? '');
                $icon = $item['icon'] ?? null;

                return array_filter([
                    'route' => $item['route'],
                    'label' => $label === $page['label'] ? null : $label,
                    'icon' => $icon === $page['icon'] ? null : $icon,
                    'hidden' => (bool) ($item['hidden'] ?? false),
                    'always' => isset($page['unless']) && ($item['always'] ?? false),
                ]);
            }, $group['items'])];
        }, $groups);
    }

    /** Menu actuel, réduit aux champs modifiables. */
    private function groupsForEditor(): array
    {
        return array_map(fn (array $group) => [
            'key' => $group['key'],
            'label' => $group['label'],
            'items' => array_map(fn (array $item) => [
                'route' => $item['route'],
                'label' => $item['label'],
                'icon' => $item['icon'],
                'hidden' => $item['hidden'],
                'always' => $item['always'],
            ], $group['items']),
        ], Navigation::groups());
    }

    /** Catalogue présenté à l'administrateur, avec les rôles qui verront chaque page. */
    private function pagesForEditor(): array
    {
        $roles = Role::with('permissions')->orderBy('name')->get();

        return array_map(function (array $page) use ($roles) {
            $allowed = $roles->filter(
                fn (Role $role) => collect($page['can'])->diff($role->permissions->pluck('name'))->isEmpty()
            );

            return [
                'label' => $page['label'],
                'description' => $page['description'],
                'keywords' => implode(' ', $page['keywords']),
                'icon' => $page['icon'],
                'group' => PageCatalog::GROUPS[$page['group']],
                'default' => $page['default'],
                'conditional' => isset($page['unless']),
                'roles' => $page['can'] === []
                    ? 'tous les utilisateurs'
                    : ($allowed->map(fn (Role $role) => ucfirst($role->name))->implode(', ') ?: 'aucun rôle pour le moment'),
            ];
        }, PageCatalog::pages());
    }
}
