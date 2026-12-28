<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-900 leading-tight">Guide d'utilisation</h2>
                <p class="mt-0.5 text-sm text-ink-600">Prise en main illustrée de votre espace 4M Santé.</p>
            </div>
            <button type="button" onclick="window.print()" class="btn btn-secondary print:hidden">
                Imprimer le guide
            </button>
        </div>
    </x-slot>

    <style>
        .guide-page { --g-brand: #17854F; --g-brand-dark: #10452C; --g-brand-soft: #EEF8F2; --g-ink: #1A201C; --g-muted: #5B635E; --g-border: #E4E8E5; --g-bg: #F7F8F7; }
        .guide-shell { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; }
        @media (min-width: 1024px) { .guide-shell { grid-template-columns: 16rem minmax(0, 1fr); align-items: start; } }
        .guide-toc { background: #fff; border-radius: 1rem; box-shadow: 0 4px 24px -4px rgba(16,24,40,.08); padding: 1.25rem; }
        @media (min-width: 1024px) { .guide-toc { position: sticky; top: 1.5rem; max-height: calc(100vh - 3rem); overflow: auto; } }
        .guide-toc h3 { font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; color: #9AA19C; font-weight: 600; margin-bottom: .75rem; }
        .guide-toc ol { list-style: none; margin: 0; padding: 0; display: grid; gap: .15rem; }
        .guide-toc a { display: flex; gap: .55rem; align-items: baseline; padding: .4rem .5rem; border-radius: .5rem; color: #374151; font-size: .82rem; line-height: 1.3; text-decoration: none; }
        .guide-toc a:hover { background: var(--g-brand-soft); color: var(--g-brand-dark); }
        .guide-toc a span { color: var(--g-brand); font-weight: 700; font-size: .72rem; min-width: 1.1rem; }
        .guide-intro { background: linear-gradient(135deg, #10452C 0%, #136A40 55%, #17854F 100%); color: #fff; border-radius: 1rem; padding: 1.5rem 1.75rem; box-shadow: 0 4px 24px -4px rgba(16,24,40,.12); }
        .guide-intro h3 { font-size: 1.2rem; font-weight: 700; margin: 0 0 .4rem; }
        .guide-intro p { color: rgba(255,255,255,.82); font-size: .9rem; line-height: 1.55; margin: 0; max-width: 52rem; }
        .guide-chip-row { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: 1rem; }
        .guide-chip { background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.18); border-radius: 999px; padding: .3rem .7rem; font-size: .75rem; color: #fff; }
        .guide-card { background: #fff; border-radius: 1rem; box-shadow: 0 4px 24px -4px rgba(16,24,40,.08); padding: 1.5rem; margin-top: 1.25rem; scroll-margin-top: 1.5rem; }
        @media (min-width: 640px) { .guide-card { padding: 1.75rem 2rem; } }
        .guide-card h3 { display: flex; align-items: center; gap: .65rem; font-size: 1.15rem; font-weight: 700; color: var(--g-ink); margin: 0 0 .75rem; }
        .guide-card h3 .guide-num { display: inline-flex; align-items: center; justify-content: center; width: 1.8rem; height: 1.8rem; border-radius: .55rem; background: var(--g-brand-soft); color: var(--g-brand-dark); font-size: .82rem; font-weight: 700; flex: none; }
        .guide-card h4 { font-size: .9rem; font-weight: 700; color: var(--g-ink); margin: 1.35rem 0 .45rem; }
        .guide-card p, .guide-card li { font-size: .875rem; line-height: 1.65; color: var(--g-muted); }
        .guide-card p { margin: .45rem 0; }
        .guide-card strong { color: var(--g-ink); font-weight: 600; }
        .guide-card ol, .guide-card ul { margin: .5rem 0 .75rem; padding-left: 1.25rem; }
        .guide-card ol { list-style: decimal; }
        .guide-card ul { list-style: disc; }
        .guide-card li { margin: .25rem 0; }
        .guide-steps { counter-reset: step; list-style: none !important; padding: 0 !important; display: grid; gap: .55rem; margin: .75rem 0 .9rem !important; }
        .guide-steps > li { counter-increment: step; position: relative; padding-left: 2.15rem; margin: 0 !important; }
        .guide-steps > li::before { content: counter(step); position: absolute; left: 0; top: .05rem; width: 1.45rem; height: 1.45rem; display: flex; align-items: center; justify-content: center; border-radius: 999px; background: var(--g-brand); color: #fff; font-size: .72rem; font-weight: 700; }
        .guide-note { border-radius: .75rem; padding: .8rem 1rem; font-size: .82rem; line-height: 1.55; margin: .9rem 0; border: 1px solid; }
        .guide-note strong { font-weight: 700; }
        .guide-note-info { background: #EEF8F2; border-color: #D6EFE0; color: #125535; }
        .guide-note-info strong { color: #10452C; }
        .guide-note-warn { background: #FFF4DB; border-color: #F3D79A; color: #7A4A00; }
        .guide-note-warn strong { color: #6B3F00; }
        .guide-figure { margin: 1rem 0 1.1rem; }
        .guide-figure a { display: block; border-radius: .75rem; overflow: hidden; border: 1px solid var(--g-border); background: #fff; box-shadow: 0 2px 10px rgba(16,24,40,.06); }
        .guide-figure img { display: block; width: 100%; height: auto; }
        .guide-figure figcaption { margin-top: .45rem; font-size: .76rem; color: #6B7280; line-height: 1.45; }
        .guide-figure figcaption strong { color: var(--g-ink); }
        .guide-table-wrap { overflow-x: auto; margin: .8rem 0 1rem; border: 1px solid var(--g-border); border-radius: .75rem; }
        .guide-table { width: 100%; border-collapse: collapse; font-size: .82rem; }
        .guide-table th { background: var(--g-bg); color: var(--g-muted); text-align: left; font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; padding: .65rem .8rem; border-bottom: 1px solid var(--g-border); white-space: nowrap; }
        .guide-table td { padding: .65rem .8rem; border-bottom: 1px solid #F0F2F0; color: var(--g-muted); vertical-align: top; line-height: 1.5; }
        .guide-table tr:last-child td { border-bottom: 0; }
        .guide-table td strong { color: var(--g-ink); }
        .guide-badge { display: inline-block; padding: .12rem .5rem; border-radius: 999px; font-size: .7rem; font-weight: 600; background: var(--g-brand-soft); color: var(--g-brand-dark); white-space: nowrap; }
        .guide-grid-2 { display: grid; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
        @media (min-width: 768px) { .guide-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .guide-mini { border: 1px solid var(--g-border); border-radius: .75rem; padding: .9rem 1rem; background: #FCFDFC; }
        .guide-mini h5 { margin: 0 0 .3rem; font-size: .84rem; font-weight: 700; color: var(--g-ink); }
        .guide-mini p { margin: 0; font-size: .8rem; }
        .guide-signature { display: flex; }
        .guide-signature-top { justify-content: flex-end; margin-bottom: .75rem; }
        .guide-signature-end { justify-content: center; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--g-border); }
        .guide-toc a[aria-current] { background: var(--g-brand-soft); color: var(--g-brand-dark); font-weight: 600; }
        .guide-book-ready { position: relative; perspective: 2200px; perspective-origin: 50% 40vh; }
        .guide-book-ready .guide-card { margin-top: 0; min-height: calc(100vh - 13rem); border-left: 3px solid #D6EFE0; }
        .guide-book-ready .guide-card[hidden] { display: none; }
        .guide-book-ready .guide-card[hidden="until-found"] { display: block; content-visibility: hidden; height: 0; min-height: 0; padding: 0; border: 0; box-shadow: none; }
        .guide-book-ready h3:focus { outline: none; }
        .guide-leaf { position: absolute; inset: 0 0 auto 0; z-index: 5; overflow: hidden; transform-origin: left center; backface-visibility: hidden; border-radius: 1rem; background: #fff; box-shadow: 0 10px 40px -8px rgba(16,24,40,.25); }
        .guide-pager { position: sticky; bottom: .75rem; z-index: 10; display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-top: 1rem; padding: .6rem .75rem; background: #fff; border: 1px solid var(--g-border); border-radius: 1rem; box-shadow: 0 4px 24px -4px rgba(16,24,40,.16); }
        .guide-pager[hidden] { display: none; }
        .guide-pager p { min-width: 0; margin: 0; text-align: center; font-size: .75rem; color: var(--g-muted); }
        .guide-pager strong { display: block; font-size: .85rem; color: var(--g-ink); }
        @media (max-width: 480px) { .guide-pager-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); } }
        @media print {
            .guide-pager, .guide-leaf { display: none !important; }
            .guide-book .guide-card[hidden] { display: block !important; content-visibility: visible !important; height: auto !important; padding: 1.5rem !important; margin-top: 1.25rem !important; }
            .guide-book .guide-card { min-height: 0 !important; }
            .guide-toc, .guide-print-hide { display: none !important; }
            .guide-shell { display: block; }
            .guide-card { box-shadow: none; border: 1px solid #ddd; break-inside: avoid-page; }
            .guide-figure { break-inside: avoid; }
        }
    </style>

    <div class="py-6 guide-page">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="guide-signature guide-signature-top">
                <x-site-signature />
            </div>
            <div class="guide-intro">
                <h3>Bienvenue dans votre espace 4M Santé</h3>
                <p>
                    Ce guide présente, écran par écran, les gestes quotidiens du laboratoire :
                    accueillir un patient, créer une visite, facturer, encaisser, suivre les devis,
                    gérer le catalogue et les réactifs, exporter vers la comptabilité et administrer
                    votre espace. Tournez les feuilles avec les boutons, les flèches du clavier ← → ou en
                    glissant le doigt. Cliquez sur une capture pour l'agrandir.
                </p>
                <div class="guide-chip-row">
                    <span class="guide-chip">Secrétariat</span>
                    <span class="guide-chip">Comptabilité</span>
                    <span class="guide-chip">Direction / Administrateur</span>
                    <span class="guide-chip">Facturation SFEC</span>
                </div>
            </div>

            <div class="guide-shell mt-6">
                {{-- Sommaire --}}
                <aside class="guide-toc" aria-label="Sommaire du guide">
                    <h3>Sommaire</h3>
                    <ol>
                        <li><a href="#demarrer"><span>1</span> Démarrer et se repérer</a></li>
                        <li><a href="#patients"><span>2</span> Patients &amp; clients</a></li>
                        <li><a href="#assureurs"><span>3</span> Assureurs &amp; prises en charge</a></li>
                        <li><a href="#visites"><span>4</span> Visites et prestations</a></li>
                        <li><a href="#factures"><span>5</span> Factures</a></li>
                        <li><a href="#periodiques"><span>6</span> Factures périodiques</a></li>
                        <li><a href="#comprendre-sfec"><span>7</span> Comprendre la facturation SFEC</a></li>
                        <li><a href="#sfec"><span>8</span> Certifier une facture</a></li>
                        <li><a href="#encaissements"><span>9</span> Encaissements &amp; caisse</a></li>
                        <li><a href="#devis"><span>10</span> Devis</a></li>
                        <li><a href="#laboratoire"><span>11</span> Catalogue &amp; réactifs</a></li>
                        <li><a href="#comptabilite"><span>12</span> Comptabilité</a></li>
                        <li><a href="#administration"><span>13</span> Administration</a></li>
                        <li><a href="#memo"><span>14</span> Aide-mémoire</a></li>
                    </ol>
                </aside>

                <div class="min-w-0">
                    <div id="guide-book" class="guide-book">
                    {{-- 1. Démarrer --}}
                    <section id="demarrer" class="guide-card">
                        <h3><span class="guide-num">1</span> Démarrer et se repérer</h3>

                        <h4>Se connecter</h4>
                        <ol class="guide-steps">
                            <li>Ouvrez l'adresse de votre espace 4M Santé dans votre navigateur.</li>
                            <li>Saisissez votre <strong>adresse e-mail</strong> et votre <strong>mot de passe</strong>, puis validez.</li>
                            <li>En cas d'oubli, utilisez le lien <strong>« Mot de passe oublié ? »</strong> et suivez le lien reçu par e-mail.</li>
                        </ol>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/01-connexion.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/01-connexion.png') }}" alt="Écran de connexion à l'application 4M Santé" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Écran de connexion.</strong> Saisissez votre e-mail et votre mot de passe pour accéder à votre tableau de bord.</figcaption>
                        </figure>

                        <h4>Lire l'écran principal</h4>
                        <p>
                            Après connexion, vous arrivez sur votre <strong>tableau du jour</strong>. Le menu de gauche regroupe
                            les rubriques par usage : <strong>Aujourd'hui</strong>, <strong>Accueil</strong> (visites, patients),
                            <strong>Facturation</strong>, <strong>Laboratoire</strong>, <strong>Comptabilité</strong>,
                            <strong>Administration</strong> et <strong>Aide</strong> (ce guide). Seules les rubriques autorisées
                            pour votre rôle s'affichent.
                        </p>
                        <ul>
                            <li><strong>Barre supérieure :</strong> fil d'Ariane à gauche, recherche globale au centre (raccourci clavier <strong>/</strong>), cloche de notifications et menu utilisateur à droite.</li>
                            <li><strong>Recherche globale :</strong> tapez au moins 2 caractères pour retrouver un patient, une société, une facture ou une visite.</li>
                            <li><strong>Cloche :</strong> signale les réactifs dont le stock est bas et renvoie vers leur fiche.</li>
                            <li><strong>Menu utilisateur :</strong> accède à <strong>Mon profil</strong> et à <strong>Se déconnecter</strong>.</li>
                            <li><strong>Replier le menu :</strong> le bouton en bas du menu réduit la barre latérale aux icônes pour gagner de la place.</li>
                        </ul>
                        <div class="guide-note guide-note-info">
                            <strong>Saisie interrompue ?</strong> Les formulaires de client, de visite, de devis et de facture gardent votre saisie
                            pendant <strong>7 jours</strong>. Rouvrez le formulaire et cliquez sur <strong>Reprendre ma saisie</strong>.
                        </div>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/02-tableau-de-bord.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/02-tableau-de-bord.png') }}" alt="Tableau de bord administrateur avec indicateurs et graphiques" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Tableau de bord Administrateur / Direction.</strong> Vue d'ensemble du chiffre d'affaires, des factures, des clients, des devis et des alertes de stock.</figcaption>
                        </figure>
                        <div class="guide-note guide-note-info">
                            <strong>Trois tableaux de bord selon votre rôle :</strong> l'Administrateur / Direction voit l'activité complète et les graphiques ;
                            le Comptable voit les encaissements, les restes à recouvrer et les devis à convertir ; le Secrétaire voit les visites du jour,
                            les clients récents et les devis, <strong>sans les montants</strong>.
                        </div>
                    </section>

                    {{-- 2. Patients & clients --}}
                    <section id="patients" class="guide-card">
                        <h3><span class="guide-num">2</span> Patients &amp; clients</h3>
                        <p>
                            Le menu <strong>Patients &amp; clients</strong> rassemble les particuliers, les entreprises et les assureurs.
                            Utilisez les onglets <strong>Tous / Particuliers / Entreprises / Assureurs</strong> et la recherche
                            (nom, téléphone, e-mail) pour retrouver une fiche en quelques secondes. L'onglet
                            <strong>Incomplets pour la facturation SFEC</strong> liste les fiches à compléter avant de pouvoir certifier.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/03-clients.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/03-clients.png') }}" alt="Liste des patients et clients avec onglets par type" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Liste des patients &amp; clients.</strong> Filtres par type, recherche rapide et actions Modifier / Supprimer.</figcaption>
                        </figure>

                        <h4>Créer une fiche client</h4>
                        <ol class="guide-steps">
                            <li>Cliquez sur <strong>+ Nouveau client</strong>.</li>
                            <li>Choisissez le <strong>type</strong> : <em>Particulier</em>, <em>Entreprise</em> (société, ONG, administration) ou <em>Assureur</em>.</li>
                            <li>Renseignez l'<strong>identité</strong> et les <strong>coordonnées</strong>. Les champs obligatoires portent un astérisque : votre administrateur les choisit (voir § 13). Au départ, le téléphone et l'e-mail sont obligatoires pour une entreprise ou un assureur, facultatifs pour un particulier.</li>
                            <li>Pour une entreprise ou un assureur, complétez la <strong>personne de contact</strong> et les informations fiscales (NIU, RCCM, TVA). Le NIU est vérifié automatiquement ; sans lui, leurs factures ne peuvent pas être certifiées.</li>
                            <li>Pour un particulier ou une entreprise, vous pouvez ajouter une <strong>prise en charge assurance</strong> dès la création.</li>
                            <li>Enregistrez : la fiche client s'ouvre.</li>
                        </ol>
                        <div class="guide-note guide-note-info">
                            <strong>Création rapide :</strong> depuis une visite, un devis ou une facture, le bouton <strong>+ Nouveau client</strong>
                            ouvre un formulaire court, avec les mêmes champs obligatoires, sans quitter votre saisie.
                        </div>

                        <h4>Utiliser la fiche client</h4>
                        <ul>
                            <li><strong>Coordonnées et identification fiscale :</strong> téléphone, e-mail, ville, adresse, NIU, RCCM, TVA et personne de contact.</li>
                            <li><strong>Onglets :</strong> <em>Visites</em>, <em>Factures</em>, <em>Agents</em> (employés de l'entreprise), <em>Sites</em> (lieux de prélèvement) et <em>Contrats</em> d'assurance.</li>
                            <li><strong>Actions :</strong> <em>Modifier</em> la fiche ou <em>+ Nouvelle visite</em> préremplie avec ce client.</li>
                            <li>Si votre rôle voit les montants, le <strong>solde dû</strong> du client s'affiche en haut de la fiche.</li>
                        </ul>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/04-fiche-client.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/04-fiche-client.png') }}" alt="Fiche client avec coordonnées, identification fiscale et onglets" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Fiche client.</strong> Toutes les informations du client, ses visites, ses factures, ses agents, ses sites et ses contrats au même endroit.</figcaption>
                        </figure>
                    </section>

                    {{-- 3. Assureurs --}}
                    <section id="assureurs" class="guide-card">
                        <h3><span class="guide-num">3</span> Assureurs &amp; prises en charge</h3>
                        <p>
                            Les assureurs sont des clients de type <strong>Assureur</strong>. Les contrats d'assurance relient un patient
                            (ou un employé d'entreprise) à un assureur, avec un <strong>taux de couverture</strong> en pourcentage.
                        </p>
                        <ul>
                            <li><strong>Ajouter un assuré :</strong> depuis la fiche de l'assureur, choisissez un client existant ou créez un particulier, puis indiquez le taux de couverture et l'état actif du contrat.</li>
                            <li><strong>Modifier ou détacher un assuré :</strong> ajustez le taux ou l'état, ou supprimez le contrat.</li>
                            <li><strong>Remise négociée :</strong> taux global appliqué aux factures périodiques de l'assureur. Une remise supérieure à 0 doit être d'au moins 10 %.</li>
                            <li><strong>Repère :</strong> la <em>remise négociée</em> est une remise commerciale ; elle ne remplace pas la <em>remise de prise en charge</em> calculée ligne par ligne sur les factures.</li>
                        </ul>
                        <div class="guide-note guide-note-info">
                            <strong>Bon à savoir :</strong> un patient peut être rattaché à un contrat d'assurance actif. Lors d'une visite ou d'une facture,
                            sélectionnez le contrat pour que le système calcule automatiquement la <strong>part assurance</strong> et le <strong>ticket patient</strong>.
                        </div>
                    </section>

                    {{-- 4. Visites --}}
                    <section id="visites" class="guide-card">
                        <h3><span class="guide-num">4</span> Visites et prestations</h3>
                        <p>
                            Le menu <strong>Visites</strong> liste toutes les prestations de services : examens réalisés au laboratoire
                            ou sur site, en individuel ou en prestation groupée pour une entreprise.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/05-visites.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/05-visites.png') }}" alt="Liste des visites avec filtres, statuts et bouton Facturer" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Liste des visites.</strong> Filtrez par recherche, statut, facturation ou période. La mention <em>Facturée</em> affiche le numéro de facture ; <em>À facturer</em> propose le bouton vert <strong>Facturer</strong>.</figcaption>
                        </figure>
                        <ul>
                            <li><strong>Statuts :</strong> <span class="guide-badge">Planifiée</span>, <span class="guide-badge">Réalisée</span>, <em>Annulée</em>, <em>Absent</em>.</li>
                            <li><strong>Calendrier :</strong> affiche les visites par mois.</li>
                            <li><strong>Facturer :</strong> sur une visite réalisée non facturée, génère sa <strong>facture de visite</strong> individuelle.</li>
                        </ul>

                        <h4>Créer une visite</h4>
                        <ol class="guide-steps">
                            <li><strong>Patient :</strong> sélectionnez le client (ou <strong>+ Nouveau client</strong>), le <strong>contrat d'assurance</strong> éventuel, les <strong>employés</strong> concernés pour une entreprise ou un <strong>patient hors liste</strong>.</li>
                            <li><strong>Examens :</strong> ajoutez les lignes depuis le catalogue ou en libellé libre, avec quantité, prix et remise. Cochez <strong>Contrôle alimentaire</strong> pour saisir produit, lot, origine, date de prélèvement, type de contrôle et résultats.</li>
                            <li><strong>Valider :</strong> indiquez la date, le statut, l'objet, une remise globale éventuelle et les notes.</li>
                            <li><strong>Encaisser tout de suite :</strong> saisissez le <strong>montant reçu</strong>, choisissez le moyen de paiement (Espèces, Mobile Money, Carte bancaire, Virement, Chèque) et cochez <strong>Imprimer la facture</strong> si besoin.</li>
                            <li>Cliquez sur <strong>Enregistrer et encaisser</strong> (visite réalisée) ou <strong>Enregistrer la visite</strong>.</li>
                        </ol>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/22-nouvelle-visite.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/22-nouvelle-visite.png') }}" alt="Formulaire de création d'une nouvelle visite" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Nouvelle visite.</strong> Un formulaire unique en trois temps : patient, examens, validation et encaissement.</figcaption>
                        </figure>

                        <h4>Fiche visite</h4>
                        <p>
                            La fiche récapitule les informations, les montants (sous-total, total, part assurance, ticket modérateur,
                            reçu patient) et les prestations. Selon l'état de la visite, elle propose <strong>Modifier</strong>,
                            <strong>Facturer</strong>, <strong>Imprimer</strong> ou <strong>Inclure dans une facture périodique</strong>.
                            Une visite déjà facturée ne peut plus être modifiée ni supprimée.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/06-fiche-visite.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/06-fiche-visite.png') }}" alt="Fiche détaillée d'une visite avec montants et prestations" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Fiche visite.</strong> Montants calculés automatiquement selon le contrat d'assurance et accès direct à la facture de visite ou à la facture périodique.</figcaption>
                        </figure>
                    </section>

                    {{-- 5. Factures --}}
                    <section id="factures" class="guide-card">
                        <h3><span class="guide-num">5</span> Factures</h3>
                        <p>
                            Le menu <strong>Factures</strong> centralise tous les documents de facturation. Les onglets filtrent
                            rapidement les factures <strong>En retard</strong>, <strong>Assureurs / entreprises</strong>,
                            <strong>Certifiées SFEC</strong> et <strong>Contrôle alimentaire</strong>.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/07-factures.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/07-factures.png') }}" alt="Liste des factures avec onglets, filtres et indicateurs" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Liste des factures.</strong> Recherche par numéro, bon ou client, filtres de statut et de dates, et raccourcis <strong>+ Nouvelle facture</strong>, <strong>À facturer</strong>, <strong>Relevé des prestations</strong> et <strong>Export Sage</strong>.</figcaption>
                        </figure>

                        <h4>Les différents documents</h4>
                        <div class="guide-table-wrap">
                            <table class="guide-table">
                                <thead>
                                    <tr><th>Document</th><th>Rôle</th><th>Quand l'utiliser</th></tr>
                                </thead>
                                <tbody>
                                    <tr><td><strong>Facture de visite</strong></td><td>Ticket remis au patient. La remise de prise en charge porte la part assureur ; le net correspond à la part patient.</td><td>Générée depuis une visite réalisée (« Facturer »).</td></tr>
                                    <tr><td><strong>Facture périodique</strong></td><td>Regroupe plusieurs factures de visite pour un destinataire (assureur, entreprise, particulier) sur une période libre.</td><td>Écran <strong>À facturer</strong> ou depuis une visite / un lot.</td></tr>
                                    <tr><td><strong>Relevé des prestations</strong></td><td>Liste des prestations de services d'une période, facturées ou non, avec leurs factures ; permet de générer la facture définitive des seules prestations non facturées.</td><td>Pour revoir une période ou générer la facture assureur (voir § 6).</td></tr>
                                    <tr><td><strong>Facture manuelle</strong></td><td>Vente directe sans visite : client de passage, produit, prestation, contrôle alimentaire ou conversion d'un devis.</td><td>Bouton <strong>+ Nouvelle facture</strong>.</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <h4>Créer une facture manuelle</h4>
                        <ol class="guide-steps">
                            <li>Cliquez sur <strong>+ Nouvelle facture</strong>.</li>
                            <li>Choisissez un client existant ou saisissez un <strong>client de passage</strong>.</li>
                            <li>Renseignez l'agent éventuel, le <strong>type de destinataire SFEC</strong> (Entreprise, Particulier, Gouvernement, Étranger), la date, l'échéance, la devise et le statut de paiement.</li>
                            <li>Choisissez le <strong>type de facture</strong> : Standard ou Contrôle alimentaire. Ajoutez l'objet, la nature des échantillons et le site si nécessaire.</li>
                            <li>Ajoutez les <strong>lignes</strong> (service, description, type, quantité, prix, remise), puis la remise globale, la TVA et les notes.</li>
                            <li>Enregistrez : la fiche facture s'ouvre.</li>
                        </ol>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/09-nouvelle-facture.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/09-nouvelle-facture.png') }}" alt="Formulaire de création d'une nouvelle facture" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Nouvelle facture.</strong> Renseignez le client, les dates, les lignes et les remises ; les totaux se calculent automatiquement.</figcaption>
                        </figure>

                        <h4>Fiche facture</h4>
                        <ul>
                            <li><strong>En-tête :</strong> numéro, statut et badge de paiement, mention <strong>✓ Certifiée SFEC</strong> le cas échéant, boutons <strong>Imprimer</strong> et <strong>Modifier</strong> (brouillon non périodique).</li>
                            <li><strong>Montants :</strong> total TTC, déjà payé, reste à payer. Les montants ne s'affichent que si votre rôle y est autorisé.</li>
                            <li><strong>Actions :</strong> changer le statut (<em>Marquer comme envoyée</em>, <em>Repasser en brouillon</em>, <em>Annuler</em>), mettre à jour le statut de paiement, <strong>Certifier SFEC</strong> et <strong>Supprimer</strong> (brouillon ou annulée).</li>
                            <li><strong>Paiements :</strong> section dédiée pour encaisser la part patient ou assurance (voir § 9).</li>
                            <li><strong>Cycle de vie :</strong> Brouillon → Envoyée → Payée en partie → Payée. Le statut <em>Payée en partie</em> et <em>Payée</em> est mis à jour automatiquement selon les paiements enregistrés.</li>
                        </ul>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/08-fiche-facture.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/08-fiche-facture.png') }}" alt="Fiche facture avec statut, montants, lignes et historique" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Fiche facture.</strong> Détail complet des lignes, remises de prise en charge, paiements et certifications SFEC.</figcaption>
                        </figure>
                    </section>

                    {{-- 6. Factures périodiques --}}
                    <section id="periodiques" class="guide-card">
                        <h3><span class="guide-num">6</span> Factures périodiques</h3>
                        <p>
                            L'écran <strong>À facturer</strong> (menu Facturation) montre ce qui reste à regrouper par destinataire
                            sur une période : assureurs (part assurance) et entreprises non assurées (montant dû).
                        </p>
                        <ol class="guide-steps">
                            <li>Ouvrez <strong>Factures → À facturer</strong> et choisissez le mois ou la période.</li>
                            <li>Si des visites réalisées n'ont pas encore de facture de visite, le bandeau vous le signale : facturez-les d'abord.</li>
                            <li>Sur la ligne du destinataire, cliquez sur <strong>Préparer la facture</strong>.</li>
                            <li>Vérifiez le destinataire et la période (Du / Au, ou un raccourci comme <em>Ce mois</em>), cochez les factures de visite à inclure, ajustez la remise éventuelle et les informations de mission.</li>
                            <li>Pour ne facturer qu'une partie des visites, choisissez des entreprises, des assurés ou des employés dans les filtres. Seules les visites <strong>affichées et cochées</strong> sont facturées.</li>
                            <li>Choisissez le regroupement : une seule facture, ou une par entreprise ou par assuré. Toutes restent adressées au même destinataire.</li>
                            <li>Validez : la facture périodique est créée en brouillon, numérotée et imprimable.</li>
                        </ol>
                        <p>
                            <strong>Relevé des prestations</strong> (menu Facturation, ou bouton « Relevé des prestations » d'une fiche client) : présente les prestations d'un destinataire,
                            <strong>déjà facturées ou à facturer</strong>, par entreprise, assuré ou employé et période. La colonne <strong>Facture</strong> distingue les prestations
                            déjà <strong>certifiées SFEC</strong> (badge vert) de celles <strong>à certifier</strong> (badge ambre) et des <em>non facturées</em> ; le clic sur un numéro
                            ouvre la fiche de la facture concernée. Quand des prestations restent à facturer, le bouton <strong>Générer la facture</strong> facture uniquement
                            celles-ci : il crée la facture périodique numérotée (une prestation sans facture individuelle en reçoit une au passage) et ouvre sa fiche,
                            d'où vous la certifiez auprès du SFEC avant impression. Les prestations déjà facturées ne sont jamais reprises ; quand tout est déjà facturé,
                            le bouton n'est plus proposé et le relevé s'imprime avec les numéros de factures existants.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/27-releve.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/27-releve.png') }}" alt="Écran Relevé des prestations avec filtres et prestations de services" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Relevé des prestations.</strong> Choisissez le destinataire, la période et les personnes, puis générez la facture des seules prestations non facturées et certifiez-la depuis sa fiche. La mention <em>Non facturée</em> signale les prestations restant à facturer.</figcaption>
                        </figure>
                        <div class="guide-note guide-note-warn">
                            <strong>Règles à respecter :</strong> une facture de visite ne peut être incluse que dans <strong>une seule facture périodique active</strong>.
                            Les factures périodiques ne se modifient pas manuellement : supprimez-les ou annulez-les pour libérer les factures de visite.
                        </div>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/10-a-facturer.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/10-a-facturer.png') }}" alt="Écran À facturer listant les destinataires et montants à regrouper" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Écran À facturer.</strong> Les destinataires sont regroupés par assureur et par entreprise non assurée, avec le nombre de visites et le montant à facturer.</figcaption>
                        </figure>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/24-facture-periodique.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/24-facture-periodique.png') }}" alt="Assistant de préparation d'une facture périodique" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Préparer une facture périodique.</strong> Choisissez la période, filtrez par entreprise ou par assuré, cochez les factures de visite et générez la facture.</figcaption>
                        </figure>
                    </section>

                    {{-- 7. Comprendre la facturation SFEC --}}
                    @include('guide._sfec')

                    {{-- 8. SFEC --}}
                    <section id="sfec" class="guide-card">
                        <h3><span class="guide-num">8</span> Certifier une facture</h3>
                        <p>
                            La certification envoie la facture au système officiel, qui renvoie le numéro de certification, la date, les signatures
                            et le QR code. L'application les ajoute à la facture imprimée. Pour savoir pourquoi c'est obligatoire, lisez
                            <a class="link" href="#comprendre-sfec">Comprendre la facturation SFEC</a>.
                        </p>
                        <h4>Certifier une facture</h4>
                        <ol class="guide-steps">
                            <li>Ouvrez la fiche facture : elle ne doit être ni <em>brouillon</em>, ni <em>annulée</em>, ni déjà certifiée.</li>
                            <li>Vérifiez le destinataire. Une entreprise ou un assureur doit avoir un <strong>NIU</strong>, un <strong>téléphone</strong> et un <strong>e-mail</strong> valides. S'il en manque un, l'application le dit et propose de <strong>compléter la fiche client</strong>.</li>
                            <li>Cliquez sur <strong>Certifier SFEC</strong> puis confirmez. En l'absence de paiement, la facture est certifiée avec son net à payer.</li>
                            <li>Une fois certifiée, la facture ne peut plus être modifiée ni changer de statut.</li>
                        </ol>
                        <div class="guide-note guide-note-warn">
                            <strong>Relisez avant de confirmer :</strong> une facture certifiée ne peut plus être corrigée dans l'application.
                        </div>
                        <h4>Cas particuliers à connaître</h4>
                        <ul>
                            <li><strong>Facture de visite d'un patient assuré :</strong> certifiable ; elle porte la part patient. La facture périodique de l'assureur est certifiable également et porte la part assureur.</li>
                            <li><strong>Facture de visite d'un client rattaché à une entreprise sans assurance :</strong> la certification se fait uniquement sur la <strong>facture périodique</strong> de l'entreprise.</li>
                            <li><strong>Facture périodique d'un particulier non assuré :</strong> non certifiable ; les factures de visite ont déjà été certifiées directement.</li>
                            <li><strong>Numéro déjà utilisé :</strong> si la plateforme signale qu'un numéro existe déjà avec un contenu différent, la certification est refusée et un message explicite s'affiche : vérifiez la facture avant de réessayer.</li>
                        </ul>
                        <div class="guide-note guide-note-info">
                            <strong>Environnement SFEC :</strong> le mode <em>production</em> ou <em>sandbox</em> (essai, sans valeur fiscale) et les clés API se règlent dans
                            <strong>Paramètres du centre</strong>. En cas de doute, demandez à votre administrateur.
                        </div>
                    </section>

                    {{-- 9. Encaissements --}}
                    <section id="encaissements" class="guide-card">
                        <h3><span class="guide-num">9</span> Encaissements &amp; caisse</h3>
                        <h4>Enregistrer un paiement sur une facture</h4>
                        <ol class="guide-steps">
                            <li>Dans la fiche facture, cliquez sur <strong>+ Enregistrer un paiement</strong>.</li>
                            <li>Saisissez le <strong>montant</strong>, la <strong>date</strong>, le <strong>moyen</strong> (Espèces, Virement, Mobile Money, Chèque, Carte bancaire) et le <strong>payeur</strong> (Patient ou Assurance selon le solde restant).</li>
                            <li>Ajoutez une <strong>référence</strong> et une note si utile, puis <strong>Enregistrer</strong>.</li>
                            <li>Le montant est plafonné au reste dû du payeur (part patient ou part assurance). Le statut de la facture est recalculé automatiquement.</li>
                        </ol>
                        <p>Un paiement saisi par erreur peut être supprimé depuis la fiche : le statut et le reste à payer sont recalculés.</p>

                        <h4>Suivi des encaissements</h4>
                        <p>
                            Le menu <strong>Encaissements</strong> donne une vue financière : total encaissé, part assurance, part patient,
                            montant moyen, évolution mensuelle, répartition par moyen de paiement, détail des paiements et liste des
                            <strong>factures non soldées</strong> (y compris sans aucun paiement). Filtrez par période, moyen, payeur,
                            client ou statut de facture.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/11-encaissements.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/11-encaissements.png') }}" alt="Écran Encaissements avec indicateurs, filtres et tableaux" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Encaissements.</strong> Indicateurs, graphique d'évolution et répartition par moyen ; le tableau des impayés aide à relancer les clients.</figcaption>
                        </figure>

                        <h4>Caisse du jour</h4>
                        <p>
                            <strong>Caisse du jour</strong> totalise les encaissements d'une journée par mode de paiement et par payeur
                            (patients / assurances). Choisissez une date, consultez le détail, puis <strong>Imprimer la clôture</strong>
                            pour éditer le récapitulatif avec les signatures « Caisse remise par » et « Reçue et vérifiée par ».
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/12-caisse-du-jour.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/12-caisse-du-jour.png') }}" alt="Écran Caisse du jour avec totaux et détail des encaissements" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Caisse du jour.</strong> Total encaissé, détail par mode et par payeur, et bouton d'impression de la clôture.</figcaption>
                        </figure>
                    </section>

                    {{-- 10. Devis --}}
                    <section id="devis" class="guide-card">
                        <h3><span class="guide-num">10</span> Devis</h3>
                        <p>
                            Le module <strong>Devis</strong> prépare un chiffrage avant facture. Il ne gère ni paiement ni certification SFEC.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/13-devis.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/13-devis.png') }}" alt="Liste des devis avec indicateurs et filtres par statut" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Liste des devis.</strong> Indicateurs par statut, filtres et alertes d'expiration ; actions Voir, Modifier, Convertir et Imprimer.</figcaption>
                        </figure>
                        <h4>Créer un devis</h4>
                        <ol class="guide-steps">
                            <li>Cliquez sur <strong>+ Nouveau devis</strong>.</li>
                            <li>Choisissez le client ou un client de passage, l'agent, la date et la date de validité, la devise.</li>
                            <li>Ajoutez les lignes (description, type, quantité, prix, remise), la remise globale, la TVA et les notes.</li>
                            <li>Enregistrez : le devis est créé au statut <strong>Brouillon</strong> avec un numéro <strong>D-4M-AAAA-NNNNNN</strong>.</li>
                        </ol>
                        <h4>Faire évoluer le devis</h4>
                        <ul>
                            <li>Statuts : <strong>Brouillon → Envoyé → Accepté → Converti</strong>, ou <strong>Refusé</strong>. Le brouillon seul est modifiable et supprimable.</li>
                            <li><strong>Convertir en facture :</strong> possible depuis un devis <em>Envoyé</em> ou <em>Accepté</em>. Une facture brouillon est créée et liée au devis, qui passe en <em>Converti</em>.</li>
                        </ul>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/23-fiche-devis.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/23-fiche-devis.png') }}" alt="Fiche devis avec ligne, statut et actions" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Fiche devis.</strong> Changez le statut, imprimez le devis ou convertissez-le en facture en un clic.</figcaption>
                        </figure>
                    </section>

                    {{-- 11. Laboratoire --}}
                    <section id="laboratoire" class="guide-card">
                        <h3><span class="guide-num">11</span> Catalogue &amp; réactifs</h3>
                        <h4>Catalogue d'examens</h4>
                        <p>
                            Le <strong>Catalogue d'examens</strong> regroupe les prestations par catégories, avec deux familles :
                            <strong>Analyses médicales</strong> et <strong>Contrôle alimentaire</strong>. Recherchez par nom ou catégorie,
                            dépliez une catégorie, puis cliquez sur <strong>Modifier</strong> pour ajuster prix, code, code SFEC, description
                            ou statut actif. Seuls les examens actifs sont proposés dans les formulaires.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/14-catalogue-examens.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/14-catalogue-examens.png') }}" alt="Catalogue d'examens avec catégories et badges" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Catalogue d'examens.</strong> Onglets par groupe, catégories repliables et bouton <strong>+ Nouvel examen</strong>.</figcaption>
                        </figure>
                        <h4>Stock &amp; réactifs</h4>
                        <p>
                            Le menu <strong>Stock &amp; réactifs</strong> suit les quantités, les seuils minimum et les statuts.
                            Un réactif est <span class="guide-badge">Stock bas</span> dès que sa quantité est inférieure ou égale au seuil minimum.
                            Il déclenche alors le bandeau d'alerte et le badge de la cloche. Utilisez <strong>Stock bas uniquement</strong>
                            pour isoler les produits à réapprovisionner, puis modifiez la fiche pour mettre à jour la quantité.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/15-stock-reactifs.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/15-stock-reactifs.png') }}" alt="Écran Stock et réactifs avec alerte de stock bas" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Stock &amp; réactifs.</strong> Bandeau d'alerte, filtre « Stock bas uniquement » et actions Modifier / Supprimer.</figcaption>
                        </figure>
                    </section>

                    {{-- 12. Comptabilité --}}
                    <section id="comptabilite" class="guide-card">
                        <h3><span class="guide-num">12</span> Comptabilité</h3>
                        <h4>Balance clients</h4>
                        <p>
                            Choisissez un client et une période (Du / Au) pour obtenir le solde reporté, les mouvements du compte
                            (débit = facture émise, crédit = encaissement, solde progressif) et le solde final. Le bouton
                            <strong>Imprimer / PDF</strong> produit le relevé. Sans client sélectionné, la page affiche les soldes par client.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/16-balance-clients.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/16-balance-clients.png') }}" alt="Écran Balance client avec filtres et relevé" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Balance client.</strong> Filtrez par client et par période ; consultez les mouvements et imprimez le relevé.</figcaption>
                        </figure>
                        <h4>Exports Sage</h4>
                        <p>
                            Deux journaux CSV prêts pour l'assistant d'import Sage (Ciel / EBP acceptent aussi le format) :
                            le <strong>Journal des ventes (VT)</strong> (une facture = écritures Débit/Crédit) et le
                            <strong>Journal des encaissements (BQ / Recettes)</strong>. Choisissez les dates, le statut et le client,
                            puis cliquez sur <strong>Télécharger le CSV</strong>. Les comptes utilisés (411, 701, 44571, 571, 512…) se
                            paramètrent dans <strong>Paramètres → Codes comptables</strong>.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/17-exports-sage.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/17-exports-sage.png') }}" alt="Écran Exports Sage avec journaux des ventes et des encaissements" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Exports Sage.</strong> Deux journaux au format CSV : ventes et encaissements, filtrables par période.</figcaption>
                        </figure>
                        <h4>Imports Excel</h4>
                        <p>
                            Pour intégrer des données en masse (clients, factures, paiements…), téléchargez le <strong>modèle .xlsx</strong>
                            correspondant, remplissez-le en suivant la ligne d'exemple, puis déposez le fichier ou cliquez sur
                            <strong>Importer</strong>. Les lignes en erreur sont signalées ligne par ligne sans bloquer les autres.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/18-imports-excel.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/18-imports-excel.png') }}" alt="Écran Imports Excel avec modèles et dépôt de fichiers" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Imports Excel.</strong> Téléchargez un modèle, remplissez-le, puis importez le fichier ; les erreurs sont détaillées par ligne.</figcaption>
                        </figure>
                    </section>

                    {{-- 13. Administration --}}
                    <section id="administration" class="guide-card">
                        <h3><span class="guide-num">13</span> Administration</h3>
                        <div class="guide-note guide-note-info">
                            Cette rubrique n'est visible que par les rôles disposant des permissions correspondantes
                            (généralement l'<strong>Administrateur / Directeur général</strong>).
                        </div>
                        <h4>Paramètres du centre</h4>
                        <p>
                            Renseignez l'identité du laboratoire (nom, adresse, téléphone, e-mail), les identifiants fiscaux
                            (NIU, NIF, RC, Patente, CNSS), les informations bancaires, la configuration <strong>SFEC</strong>
                            (environnement production ou sandbox, clés API) et les <strong>codes comptables</strong> utilisés
                            dans les exports Sage. Ces informations alimentent les documents imprimés et la certification.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/19-parametres.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/19-parametres.png') }}" alt="Écran Paramètres du centre" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Paramètres du centre.</strong> Informations du laboratoire, coordonnées bancaires, configuration SFEC et codes comptables.</figcaption>
                        </figure>
                        <h4>Apparence et menu</h4>
                        <p>
                            Depuis <strong>Paramètres du centre</strong>, cliquez sur <strong>Personnaliser</strong> pour changer le logo
                            et le nom affichés, puis renommer, réordonner, masquer ou ajouter des entrées du menu. Le menu est commun à
                            tous les utilisateurs, mais chacun ne voit que les pages autorisées par son rôle : ajouter une page au menu
                            ne donne pas accès à cette page. <strong>Rétablir le menu d'origine</strong> annule toutes les
                            personnalisations du menu. Ce guide utilise les noms d'origine.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/25-apparence.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/25-apparence.png') }}" alt="Écran Apparence et menu" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Apparence et menu.</strong> Changez le logo et le nom, puis organisez le menu. Pensez à enregistrer chaque partie.</figcaption>
                        </figure>
                        <h4>Champs des clients</h4>
                        <p>
                            Depuis <strong>Paramètres du centre</strong>, cliquez sur <strong>Régler</strong> pour choisir les champs
                            obligatoires des particuliers, des entreprises et des assureurs. La mention <strong>SFEC</strong> signale les
                            informations exigées pour certifier une facture. Si vous rendez l'une d'elles facultative, le client peut être
                            enregistré, mais il porte la mention <strong>« Incomplet pour la facturation SFEC »</strong> et ses factures ne sont pas
                            certifiables tant que sa fiche n'est pas complétée. Un filtre de la liste des clients permet de les retrouver.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/26-champs-clients.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/26-champs-clients.png') }}" alt="Écran Champs des clients avec cases à cocher par type" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Champs des clients.</strong> Une case cochée rend le champ obligatoire ; <em>Appliquer les exigences SFEC</em> coche tout ce qui est nécessaire pour certifier.</figcaption>
                        </figure>
                        <h4>Modèles de factures</h4>
                        <p>
                            Depuis <strong>Paramètres du centre</strong>, cliquez sur <strong>Modifier</strong> pour adapter les factures
                            imprimées. Choisissez d'abord le <strong>type de facture</strong> : chaque type a son propre modèle. Vous pouvez
                            monter, descendre, supprimer ou remettre des blocs (par exemple la <em>Situation du ticket modérateur</em>),
                            ajouter des textes libres, masquer des colonnes et renommer les désignations. Un champ laissé vide garde le
                            texte d'origine. L'aperçu suit vos changements ; ils ne s'appliquent aux factures qu'après
                            <strong>Enregistrer le modèle</strong>. <strong>Rétablir le modèle d'origine</strong> annule les réglages du type affiché.
                        </p>
                        <div class="guide-note guide-note-info">
                            Un modèle ne change jamais les montants. Les blocs marqués <strong>Obligatoire</strong> se déplacent mais ne se
                            suppriment pas. Une facture certifiée garde le modèle en vigueur le jour de sa certification ; les autres suivent
                            toujours le dernier modèle enregistré.
                        </div>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/28-modeles-factures.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/28-modeles-factures.png') }}" alt="Écran Modèles de factures avec les blocs et l'aperçu" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Modèles de factures.</strong> Organisez les blocs, renommez les désignations et contrôlez l'aperçu avant d'enregistrer.</figcaption>
                        </figure>
                        <h4>Utilisateurs</h4>
                        <p>
                            Créez un utilisateur, attribuez-lui un ou plusieurs rôles, modifiez ses informations ou supprimez-le
                            (hors votre propre compte). La suppression d'un utilisateur conserve ses factures et devis.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/20-utilisateurs.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/20-utilisateurs.png') }}" alt="Écran Utilisateurs" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Utilisateurs.</strong> Recherchez un utilisateur, vérifiez son rôle et cliquez sur Modifier ou Supprimer.</figcaption>
                        </figure>
                        <h4>Rôles &amp; permissions</h4>
                        <p>
                            Trois rôles sont fournis par défaut : <strong>Administrateur / Directeur général</strong> (accès total),
                            <strong>Comptable</strong> (facturation, paiements, comptabilité, consultation clients/visites/devis, assureurs)
                            et <strong>Secrétaire</strong> (clients, visites, devis, consultation des factures, sans les montants ni les paiements).
                            Vous pouvez créer des rôles personnalisés en cochant les rubriques et actions autorisées. La permission
                            <em>« Voir le chiffre d'affaires et les montants »</em> contrôle l'affichage des montants.
                        </p>
                        <figure class="guide-figure">
                            <a href="{{ asset('img/guide/21-roles.png') }}" target="_blank" rel="noopener">
                                <img src="{{ asset('img/guide/21-roles.png') }}" alt="Écran Rôles et permissions" width="1440" height="960" loading="lazy">
                            </a>
                            <figcaption><strong>Rôles &amp; permissions.</strong> Visualisez les accès par rôle et créez des profils adaptés à votre organisation.</figcaption>
                        </figure>
                        <h4>Mon profil</h4>
                        <p>
                            Depuis le menu utilisateur en bas du menu latéral, accédez à <strong>Mon profil</strong> pour modifier
                            votre nom, votre e-mail, changer votre mot de passe ou, si nécessaire, supprimer votre compte (confirmation
                            par mot de passe demandée).
                        </p>
                    </section>

                    {{-- 14. Aide-mémoire --}}
                    <section id="memo" class="guide-card">
                        <h3><span class="guide-num">14</span> Aide-mémoire</h3>
                        <h4>Statuts et libellés</h4>
                        <div class="guide-table-wrap">
                            <table class="guide-table">
                                <thead>
                                    <tr><th>Élément</th><th>Valeurs possibles</th></tr>
                                </thead>
                                <tbody>
                                    <tr><td><strong>Facture</strong></td><td>Brouillon · Envoyée · Payée en partie · Payée · Annulée</td></tr>
                                    <tr><td><strong>Paiement de facture</strong></td><td>À crédit · Acompte · Payée</td></tr>
                                    <tr><td><strong>Devis</strong></td><td>Brouillon · Envoyé · Accepté · Refusé · Converti</td></tr>
                                    <tr><td><strong>Visite</strong></td><td>Planifiée · Réalisée · Annulée · Absent</td></tr>
                                    <tr><td><strong>Contrôle alimentaire</strong></td><td>Type : Routine · Surveillance · Plainte · Certification — Résultat : En attente · Conforme · Non conforme</td></tr>
                                    <tr><td><strong>Moyens de paiement</strong></td><td>Espèces · Virement · Mobile Money · Chèque · Carte bancaire</td></tr>
                                    <tr><td><strong>Payeur</strong></td><td>Patient · Assurance</td></tr>
                                    <tr><td><strong>Destinataire SFEC</strong></td><td>Entreprise (business) · Particulier (individual) · Gouvernement (government) · Étranger (foreign)</td></tr>
                                    <tr><td><strong>Devise</strong></td><td>XAF (FCFA) · USD</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <h4>Numérotation automatique</h4>
                        <div class="guide-table-wrap">
                            <table class="guide-table">
                                <thead>
                                    <tr><th>Document</th><th>Format</th></tr>
                                </thead>
                                <tbody>
                                    <tr><td><strong>Facture</strong></td><td><code>F-4M-AAAA-NNNNNN-HHMM-XXXX</code> (les anciens numéros restent valides)</td></tr>
                                    <tr><td><strong>Devis</strong></td><td><code>D-4M-AAAA-NNNNNN</code></td></tr>
                                    <tr><td><strong>Facture périodique</strong></td><td>Même série de numéros uniques que les factures</td></tr>
                                    <tr><td><strong>Contrat d'assurance</strong></td><td><code>CTR-AAAA-NNNN</code></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <h4>Réflexes utiles</h4>
                        <div class="guide-grid-2">
                            <div class="guide-mini">
                                <h5>Avant de facturer</h5>
                                <p>Vérifiez le contrat d'assurance, le NIU du destinataire et les coordonnées de l'entreprise. Contrôlez la remise et les lignes.</p>
                            </div>
                            <div class="guide-mini">
                                <h5>Avant d'encaisser</h5>
                                <p>Choisissez le bon payeur (Patient ou Assurance) : le montant est plafonné au reste dû de ce payeur.</p>
                            </div>
                            <div class="guide-mini">
                                <h5>Avant de certifier SFEC</h5>
                                <p>La facture doit être envoyée (pas brouillon) et non annulée. Relisez-la : après certification, elle est figée.</p>
                            </div>
                            <div class="guide-mini">
                                <h5>En fin de journée</h5>
                                <p>Consultez la Caisse du jour et imprimez la clôture. En fin de période, contrôlez les impayés et préparez les factures périodiques.</p>
                            </div>
                        </div>
                        <div class="guide-note guide-note-info" style="margin-top: 1rem;">
                            <strong>Besoin d'aide ?</strong> Ce guide reste accessible à tout moment dans le menu <strong>Aide → Guide d'utilisation</strong>.
                            Pour une question d'accès ou de paramétrage, contactez votre administrateur.
                        </div>
                    </section>
                    </div>
                    @include('guide._book')
                </div>
            </div>

            <div class="guide-signature guide-signature-end">
                <x-site-signature />
            </div>
        </div>
    </div>
</x-app-layout>
