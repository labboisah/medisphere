<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kernel_bridge_entitlement_catalogs')) {
            Schema::create('kernel_bridge_entitlement_catalogs', function (Blueprint $table): void {
                $table->id();
                $table->string('product_code', 64);
                $table->unsignedInteger('catalog_revision');
                $table->string('catalog_digest', 64);
                $table->json('catalog');
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('kernel_bridge_entitlement_catalogs', ['product_code', 'catalog_revision'])) {
            Schema::table('kernel_bridge_entitlement_catalogs', function (Blueprint $table): void {
                $table->unique(['product_code', 'catalog_revision'], 'kb_ent_catalog_code_rev_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kernel_bridge_entitlement_catalogs');
    }
};
