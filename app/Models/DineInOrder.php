<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DineInOrder extends Model
{
    protected $fillable = ['submission_id', 'dining_table_id', 'items', 'total', 'currency', 'status', 'note'];

    protected function casts(): array
    {
        return ['items' => 'array'];
    }

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }
}
