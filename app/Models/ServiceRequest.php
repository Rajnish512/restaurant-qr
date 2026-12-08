<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A guest asking for their server ("waiter") or for the bill ("bill").
 *
 * @property int $id
 * @property int $dining_table_id
 * @property string $type
 */
class ServiceRequest extends Model
{
    public const TYPES = ['waiter', 'bill'];

    protected $fillable = ['dining_table_id', 'type', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }
}
