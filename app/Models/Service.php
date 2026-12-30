<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Service extends Model
{
    use Auditable;

    protected $fillable = [
        'category_id',
        'name',
        'code',
        'classification_code',
        'price',
        'comptant',
        'credit',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'credit' => 'decimal:2',
            'comptant' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    public function getIsAlimentaireAttribute(): bool
    {
        return (bool) ($this->category?->is_alimentaire ?? false);
    }

    /**
     * Raison pour laquelle l'examen ne peut pas être supprimé, ou null.
     * Supprimer un examen utilisé effacerait en cascade les lignes des visites
     * (visit_exams) et viderait la référence des factures et devis : on le
     * désactive à la place.
     */
    public function deletionBlocker(): ?string
    {
        $uses = array_filter([
            'visite(s)' => DB::table('visit_exams')->where('service_id', $this->id)->count(),
            'ligne(s) de facture' => DB::table('invoice_items')->where('service_id', $this->id)->count(),
            'ligne(s) de devis' => DB::table('devis_items')->where('service_id', $this->id)->count(),
        ]);

        if ($uses === []) {
            return null;
        }

        return 'utilisé dans '.collect($uses)->map(fn ($count, $label) => "{$count} {$label}")->implode(', ').' : désactivez-le plutôt';
    }
}
