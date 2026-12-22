<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pro_invoices', function (Blueprint $table) {
            $table->decimal('partial_received', 15, 2)->default(0);
        });
        Schema::create('pro_invoice_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pro_invoice_id')->constrained()->cascadeOnDelete();
            $table->uuid('reference');
            $table->decimal('amount', 15, 2);
            $table->date('received_on')->index();
            $table->boolean('settles');
            $table->string('method', 50);
            $table->text('allocation')->nullable();
            $table->timestamps();
            $table->unique(['pro_invoice_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pro_invoice_receipts');
        Schema::table('pro_invoices', fn (Blueprint $table) => $table->dropColumn('partial_received'));
    }
};
