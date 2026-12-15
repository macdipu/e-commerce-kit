<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Product page design (D-060):
 * - products.custom_path: an optional short link, e.g. shop.com/eid-panjabi
 * - products.page_design: the owner's own blocks, CSS and hidden parts for this product's page
 * - product_redirects: old links (an old slug or short link) that still lead to the product
 * - new permission "products.design-page" for roles that can already edit products
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('custom_path', 100)->nullable()->unique()->after('slug');
            $table->json('page_design')->nullable()->after('seo_description');
        });

        Schema::create('product_redirects', function (Blueprint $table) {
            $table->id();
            // Without the leading slash: "products/old-slug" or "old-short-link".
            $table->string('path', 220)->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        // New permission "products.design-page" for roles that can already edit products.
        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereHas('permissions', fn ($q) => $q->where('name', 'products.edit'))->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo('products.design-page'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('product_redirects');
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['custom_path']);
            $table->dropColumn(['custom_path', 'page_design']);
        });
    }
};
