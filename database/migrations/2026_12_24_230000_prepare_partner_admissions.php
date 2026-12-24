<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('einvoice_onboardings', function (Blueprint $table) {
            $table->string('goal', 12)->nullable();
            $table->boolean('assistance')->default(false);
            $table->uuid('application_ref')->nullable();
        });
        DB::table('einvoice_onboardings')->where('stage', 'requested')->orderBy('user_id')
            ->eachById(function ($row) {
                DB::table('einvoice_onboardings')->where('user_id', $row->user_id)->where('stage', 'requested')
                    ->update(['application_ref' => (string) Str::uuid()]);
            }, 100, 'user_id');
        Schema::create('einvoice_admissions', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('siren', 9)->unique();
            $table->string('siret', 14);
            $table->uuid('application_ref');
            $table->unsignedBigInteger('connection_id')->nullable();
            $table->uuid('version');
            $table->timestamps();
        });
        Schema::create('einvoice_admission_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('actor_id');
            $table->uuid('application_ref');
            $table->string('action', 16);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('einvoice_admission_events');
        Schema::dropIfExists('einvoice_admissions');
        Schema::table('einvoice_onboardings', fn (Blueprint $table) => $table->dropColumn(['goal', 'assistance', 'application_ref']));
    }
};
