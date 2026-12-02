<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->uuid('token')->unique();
        });
        Schema::create('dine_in_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('submission_id')->unique();
            $table->foreignId('dining_table_id')->constrained();
            $table->json('items');
            $table->unsignedInteger('total');
            $table->string('currency', 3);
            $table->string('status')->default('received');
            $table->string('note', 400)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dine_in_orders');
        Schema::dropIfExists('dining_tables');
    }
};
