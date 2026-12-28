<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
}
