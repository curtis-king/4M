<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Journal d'activité : consultation en lecture seule des connexions et des
 * modifications enregistrées dans audit_logs.
 */
class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'causer_id' => ['nullable', 'integer'],
            'event' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', 'string', 'max:255'],
            'entity_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $query = AuditLog::query()->with('causer');

        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        if (! empty($filters['causer_id'])) {
            $query->where('causer_id', $filters['causer_id']);
        }

        if (! empty($filters['event'])) {
            $query->where('event', $filters['event']);
        }

        if (! empty($filters['type'])) {
            $query->where('auditable_type', $filters['type']);
        }

        if (! empty($filters['entity_id'])) {
            $query->where('auditable_id', $filters['entity_id']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $builder) use ($search): void {
                $like = '%'.$search.'%';
                $builder->where('auditable_label', 'like', $like)
                    ->orWhere('causer_name', 'like', $like)
                    ->orWhere('changes', 'like', $like);
            });
        }

        $logs = $query->latest('id')->paginate(25)->withQueryString();

        $types = AuditCatalog::options();
        AuditLog::query()
            ->whereNotNull('auditable_type')
            ->distinct()
            ->pluck('auditable_type')
            ->each(function (string $type) use (&$types): void {
                $types[$type] ??= AuditCatalog::singular($type);
            });

        $events = collect(['created', 'updated', 'deleted', 'action', 'login', 'logout', 'login_failed'])
            ->merge(AuditLog::query()->distinct()->pluck('event'))
            ->filter()
            ->unique()
            ->values();

        $causers = User::query()->orderBy('name')->get(['id', 'name']);

        return view('activity.index', compact('logs', 'filters', 'types', 'events', 'causers'));
    }
}
