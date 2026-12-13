<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->bigInteger('loyalty_points')->default(0);
            $table->unsignedBigInteger('store_credit')->default(0);
        });

        Schema::create('customer_account_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('pos_record_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 32);
            $table->bigInteger('points')->default(0);
            $table->bigInteger('credit')->default(0);
            $table->string('note', 500)->nullable();
            $table->uuid('token')->nullable()->unique();
            $table->timestamp('created_at');
            $table->index(['customer_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_account_entries');
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['loyalty_points', 'store_credit']));
    }
};
