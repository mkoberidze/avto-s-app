<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('promo_visit_id')->nullable()->after('promo_code')
                ->constrained('promo_code_visits')->nullOnDelete();
            $table->index('promo_code');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('promo_discount', 12, 2)->nullable();
            $table->decimal('final_total', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['promo_discount', 'final_total']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['promo_visit_id']);
            $table->dropIndex(['promo_code']);
            $table->dropColumn('promo_visit_id');
        });
    }
};
