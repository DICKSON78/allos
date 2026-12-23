<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Used where no program may run all the time, so that Reverb cannot be there. Rows live for a few minutes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_events', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 100);
            $t->string('event', 100);
            $t->json('data');
            $t->string('sender', 40)->nullable(); // the page that sent it does not need it back
            $t->dateTime('created_at')->index();
            $t->index(['channel', 'id']);
        });
        Schema::create('live_members', function (Blueprint $t) {
            $t->string('channel', 100);
            $t->string('page', 40);
            $t->unsignedBigInteger('user_id');
            $t->json('info');
            $t->dateTime('seen_at')->index();
            $t->primary(['channel', 'page']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_members');
        Schema::dropIfExists('live_events');
    }
};
