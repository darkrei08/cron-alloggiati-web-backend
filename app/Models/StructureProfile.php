<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class StructureProfile extends Model
{
    protected $table = 'structure_profiles';

    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['apartment_ids' => 'array', 'vector_search_enabled' => 'bool'];
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(ReceiptJob::class, 'structure_id');
    }
}
