<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_code_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promo_code_id')->constrained()->cascadeOnDelete();
            $table->string('visitor_key_hash', 64);
            $table->timestamps();
            $table->unique(['promo_code_id', 'visitor_key_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_code_visits');
    }
};
