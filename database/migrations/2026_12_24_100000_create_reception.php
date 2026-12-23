<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitors', function (Blueprint $t) {
            $t->string('email')->nullable()->after('phone');
            $t->foreignId('meeting_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('people')->default(1);
            $t->string('badge', 20)->nullable();
            $t->string('id_type', 30)->nullable();
            $t->string('id_number', 60)->nullable();
            $t->string('vehicle', 60)->nullable();
            $t->string('items')->nullable();
            // What the host says when the guest waits at the desk.
            $t->string('answer', 20)->nullable();
            $t->string('answer_note')->nullable();
            $t->dateTime('answered_at')->nullable();
            $t->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('checked_out_by')->nullable()->constrained('users')->nullOnDelete();
            $t->index('phone');
            $t->index('checked_in_at');
            $t->index('expected_at');
        });

        Schema::create('phone_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('caller');
            $t->string('organization')->nullable();
            $t->string('phone', 40)->nullable();
            $t->text('body');
            $t->boolean('urgent')->default(false);
            $t->boolean('call_back')->default(false);
            $t->dateTime('done_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('parcels', function (Blueprint $t) {
            $t->id();
            $t->string('direction', 3)->index(); // in or out
            $t->string('kind', 20);
            $t->string('description')->nullable();
            // The colleague it is for, or who sends it.
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('outside'); // the sender of what came in, the receiver of what goes out
            $t->string('courier')->nullable();
            $t->string('tracking')->nullable();
            $t->string('place')->nullable();
            $t->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('done_at')->nullable()->index(); // collected, or handed to the courier
            $t->string('done_name')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parcels');
        Schema::dropIfExists('phone_messages');
        Schema::table('visitors', function (Blueprint $t) {
            $t->dropConstrainedForeignId('meeting_id');
            $t->dropConstrainedForeignId('checked_in_by');
            $t->dropConstrainedForeignId('checked_out_by');
            $t->dropIndex(['phone']);
            $t->dropIndex(['checked_in_at']);
            $t->dropIndex(['expected_at']);
            $t->dropColumn(['email', 'people', 'badge', 'id_type', 'id_number', 'vehicle', 'items', 'answer', 'answer_note', 'answered_at']);
        });
    }
};
