<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sheet_column_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sheet_mapping_id')->constrained()->cascadeOnDelete();
            $table->string('sheet_column');
            $table->string('db_column');
            $table->string('column_type')->default('string');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sheet_column_mappings');
    }
};
