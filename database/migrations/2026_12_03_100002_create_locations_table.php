<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('code', 50);
            $table->string('name', 150);
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_locked')->default(false);
            $table->uuid('locked_by')->nullable();
            $table->timestampTz('locked_at')->nullable();
            $table->text('lock_reason')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->unique(['business_id', 'code']);
            $table->index('business_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
