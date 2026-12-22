<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_name', 120);
            $table->string('status', 16)->default('preview');   // preview | running | done | stopped
            $table->string('new_status', 16)->default('draft'); // new products without a Status: draft | active
            $table->longText('items')->nullable();              // the rows of the file; removed when finished
            $table->text('unused')->nullable();                 // headings of the file that mean nothing here
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('position')->default(0);    // items done so far
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('same_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->longText('problems')->nullable();           // [{line, name, text}]
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_imports');
    }
};
