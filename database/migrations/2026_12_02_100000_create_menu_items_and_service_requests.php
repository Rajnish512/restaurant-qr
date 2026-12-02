<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            // Stable public ID used by guest carts. It never changes after creation.
            $table->string('slug')->unique();
            $table->string('name', 80);
            $table->string('category', 40);
            $table->string('description', 300)->default('');
            // Hundredths of the configured currency, like order totals.
            $table->unsignedInteger('price');
            $table->string('image')->nullable();
            $table->string('tag', 30)->nullable();
            $table->boolean('sold_out')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('service_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dining_table_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['resolved_at', 'dining_table_id']);
        });

        // Copy the starter menu from config/restaurant.php so existing installs keep their dishes.
        $now = now();
        foreach (array_values(config('restaurant.items', [])) as $position => $item) {
            DB::table('menu_items')->insert([
                'slug' => $item['id'],
                'name' => $item['name'],
                'category' => $item['category'],
                'description' => $item['description'] ?? '',
                'price' => $item['price'],
                'image' => $item['image'] ?? null,
                'tag' => $item['tag'] ?? null,
                'sold_out' => false,
                'sort_order' => $position,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_requests');
        Schema::dropIfExists('menu_items');
    }
};
