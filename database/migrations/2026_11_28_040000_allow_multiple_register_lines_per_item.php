<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_lines', function (Blueprint $table): void {
            $table->index('pos_record_id');
            $table->dropUnique(['pos_record_id', 'inventory_record_id']);
        });
    }

    public function down(): void
    {
        $duplicates = DB::table('pos_lines')->select('pos_record_id', 'inventory_record_id')
            ->groupBy('pos_record_id', 'inventory_record_id')->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicates) {
            throw new RuntimeException('Existing register orders contain separate lines for the same item.');
        }

        Schema::table('pos_lines', function (Blueprint $table): void {
            $table->unique(['pos_record_id', 'inventory_record_id']);
            $table->dropIndex(['pos_record_id']);
        });
    }
};
