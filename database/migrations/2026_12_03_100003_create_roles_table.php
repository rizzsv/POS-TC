<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('name', 80);
            $table->text('description')->nullable();
            $table->boolean('is_system_role')->default(false);
            $table->timestampsTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->unique(['business_id', 'name']);
            $table->index('business_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
