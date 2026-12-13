<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_enabled')->default(true);
        });

        Schema::create('pos_records', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 40);
            $table->string('title', 150);
            $table->string('reference', 80)->nullable();
            $table->uuid('submission_token')->nullable()->unique();
            $table->string('status', 24);
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('pos_records')->restrictOnDelete();
            $table->foreignId('related_id')->nullable()->constrained('pos_records')->restrictOnDelete();
            $table->date('occurred_on');
            $table->unsignedBigInteger('amount')->default(0);
            $table->unsignedBigInteger('balance')->default(0);
            $table->json('details');
            $table->timestamps();
            $table->unique(['kind', 'reference']);
            $table->index(['kind', 'status', 'occurred_on']);
        });

        Schema::create('pos_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pos_record_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_record_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price');
            $table->unique(['pos_record_id', 'inventory_record_id']);
        });

        Schema::create('pos_postings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('submission_token')->nullable()->unique();
            $table->foreignId('pos_record_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_record_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 32);
            $table->bigInteger('value')->default(0);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
            $table->index(['pos_record_id', 'action']);
        });

        Schema::create('pos_settings', function (Blueprint $table): void {
            $table->string('key', 40)->primary();
            $table->json('value');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_settings');
        Schema::dropIfExists('pos_postings');
        Schema::dropIfExists('pos_lines');
        Schema::dropIfExists('pos_records');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_enabled');
        });
    }
};
