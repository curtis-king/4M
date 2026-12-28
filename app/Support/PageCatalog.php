<?php

namespace App\Support;

/**
 * Catalogue des pages que l'administrateur peut placer dans le menu
 * (doc/menu-et-identite-configurables.md § 3).
 *
 * Toute route GET nommée et sans paramètre doit être soit décrite dans pages(),
 * soit listée dans EXCLUDED avec son motif : PageCatalogTest le vérifie.
 */
class PageCatalog
{
    /** Page qui ne peut pas être masquée : elle mène à l'éditeur du menu. */
    public const PROTECTED_ROUTE = 'settings.edit';

    /** Groupes d'origine, dans l'ordre du menu. */
    public const GROUPS = [
        'today' => "Aujourd'hui",
        'reception' => 'Accueil',
        'billing' => 'Facturation',
        'laboratory' => 'Laboratoire',
        'accounting' => 'Comptabilité',
        'administration' => 'Administration',
        'help' => 'Aide',
    ];

    /** Routes GET sans paramètre volontairement absentes du catalogue. */
    public const EXCLUDED = [
        'login' => 'Connexion et compte',
        'register' => 'Connexion et compte',
        'password.request' => 'Connexion et compte',
        'password.confirm' => 'Connexion et compte',
        'verification.notice' => 'Connexion et compte',
        'dashboard.administrateur' => 'Variante du tableau de bord par rôle',
        'dashboard.comptabilite' => 'Variante du tableau de bord par rôle',
        'dashboard.accueil' => 'Variante du tableau de bord par rôle',
        'finance.exports.sales' => 'Téléchargement',
        'finance.exports.receipts' => 'Téléchargement',
        'finance.balance.print' => 'Impression',
        'invoices.report.print' => 'Impression',
        'search' => 'Données pour la recherche',
        'services.options' => 'Données pour les formulaires',
        'invoices.statement.options' => 'Données pour les formulaires',
    ];

    /**
     * Pages décrites, par nom de route et dans l'ordre du menu d'origine.
     *
     * - can     : permissions exigées par la route (toutes nécessaires) ;
     * - unless  : entrée masquée si l'utilisateur possède une de ces permissions,
     *             sauf pour un administrateur ou si « Toujours afficher » est coché ;
     * - active  : routes pour lesquelles l'entrée est mise en évidence ;
     * - default : présente dans le menu d'origine.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function pages(): array
    {
        $pages = [
            // Aujourd'hui
            'dashboard' => ['group' => 'today', 'label' => 'Tableau du jour', 'description' => 'Activité du jour et points à traiter, selon le rôle.', 'keywords' => ['accueil', 'statistiques', 'tableau de bord'], 'icon' => 'home', 'active' => ['dashboard', 'dashboard.*'], 'default' => true],

            // Accueil
            'visits.index' => ['group' => 'reception', 'label' => 'Visites', 'description' => 'Liste des visites, avec leur état et leur facturation.', 'keywords' => ['prestations', 'consultations'], 'icon' => 'visits', 'can' => ['view visits'], 'active' => ['visits.*'], 'default' => true],
            'visits.create' => ['group' => 'reception', 'label' => 'Nouvelle visite', 'description' => "Enregistrer la visite d'un patient et ses examens.", 'keywords' => ['ajouter', 'prestation', 'patient'], 'icon' => 'visits', 'can' => ['view visits', 'create visit']],
            'visits.grouped.create' => ['group' => 'reception', 'label' => 'Nouvelle visite de groupe', 'description' => 'Enregistrer plusieurs patients en une seule saisie.', 'keywords' => ['campagne', 'entreprise', 'employés', 'groupée'], 'icon' => 'clients', 'can' => ['view visits', 'create visit']],
            'visits.calendar' => ['group' => 'reception', 'label' => 'Calendrier des visites', 'description' => 'Visites présentées par date.', 'keywords' => ['agenda', 'planning', 'rendez-vous'], 'icon' => 'visits', 'can' => ['view visits']],
            'clients.index' => ['group' => 'reception', 'label' => 'Patients & clients', 'description' => 'Annuaire des particuliers et des entreprises.', 'keywords' => ['annuaire', 'répertoire', 'entreprises'], 'icon' => 'clients', 'can' => ['view clients'], 'active' => ['clients.*', 'assureurs.*'], 'default' => true],
            'clients.create' => ['group' => 'reception', 'label' => 'Nouveau client', 'description' => 'Créer un particulier ou une entreprise.', 'keywords' => ['ajouter', 'patient', 'entreprise'], 'icon' => 'clients', 'can' => ['view clients', 'create client']],
            // Annuaire unique : les assureurs sont un onglet de « Patients & clients » ;
            // l'entrée séparée ne reste que pour les administrateurs et pour qui
            // n'a pas accès à l'annuaire.
            'assureurs.index' => ['group' => 'reception', 'label' => 'Assureurs', 'description' => 'Liste des assureurs et accès à leurs assurés.', 'keywords' => ['assurances', 'mutuelle', 'prise en charge'], 'icon' => 'insurers', 'can' => ['manage insurers'], 'unless' => ['view clients'], 'active' => ['assureurs.*'], 'default' => true],

            // Facturation
            'invoices.index' => ['group' => 'billing', 'label' => 'Factures', 'description' => 'Liste des factures et de leur état.', 'keywords' => ['facturation', 'impayés'], 'icon' => 'invoices', 'can' => ['view invoices'], 'active' => ['invoices.*'], 'except' => ['invoices.to-bill', 'invoices.statement.*', 'invoices.report.*'], 'default' => true],
            'invoices.create' => ['group' => 'billing', 'label' => 'Nouvelle facture', 'description' => 'Créer une facture sans passer par une visite.', 'keywords' => ['ajouter', 'vente'], 'icon' => 'invoices', 'can' => ['view invoices', 'create invoice']],
            'invoices.to-bill' => ['group' => 'billing', 'label' => 'À facturer', 'description' => 'Ce qui reste à facturer aux assureurs et aux entreprises.', 'keywords' => ['en attente', 'mensuel', 'période'], 'icon' => 'tobill', 'can' => ['view invoices', 'create invoice'], 'active' => ['invoices.to-bill', 'invoices.statement.*'], 'default' => true],
            'invoices.statement.create' => ['group' => 'billing', 'label' => 'Facture assureur / entreprise', 'description' => "Préparer la facture d'une période.", 'keywords' => ['périodique', 'relevé', 'mensuelle'], 'icon' => 'tobill', 'can' => ['view invoices', 'create invoice']],
            'invoices.report.index' => ['group' => 'billing', 'label' => 'Relevé des prestations', 'description' => 'Relevé des prestations de services par entreprise, assuré et période ; génération de la facture des prestations non facturées et impression.', 'keywords' => ['visites', 'facture assureur', 'relevé', 'employé', 'agent', 'période', 'certification'], 'icon' => 'balance', 'can' => ['view invoices', 'print invoice'], 'active' => ['invoices.report.*'], 'default' => true],
            'payments.index' => ['group' => 'billing', 'label' => 'Encaissements', 'description' => 'Liste des paiements reçus.', 'keywords' => ['paiements', 'règlements'], 'icon' => 'payments', 'can' => ['manage payments'], 'active' => ['payments.*'], 'except' => ['payments.daily'], 'default' => true],
            'payments.daily' => ['group' => 'billing', 'label' => 'Caisse du jour', 'description' => 'Totaux du jour par mode de paiement et clôture imprimable.', 'keywords' => ['clôture', 'espèces', 'mobile money'], 'icon' => 'cash', 'can' => ['manage payments'], 'default' => true],
            'devis.index' => ['group' => 'billing', 'label' => 'Devis', 'description' => 'Liste des devis.', 'keywords' => ['proforma', 'estimation'], 'icon' => 'devis', 'can' => ['view devis'], 'active' => ['devis.*'], 'default' => true],
            'devis.create' => ['group' => 'billing', 'label' => 'Nouveau devis', 'description' => 'Créer un devis.', 'keywords' => ['ajouter', 'proforma', 'estimation'], 'icon' => 'devis', 'can' => ['view devis', 'create devis']],

            // Laboratoire
            'services.index' => ['group' => 'laboratory', 'label' => "Catalogue d'examens", 'description' => 'Examens proposés et leurs tarifs.', 'keywords' => ['analyses', 'prix', 'services'], 'icon' => 'services', 'can' => ['manage services'], 'active' => ['services.*'], 'default' => true],
            'services.create' => ['group' => 'laboratory', 'label' => 'Nouvel examen', 'description' => 'Ajouter un examen au catalogue.', 'keywords' => ['analyse', 'service', 'tarif'], 'icon' => 'services', 'can' => ['manage services']],
            'reagents.index' => ['group' => 'laboratory', 'label' => 'Stock & réactifs', 'description' => "Quantités en stock et seuils d'alerte.", 'keywords' => ['inventaire', 'approvisionnement'], 'icon' => 'reagents', 'can' => ['manage reagents'], 'active' => ['reagents.*'], 'default' => true],
            'reagents.create' => ['group' => 'laboratory', 'label' => 'Nouveau réactif', 'description' => 'Ajouter un réactif au stock.', 'keywords' => ['inventaire', 'approvisionnement'], 'icon' => 'reagents', 'can' => ['manage reagents']],

            // Comptabilité
            'finance.balance.index' => ['group' => 'accounting', 'label' => 'Balance clients', 'description' => 'Situation des comptes clients.', 'keywords' => ['soldes', 'dettes', 'relevé'], 'icon' => 'balance', 'can' => ['view financial data'], 'active' => ['finance.balance*'], 'default' => true],
            'finance.exports' => ['group' => 'accounting', 'label' => 'Exports Sage', 'description' => 'Exporter les ventes et les encaissements vers Sage.', 'keywords' => ['csv', 'journal', 'comptabilité'], 'icon' => 'exports', 'can' => ['view financial data', 'export financial data'], 'active' => ['finance.exports*'], 'default' => true],
            'finance.imports' => ['group' => 'accounting', 'label' => 'Imports Excel', 'description' => 'Importer des données à partir des modèles Excel.', 'keywords' => ['fichier', 'charger'], 'icon' => 'imports', 'can' => ['view financial data', 'import financial data'], 'active' => ['finance.import*'], 'default' => true],

            // Administration
            'users.index' => ['group' => 'administration', 'label' => 'Utilisateurs', 'description' => "Comptes des utilisateurs de l'application.", 'keywords' => ['comptes', 'personnel', 'équipe'], 'icon' => 'users', 'can' => ['manage users'], 'active' => ['users.*'], 'default' => true],
            'users.create' => ['group' => 'administration', 'label' => 'Nouvel utilisateur', 'description' => 'Créer un compte utilisateur.', 'keywords' => ['ajouter', 'compte', 'personnel'], 'icon' => 'users', 'can' => ['manage users']],
            'roles.index' => ['group' => 'administration', 'label' => 'Rôles & permissions', 'description' => 'Droits accordés à chaque rôle.', 'keywords' => ['accès', 'droits', 'sécurité'], 'icon' => 'roles', 'can' => ['manage roles'], 'active' => ['roles.*'], 'default' => true],
            'roles.create' => ['group' => 'administration', 'label' => 'Nouveau rôle', 'description' => 'Créer un rôle et choisir ses droits.', 'keywords' => ['ajouter', 'accès', 'droits'], 'icon' => 'roles', 'can' => ['manage roles']],
            'activity.index' => ['group' => 'administration', 'label' => "Journal d'activité", 'description' => 'Connexions, créations, modifications et suppressions enregistrées.', 'keywords' => ['audit', 'historique', 'traçabilité', 'journal', 'activité'], 'icon' => 'activity', 'can' => ['view audit log'], 'active' => ['activity.*'], 'default' => true],
            'settings.edit' => ['group' => 'administration', 'label' => 'Paramètres du centre', 'description' => 'Coordonnées, banque, SFEC et codes comptables.', 'keywords' => ['configuration', 'réglages'], 'icon' => 'settings', 'can' => ['manage settings'], 'active' => ['settings.*'], 'default' => true],
            'settings.appearance.edit' => ['group' => 'administration', 'label' => 'Apparence et menu', 'description' => 'Logo, nom affiché et organisation du menu.', 'keywords' => ['personnaliser', 'identité', 'navigation'], 'icon' => 'settings', 'can' => ['manage settings']],
            'settings.client-fields.edit' => ['group' => 'administration', 'label' => 'Champs des clients', 'description' => 'Champs obligatoires ou facultatifs des clients, avec les exigences SFEC.', 'keywords' => ['obligatoire', 'facultatif', 'formulaire', 'patient'], 'icon' => 'clients', 'can' => ['manage settings']],
            'settings.invoice-templates.index' => ['group' => 'administration', 'label' => 'Modèles de factures', 'description' => 'Désignations, blocs et éléments affichés sur les factures imprimées.', 'keywords' => ['template', 'impression', 'personnaliser', 'désignation'], 'icon' => 'settings', 'can' => ['manage settings']],

            // Aide
            'guide.index' => ['group' => 'help', 'label' => "Guide d'utilisation", 'description' => "Mode d'emploi de l'application.", 'keywords' => ['aide', 'manuel', 'documentation'], 'icon' => 'guide', 'active' => ['guide.*'], 'default' => true],
            'profile.edit' => ['group' => 'help', 'label' => 'Mon profil', 'description' => "Nom, e-mail et mot de passe de l'utilisateur connecté.", 'keywords' => ['compte', 'mot de passe'], 'icon' => 'users'],
        ];

        foreach ($pages as $route => $page) {
            $pages[$route] = $page + [
                'route' => $route,
                'can' => [],
                'active' => [$route],
                'default' => false,
            ];
        }

        return $pages;
    }
}
