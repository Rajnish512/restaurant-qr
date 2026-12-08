<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $category
 * @property string $description
 * @property int $price
 * @property string|null $image
 * @property string|null $tag
 * @property bool $sold_out
 * @property int $sort_order
 */
class MenuItem extends Model
{
    protected $fillable = ['slug', 'name', 'category', 'description', 'price', 'image', 'tag', 'sold_out', 'sort_order'];

    protected function casts(): array
    {
        return ['price' => 'integer', 'sold_out' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * Menu order: by category as listed in config/restaurant.php, then by position.
     *
     * @param  Builder<MenuItem>  $query
     */
    public function scopeInMenuOrder(Builder $query): void
    {
        $categories = array_keys(config('restaurant.categories', []));

        if ($categories !== []) {
            $bindings = [];
            foreach ($categories as $position => $category) {
                array_push($bindings, $category, $position);
            }
            $bindings[] = count($categories);

            $query->orderByRaw('CASE category '.str_repeat('WHEN ? THEN ? ', count($categories)).'ELSE ? END', $bindings);
        }

        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The fields guests see. `id` is the stable slug so saved carts keep working.
     *
     * @return array<string, mixed>
     */
    public function toGuestArray(): array
    {
        return [
            'id' => $this->slug,
            'name' => $this->name,
            'category' => $this->category,
            'description' => $this->description,
            'price' => $this->price,
            'image' => $this->image,
            'tag' => $this->tag,
            'sold_out' => $this->sold_out,
        ];
    }
}
