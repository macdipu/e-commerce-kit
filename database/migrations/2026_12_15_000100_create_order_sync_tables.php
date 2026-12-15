<?php

use App\Domain\Access\AccessManager;
use App\Domain\Catalog\SkuGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Order management connection (EcomDrive, D-049).
 *  - order_syncs: one row per order or incomplete checkout sent to the order management system,
 *    with what it answered and the latest status it reported back.
 *  - order_sync_deliveries: webhook deliveries already applied, so a retry is never applied twice.
 *  - Every product and variation gets a SKU (EcomDrive matches products by SKU).
 *  - New permission "order-sync.manage" for roles that can already manage settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);                                  // ecomdrive | mock
            $table->string('subject_type', 10);                              // order | checkout
            $table->unsignedBigInteger('subject_id');                        // orders.id or checkout_sessions.id
            $table->string('status', 12)->default('queued');                 // queued | sent | failed | skipped
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('remote_id', 64)->nullable()->index();            // EcomDrive web order id
            $table->string('remote_invoice', 64)->nullable();                // web invoice, e.g. WOO-123
            $table->string('approved_id', 64)->nullable()->index();          // EcomDrive approved order id
            $table->string('approved_invoice', 64)->nullable();
            $table->string('remote_status', 40)->nullable();                 // latest status code from EcomDrive
            $table->string('remote_status_label', 80)->nullable();
            $table->string('courier', 30)->nullable();
            $table->string('tracking_id', 80)->nullable();
            $table->string('consignment_id', 80)->nullable();
            $table->unsignedBigInteger('cod_amount')->nullable();            // poisha the courier will collect
            $table->unsignedBigInteger('last_sequence')->nullable();         // newest webhook sequence applied
            $table->string('last_error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('remote_updated_at')->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id']);
            $table->index(['status', 'updated_at']);
        });

        Schema::create('order_sync_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('delivery_id', 80);
            $table->string('event', 40)->nullable();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('result', 40);                                    // applied | unchanged | stale | unknown_order | ignored
            $table->timestamps();

            $table->unique(['provider', 'delivery_id']);
        });

        $this->fillMissingSkus('products', 'P');
        $this->fillMissingSkus('product_variants', 'V');

        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereHas('permissions', fn ($q) => $q->where('name', 'settings.manage'))->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo('order-sync.manage'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function fillMissingSkus(string $table, string $prefix): void
    {
        // Paged by id (not offset): the rows being filled drop out of the filter as we go.
        DB::table($table)->where(fn ($q) => $q->whereNull('sku')->orWhere('sku', ''))
            ->lazyById(500)->each(function ($row) use ($table, $prefix) {
                DB::table($table)->where('id', $row->id)->update(['sku' => SkuGenerator::make($prefix)]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_sync_deliveries');
        Schema::dropIfExists('order_syncs');
        // Generated SKUs and the permission stay.
    }
};
