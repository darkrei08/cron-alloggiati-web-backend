<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ReceiptJob extends Model
{
    protected $table = 'receipt_jobs';

    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['from' => 'date:Y-m-d', 'to' => 'date:Y-m-d'];
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(StructureProfile::class, 'structure_id');
    }
}
