<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->json('roles')->nullable()->comment('Roles allowed to open the folder; null means everyone');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('folder_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('assets', function (Blueprint $t) {
            $t->id();
            $t->string('tag', 40)->unique();
            $t->string('name');
            $t->string('category', 60);
            $t->string('serial_number')->nullable();
            $t->date('purchased_on')->nullable();
            $t->string('status', 20)->default('available')->index();
            $t->timestamps();
        });
        Schema::create('asset_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->dateTime('assigned_at');
            $t->dateTime('returned_at')->nullable();
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('announcements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->text('body');
            $t->boolean('pinned')->default(false);
            $t->timestamps();
        });
        Schema::create('rooms', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->unsignedSmallInteger('capacity')->nullable();
            $t->string('location')->nullable();
            $t->timestamps();
        });
        Schema::create('meetings', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->text('agenda')->nullable();
            $t->text('minutes')->nullable();
            $t->string('link')->nullable();
            $t->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('organizer_id')->constrained('users')->cascadeOnDelete();
            $t->dateTime('starts_at')->index();
            $t->dateTime('ends_at');
            $t->timestamps();
        });
        Schema::create('meeting_user', function (Blueprint $t) {
            $t->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['meeting_id', 'user_id']);
        });
        Schema::create('visitors', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('organization')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('purpose')->nullable();
            $t->foreignId('host_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('expected_at')->nullable();
            $t->dateTime('checked_in_at')->nullable();
            $t->dateTime('checked_out_at')->nullable();
            $t->timestamps();
        });
        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('slug')->unique();
            $t->string('excerpt', 300)->nullable();
            $t->longText('body');
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
        Schema::dropIfExists('visitors');
        Schema::dropIfExists('meeting_user');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('asset_assignments');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('folders');
    }
};
