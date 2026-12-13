<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_records', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 32);
            $table->string('name', 150);
            $table->string('code', 96)->nullable()->unique();
            $table->unsignedInteger('price')->nullable();
            $table->json('details');
            $table->timestamps();
            $table->index(['kind', 'name']);
        });

        Schema::create('inventory_links', function (Blueprint $table): void {
            $table->foreignId('owner_id')->constrained('inventory_records')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('inventory_records')->restrictOnDelete();
            $table->string('role', 32);
            $table->unsignedInteger('quantity')->nullable();
            $table->primary(['owner_id', 'role', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_links');
        Schema::dropIfExists('inventory_records');
    }
};
