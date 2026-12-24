<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pdf_form_drafts', function (Blueprint $table) {
            $table->string('tool', 16)->default('pdf-form');
        });
    }

    public function down(): void
    {
        Schema::table('pdf_form_drafts', function (Blueprint $table) {
            $table->dropColumn('tool');
        });
    }
};
