<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $submission_id
 * @property int $dining_table_id
 * @property list<array{name: string, unit_price: int, quantity: int}> $items
 * @property int $total
 * @property string $currency
 * @property string $status
 * @property string|null $note
 */
class DineInOrder extends Model
{
    protected $fillable = ['submission_id', 'dining_table_id', 'items', 'total', 'currency', 'status', 'note'];

    protected function casts(): array
    {
        return ['items' => 'array'];
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }
}
