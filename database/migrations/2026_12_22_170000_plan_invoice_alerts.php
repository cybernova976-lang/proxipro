<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pro_invoices', function (Blueprint $table) {
            $table->unsignedTinyInteger('reminder_days')->default(3);
        });
        Schema::table('electronic_documents', function (Blueprint $table) {
            $table->date('purchase_alert_on')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('electronic_documents', function (Blueprint $table) {
            $table->dropIndex(['purchase_alert_on']);
            $table->dropColumn('purchase_alert_on');
        });
        Schema::table('pro_invoices', fn (Blueprint $table) => $table->dropColumn('reminder_days'));
    }
};
