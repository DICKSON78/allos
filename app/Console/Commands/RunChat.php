<?php

namespace App\Console\Commands;

use App\Models\Call;
use App\Models\SavedMessage;
use App\Models\ScheduledMessage;
use App\Notifications\OfficeNotification;
use App\Services\ChatService;
use Illuminate\Console\Command;

class RunChat extends Command
{
    protected $signature = 'office:chat';

    protected $description = 'Send messages planned for now, remind people of saved messages and close calls everybody left';

    public function handle(ChatService $chat): int
    {
        foreach (ScheduledMessage::with('user', 'channel')->whereNull('problem')->where('send_at', '<=', now())->orderBy('send_at')->limit(200)->get() as $later) {
            if (! $later->user->deactivated_at && $later->user->can('post', $later->channel)) {
                $chat->deliver($later);

                continue;
            }

            $later->update(['problem' => 'You can no longer write in this conversation.']);
            $later->user->notify(new OfficeNotification('A planned message was not sent', mb_strimwidth($later->body, 0, 140, '…'), '/office/chat/drafts'));
        }

        foreach (SavedMessage::with('user', 'message')->whereNull('done_at')->where('remind_at', '<=', now())->limit(200)->get() as $saved) {
            // Taken off first, so a problem with one notification cannot repeat it every minute.
            $saved->update(['remind_at' => null]);

            if ($saved->message && ! $saved->user->deactivated_at && $saved->user->can('view', $saved->message->channel()->first())) {
                $saved->user->notify(new OfficeNotification('Reminder', mb_strimwidth($saved->message->body ?: 'A file', 0, 140, '…'), "/office/chat/{$saved->message->channel_id}?message={$saved->message_id}"));
            }
        }

        foreach (Call::whereNull('ended_at')->where('created_at', '<', now()->subMinutes(2))->get() as $call) {
            if ($call->present()->doesntExist()) {
                $call->update(['ended_at' => now()]);

                if ($message = $call->message()->first()) {
                    $chat->broadcast($message, 'updated');
                }
            }
        }

        return self::SUCCESS;
    }
}
