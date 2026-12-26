<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What each email and SMS account sent per day (for the limits in Settings → Email and SMS), and the warnings already given. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sending_usage', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10);                 // sms | mail
            $table->string('account', 40);                 // id in the owner's list (AccountList)
            $table->date('day');                           // in the shop's time zone
            $table->unsignedInteger('units')->default(0);  // emails, or SMS parts as the company charges them
            $table->unsignedBigInteger('cost')->default(0); // poisha
            $table->unique(['channel', 'account', 'day']);
            $table->index(['channel', 'day']);
        });

        Schema::create('sending_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10);
            $table->string('account', 40);                 // "*" = the money budget of all SMS accounts
            $table->string('period', 10);                  // day | week | month
            $table->date('starts_on');
            $table->unsignedTinyInteger('level');          // SendingLimits::NEAR | FULL | EMPTY
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['channel', 'account', 'period', 'starts_on', 'level'], 'sending_alerts_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sending_alerts');
        Schema::dropIfExists('sending_usage');
    }
};
