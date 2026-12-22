<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->text('value')->nullable();
        });

        Schema::create('job_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vacancy_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('email');
            $t->string('phone', 40);
            $t->text('message')->nullable();
            $t->string('status', 20)->default('received')->index();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['vacancy_id', 'email']);
        });

        Schema::table('meetings', fn (Blueprint $t) => $t->timestamp('reminded_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('meetings', fn (Blueprint $t) => $t->dropColumn('reminded_at'));
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('settings');
    }
};
