<?php

namespace App\Models;

use App\Notifications\OfficeNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/** Mistakes of the program itself. The same mistake is one row that counts. */
class ErrorReport extends Model
{
    protected function casts(): array
    {
        return ['first_at' => 'datetime', 'last_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function fromException(Throwable $e): void
    {
        // The full text of a database error has the values in it, and those may be private.
        $message = $e instanceof QueryException ? ($e->getPrevious()?->getMessage() ?? 'Database error').' ('.$e->getSql().')' : $e->getMessage();
        $own = collect([['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()])->first(fn ($f) => isset($f['file']) && ! str_contains($f['file'], '/vendor/')) ?? ['file' => $e->getFile(), 'line' => $e->getLine()];
        $place = Str::after($own['file'], base_path().'/').':'.($own['line'] ?? 0);
        // Only where it happened. The values that were passed around stay out.
        $trace = collect($e->getTrace())->map(fn ($f) => (isset($f['file']) ? Str::after($f['file'], base_path().'/').':'.($f['line'] ?? 0) : '').'  '.($f['class'] ?? '').($f['type'] ?? '').$f['function'])->take(60)->implode("\n");
        self::add('server', $e::class, $message, $place, $trace, app()->runningInConsole() ? null : request()->path());
    }

    public static function add(string $source, string $class, string $message, ?string $place, ?string $trace, ?string $url): void
    {
        $print = sha1("{$source}|{$class}|{$place}".($place ? '' : "|{$message}"));
        $values = [
            'message' => Str::limit(mb_scrub($message), 2000), 'trace' => $trace ? mb_substr(mb_scrub($trace), 0, 20000) : null, 'url' => $url === null ? null : mb_substr($url, 0, 500),
            'user_id' => auth('web')->id(), 'last_at' => now(),
        ];
        $row = self::firstWhere('fingerprint', $print);
        $new = ! $row || $row->resolved_at !== null;

        if ($row) {
            $row->update([...$values, 'count' => $row->count + 1, 'resolved_at' => null]);
        } else {
            self::create([...$values, 'fingerprint' => $print, 'source' => $source, 'class' => mb_substr($class, 0, 255), 'place' => $place === null ? null : mb_substr($place, 0, 500), 'first_at' => now()]);
        }

        // One message is enough when many things break at the same time.
        if ($new && Cache::add('error-reported', true, now()->addMinutes(10))) {
            Notification::send(User::active()->permission('settings.manage')->get(), new OfficeNotification('The system had an error', Str::limit($message, 150), '/office/system/errors'));
        }
    }
}
