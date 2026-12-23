<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channel_user', function (Blueprint $t) {
            // Empty means the usual: everything in a direct message, mentions in a channel.
            $t->string('notify', 10)->nullable();
            $t->boolean('muted')->default(false);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->string('status_emoji', 16)->nullable()->collation('utf8mb4_bin');
            $t->string('status_text', 100)->nullable();
            $t->dateTime('status_until')->nullable();
            $t->dateTime('dnd_until')->nullable();
            $t->string('quiet_from', 5)->nullable();
            $t->string('quiet_to', 5)->nullable();
        });
        Schema::create('webhooks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->text('token');
            $t->string('token_hash', 64)->unique();
            $t->dateTime('last_used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('calls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->dateTime('ended_at')->nullable();
            $t->timestamps();
        });
        Schema::create('call_user', function (Blueprint $t) {
            $t->foreignId('call_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->dateTime('joined_at');
            $t->dateTime('seen_at');
            $t->dateTime('left_at')->nullable();
            $t->primary(['call_id', 'user_id']);
        });
        Schema::table('messages', function (Blueprint $t) {
            // Set on messages that came from another app. The user is then whoever connected that app.
            $t->string('bot_name', 60)->nullable();
            $t->foreignId('call_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::create('thread_reads', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('message_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('last_read_id')->default(0);
            $t->primary(['user_id', 'message_id']);
        });
        Schema::create('saved_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('message_id')->constrained()->cascadeOnDelete();
            $t->dateTime('remind_at')->nullable()->index();
            $t->dateTime('done_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'message_id']);
        });
        Schema::create('drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->constrained()->cascadeOnDelete();
            // 0 is the conversation itself, otherwise the message that started the thread.
            $t->unsignedBigInteger('parent_id')->default(0);
            $t->text('body');
            $t->timestamps();
            $t->unique(['user_id', 'channel_id', 'parent_id']);
        });
        Schema::create('scheduled_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('messages')->cascadeOnDelete();
            $t->text('body');
            $t->dateTime('send_at')->index();
            $t->string('problem')->nullable();
            $t->timestamps();
        });
        Schema::create('user_groups', function (Blueprint $t) {
            $t->id();
            $t->string('handle', 40)->unique();
            $t->string('name', 100);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('user_group_user', function (Blueprint $t) {
            $t->foreignId('user_group_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['user_group_id', 'user_id']);
        });
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->text('endpoint');
            $t->string('endpoint_hash', 64)->unique();
            $t->string('public_key');
            $t->string('auth_token');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $t) {
            $t->dropConstrainedForeignId('call_id');
            $t->dropColumn('bot_name');
        });

        foreach (['push_subscriptions', 'user_group_user', 'user_groups', 'scheduled_messages', 'drafts', 'saved_messages', 'thread_reads', 'call_user', 'calls', 'webhooks'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['status_emoji', 'status_text', 'status_until', 'dnd_until', 'quiet_from', 'quiet_to']));
        Schema::table('channel_user', fn (Blueprint $t) => $t->dropColumn(['notify', 'muted']));
    }
};
