<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ArchiveEntry extends Model
{
    protected $table = 'archive_entries';

    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['receipt_date' => 'date:Y-m-d'];
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(StructureProfile::class, 'structure_id');
    }
}
