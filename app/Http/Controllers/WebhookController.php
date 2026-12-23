<?php

namespace App\Http\Controllers;

use App\Models\Webhook;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Receives messages from other apps. Understands the {"text": "..."} message that most tools send
 * to a team chat, and the events of GitHub.
 */
class WebhookController extends Controller
{
    public function __invoke(Request $request, string $token, ChatService $chat): JsonResponse
    {
        $webhook = Webhook::forToken($token) ?? abort(404);
        abort_if($webhook->channel->archived_at !== null || $webhook->user->deactivated_at !== null, 410, 'This address no longer works.');
        $event = $request->header('X-GitHub-Event');
        // GitHub and some other tools can also send the JSON inside a form field.
        $data = is_string($request->input('payload')) ? (json_decode($request->input('payload'), true) ?: []) : $request->all();
        $text = $event ? $this->gitHub($event, $data) : ($data['text'] ?? null);
        abort_if(! $event && (! is_string($text) || trim($text) === ''), 422, 'Send JSON with a "text".');
        $webhook->update(['last_used_at' => now()]);

        if ($text) {
            // Whatever the other app writes, it cannot call the whole office.
            $text = preg_replace('/@(channel|here)\b/i', '$1', $this->links($text));
            $chat->send($webhook->channel, $webhook->user, Str::limit($text, 7900), extra: ['bot_name' => $webhook->name]);
        }

        return response()->json(['ok' => true]);
    }

    /** Turns <https://address|words> into [words](https://address), the form our chat uses. */
    private function links(string $text): string
    {
        return preg_replace(['/<(https?:\/\/[^|>\s]+)\|([^>]+)>/', '/<(https?:\/\/[^|>\s]+)>/'], ['[$2]($1)', '$1'], $text);
    }

    private function gitHub(string $event, array $data): ?string
    {
        $get = fn (string $key) => is_scalar($value = data_get($data, $key)) ? (string) $value : '';
        $who = $get('sender.login');
        $repo = $get('repository.full_name');

        if ($event === 'ping') {
            return "GitHub is connected: {$repo}";
        }

        if ($event === 'push') {
            $commits = collect($data['commits'] ?? [])->filter(fn ($c) => is_array($c));

            if ($commits->isEmpty()) {
                return null;
            }

            $lines = $commits->take(10)->map(fn ($c) => '- ['.substr((string) ($c['id'] ?? ''), 0, 7).']('.($c['url'] ?? '').') '.Str::limit(strtok((string) ($c['message'] ?? ''), "\n") ?: '', 150));
            $more = $commits->count() > 10 ? "\n- and ".($commits->count() - 10).' more' : '';

            return "**{$who}** pushed {$commits->count()} ".Str::plural('commit', $commits->count())." to **{$repo}** (".Str::after($get('ref'), 'refs/heads/').")\n{$lines->implode("\n")}{$more}";
        }

        $thing = ['pull_request' => 'pull request', 'issues' => 'issue', 'release' => 'release'][$event] ?? null;
        $key = ['pull_request' => 'pull_request', 'issues' => 'issue', 'release' => 'release'][$event] ?? '';
        $action = $get('action') === 'closed' && $get('pull_request.merged') ? 'merged' : $get('action');

        if (! $thing || ! in_array($action, ['opened', 'closed', 'reopened', 'merged', 'published', 'ready_for_review'], true)) {
            return null;
        }

        $title = $get("{$key}.title") ?: $get("{$key}.name") ?: $get("{$key}.tag_name");

        return "**{$who}** ".str_replace('_', ' ', $action)." a {$thing} in **{$repo}**\n[{$title}](".$get("{$key}.html_url").')';
    }
}
