<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signatures', function (Blueprint $t) {
            $t->id();
            $t->morphs('signable');
            $t->string('purpose', 40);
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('name');
            $t->json('strokes')->nullable(); // null: the name was typed instead of drawn
            $t->string('content_hash', 64)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamps();
        });
        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->time('starts_at');
            $t->time('ends_at'); // not after starts_at: the shift ends the next day
            $t->unsignedSmallInteger('break_minutes')->default(60);
            $t->unsignedSmallInteger('grace_minutes')->default(10);
            $t->json('days'); // 1 Monday to 7 Sunday
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::table('users', fn (Blueprint $t) => $t->foreignId('shift_id')->nullable()->constrained()->nullOnDelete());
        Schema::create('holidays', function (Blueprint $t) {
            $t->id();
            $t->date('date')->unique();
            $t->string('name');
            $t->timestamps();
        });
        Schema::table('attendances', function (Blueprint $t) {
            // Copied from the shift, so a new timetable never changes old days. Null on a day off.
            $t->dateTime('expected_in')->nullable();
            $t->dateTime('expected_out')->nullable();
            $t->unsignedSmallInteger('break_minutes')->default(0);
            $t->unsignedSmallInteger('grace_minutes')->default(0);
            $t->string('place', 20)->default('office');
            $t->string('note')->nullable();
            $t->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('attendance_corrections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->date('date');
            $t->time('in');
            $t->time('out')->nullable();
            $t->string('reason');
            $t->string('status', 20)->default('pending')->index();
            $t->timestamps();
        });
        Schema::create('timesheets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->date('month');
            $t->string('status', 20); // submitted, approved, returned
            $t->json('content'); // the days and totals both people signed
            $t->text('comment')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timesheets');
        Schema::dropIfExists('attendance_corrections');
        Schema::table('attendances', function (Blueprint $t) {
            $t->dropConstrainedForeignId('edited_by');
            $t->dropColumn(['expected_in', 'expected_out', 'break_minutes', 'grace_minutes', 'place', 'note']);
        });
        Schema::dropIfExists('holidays');
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('shift_id'));
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('signatures');
    }
};
