<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('topic')->nullable();
            $t->string('type', 10)->default('public');
            $t->string('dm_key')->nullable()->unique();
            $t->foreignId('project_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
        });
        Schema::create('channel_user', function (Blueprint $t) {
            $t->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('last_read_id')->default(0);
            $t->timestamps();
            $t->primary(['channel_id', 'user_id']);
        });
        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('messages')->cascadeOnDelete();
            $t->text('body');
            $t->timestamp('edited_at')->nullable();
            $t->timestamp('pinned_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['channel_id', 'parent_id', 'id']);
            $t->fullText('body');
        });
        Schema::create('reactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('message_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('emoji', 16)->collation('utf8mb4_bin');
            $t->timestamps();
            $t->unique(['message_id', 'user_id', 'emoji']);
        });
        Schema::create('mentions', function (Blueprint $t) {
            $t->foreignId('message_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['message_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentions');
        Schema::dropIfExists('reactions');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('channel_user');
        Schema::dropIfExists('channels');
    }
};
