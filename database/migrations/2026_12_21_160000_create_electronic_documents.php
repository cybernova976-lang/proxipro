<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('electronic_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pro_invoice_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('scope', 48);
            $table->string('slot', 64);
            $table->string('direction', 3);
            $table->string('circuit', 24);
            $table->string('state', 64);
            $table->uuid('reference')->unique();
            $table->unsignedBigInteger('remote_id')->nullable();
            $table->string('format', 4);
            $table->char('digest', 64);
            $table->longText('metadata');
            $table->longText('original');
            $table->longText('xml')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'scope', 'slot']);
            $table->unique(['user_id', 'scope', 'direction', 'remote_id'], 'electronic_remote_unique');
            $table->index(['user_id', 'direction', 'id']);
        });

        Schema::create('electronic_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('electronic_document_id')->constrained()->cascadeOnDelete();
            $table->string('token', 96);
            $table->string('code', 64);
            $table->unsignedBigInteger('remote_id')->nullable();
            $table->longText('proof');
            $table->timestamps();
            $table->unique(['electronic_document_id', 'token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('electronic_events');
        Schema::dropIfExists('electronic_documents');
    }
};
