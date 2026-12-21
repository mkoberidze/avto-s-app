<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the admin order list/dashboard, the storefront product list
 * (visible() + newest sort) and the contact message filter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('status', 'orders_status_index');
            $table->index('created_at', 'orders_created_at_index');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index(['in_feed', 'is_hidden'], 'products_in_feed_is_hidden_index');
            $table->index('first_seen_at', 'products_first_seen_at_index');
        });

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->index('handled', 'contact_messages_handled_index');
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropIndex('contact_messages_handled_index');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_first_seen_at_index');
            $table->dropIndex('products_in_feed_is_hidden_index');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_created_at_index');
            $table->dropIndex('orders_status_index');
        });
    }
};
