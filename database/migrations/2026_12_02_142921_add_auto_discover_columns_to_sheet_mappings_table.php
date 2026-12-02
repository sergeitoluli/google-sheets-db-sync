<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sheet_mappings', function (Blueprint $table) {
            $table->boolean('auto_discover_columns')->default(true)->after('unique_by_column');
        });
    }

    public function down(): void
    {
        Schema::table('sheet_mappings', function (Blueprint $table) {
            $table->dropColumn('auto_discover_columns');
        });
    }
};
