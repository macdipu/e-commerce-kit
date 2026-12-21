<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A landing page drawn from the shop owner's own HTML file instead of blocks. */
    public function up(): void
    {
        Schema::create('landing_page_designs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_page_id')->unique()->constrained()->cascadeOnDelete();
            $table->longText('html')->nullable();     // cleaned page body, with photo places and markers
            $table->longText('css')->nullable();      // cleaned CSS, kept inside the design's own box
            $table->string('signature', 64)->nullable(); // proves html + css are what the check saved
            $table->json('slots')->nullable();        // photo places found in the file
            $table->json('photos')->nullable();       // photo place name => chosen photos
            $table->string('video_url')->nullable();
            $table->json('answers')->nullable();      // what the owner told us before writing the prompt
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_page_designs');
    }
};
