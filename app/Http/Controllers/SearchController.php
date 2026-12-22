<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\Visit;
use App\Support\Ui;
use Illuminate\Http\Request;

/**
 * Recherche globale de la barre du haut : patients et clients, employés,
 * visites, factures et examens du catalogue, selon les droits de l'utilisateur.
 */
class SearchController extends Controller
{
    public function search(Request $request)
    {
        $q = trim((string) $request->get('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['groups' => []]);
        }

        $user = $request->user();
        $like = '%'.addcslashes($q, '%_\\').'%';
        $canViewFinancial = $user->can('view financial data');
        $groups = [];

        if ($user->can('view clients')) {
            $clients = Client::where(fn ($query) => $query->where('name', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('email', 'like', $like))
                ->orderBy('name')
                ->limit(5)
                ->get();

            $groups[] = ['label' => 'Patients & clients', 'items' => $clients->map(fn (Client $c) => [
                'title' => $c->name,
                'meta' => trim($c->display_type.' · '.$c->phone, ' ·'),
                'url' => route('clients.show', $c),
            ])->all()];

            $agents = Agent::with('client')
                ->where(fn ($query) => $query->where('name', 'like', $like)
                    ->orWhere('matricule', 'like', $like)
                    ->orWhere('phone', 'like', $like))
                ->orderBy('name')
                ->limit(5)
                ->get();

            $groups[] = ['label' => 'Employés (patients d\'entreprise)', 'items' => $agents->map(fn (Agent $a) => [
                'title' => $a->name,
                'meta' => trim(($a->client?->name ?? '').($a->matricule ? ' · '.$a->matricule : ''), ' ·'),
                'url' => $a->client ? route('clients.show', $a->client) : null,
            ])->all()];
        }

        if ($user->can('view visits')) {
            $visits = Visit::with(['client', 'agent', 'agents'])
                ->where(fn ($query) => $query->where('objet', 'like', $like)
                    ->orWhere('beneficiary_name', 'like', $like)
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like))
                    ->orWhereHas('agent', fn ($a) => $a->where('name', 'like', $like))
                    ->orWhereHas('agents', fn ($a) => $a->where('name', 'like', $like)))
                ->latest('visit_date')
                ->limit(5)
                ->get();

            $groups[] = ['label' => 'Visites', 'items' => $visits->map(fn (Visit $v) => [
                'title' => $v->visit_date->format('d/m/Y').' — '.$v->assured_name,
                'meta' => Ui::label($v->status),
                'url' => route('visits.show', $v),
            ])->all()];
        }

        if ($user->can('view invoices')) {
            $invoices = Invoice::with('client')
                ->where(fn ($query) => $query->where('number', 'like', $like)
                    ->orWhere('voucher_number', 'like', $like)
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', $like)))
                ->latest('date')
                ->limit(5)
                ->get();

            $groups[] = ['label' => 'Factures', 'items' => $invoices->map(fn (Invoice $i) => [
                'title' => $i->number.' — '.$i->recipient_name,
                'meta' => Ui::label($i->status).($canViewFinancial ? ' · '.Ui::money($i->total).' FCFA' : ''),
                'url' => route('invoices.show', $i),
            ])->all()];
        }

        if ($user->can('manage services')) {
            $services = Service::where(fn ($query) => $query->where('name', 'like', $like)->orWhere('code', 'like', $like))
                ->orderBy('name')
                ->limit(5)
                ->get();

            $groups[] = ['label' => 'Catalogue d\'examens', 'items' => $services->map(fn (Service $s) => [
                'title' => $s->name,
                'meta' => trim(($s->code ?? '').($canViewFinancial ? ' · '.Ui::money($s->price).' FCFA' : ''), ' ·'),
                'url' => route('services.edit', $s),
            ])->all()];
        }

        return response()->json([
            'groups' => array_values(array_filter($groups, fn (array $group) => $group['items'] !== [])),
        ]);
    }
}
