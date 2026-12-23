<?php

namespace App\Models;

use App\Notifications\OfficeNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/** Things that are used up: paper, toner, cables. */
class StockItem extends Model
{
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** The quantity only changes here, so the list of movements always explains it. True when it fell to the minimum. */
    public function move(string $kind, int $quantity, User $by, ?string $note = null, ?int $for = null): bool
    {
        return DB::transaction(function () use ($kind, $quantity, $by, $note, $for) {
            $this->setRawAttributes(self::lockForUpdate()->findOrFail($this->id)->getAttributes(), true);
            $was = $this->quantity;
            $balance = match ($kind) {
                'received' => $was + $quantity, 'given' => $was - $quantity, 'counted' => $quantity
            };

            if ($balance < 0) {
                throw ValidationException::withMessages(['quantity' => "Only {$was} left: {$this->name}."]);
            }

            $this->movements()->create(['kind' => $kind, 'change' => $balance - $was, 'balance' => $balance, 'user_id' => $for, 'recorded_by' => $by->id, 'note' => $note]);
            $this->update(['quantity' => $balance]);

            return $was > $this->minimum && $balance <= $this->minimum;
        });
    }

    /** @param list<self> $items */
    public static function warnAbout(array $items): void
    {
        foreach ($items as $item) {
            Notification::send(User::active()->permission('assets.manage')->get(), new OfficeNotification('Stock is low', $item->name, '/office/stock'));
        }
    }
}
