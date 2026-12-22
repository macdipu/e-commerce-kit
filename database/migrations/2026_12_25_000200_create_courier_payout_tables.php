<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Cash on delivery the couriers pay out to the shop, matched with the parcels it belongs to. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('courier', 30);
            $table->string('reference', 64)->nullable();             // the courier's payment / invoice number
            $table->date('paid_on');
            $table->unsignedBigInteger('received_amount');           // poisha that really arrived
            $table->string('status', 12)->default('draft');          // draft | confirmed
            $table->string('note', 255)->nullable();                 // why the totals differ
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['courier', 'reference']);
            $table->index(['status', 'paid_on']);
        });

        Schema::create('courier_payout_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_payout_id')->constrained()->cascadeOnDelete();
            $table->string('parcel_ref', 64);                        // as written in the courier's list
            $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('collected')->default(0);     // poisha
            $table->unsignedBigInteger('fee')->default(0);           // poisha kept by the courier
            $table->unsignedBigInteger('expected')->default(0);      // poisha still to come for the parcel at that moment
            $table->string('state', 12)->default('unknown');         // PayoutLineState
            $table->boolean('posted')->default(false);               // counted for the parcel (payout confirmed)
            $table->timestamp('accepted_at')->nullable();            // paid short, and staff expect nothing more
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['courier_payout_id', 'parcel_ref']);
            $table->index(['shipment_id', 'posted']);
        });

        Schema::table('shipments', fn (Blueprint $table) => $table->index(['status', 'delivered_at'], 'shipments_status_delivered'));

        // New shops get the permission from the default roles.
        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereIn('name', ['super-admin', 'admin'])->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo('courier-payouts.manage'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $table) => $table->dropIndex('shipments_status_delivered'));
        Schema::dropIfExists('courier_payout_lines');
        Schema::dropIfExists('courier_payouts');
    }
};
