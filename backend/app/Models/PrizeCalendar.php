<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Calendario a premi: una casella al giorno da starts_on a ends_on (compresi),
 * piu' i premi per la costanza. Si crea e si duplica dal pannello admin.
 */
class PrizeCalendar extends Model
{
    protected $fillable = [
        'name', 'description', 'icon', 'palette', 'starts_on', 'ends_on', 'announce_days',
        'streak_days', 'streak_coins', 'min_boxes', 'min_item_id',
        'full_coins', 'full_item_id', 'is_active',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'announce_days' => 'integer',
        'streak_days' => 'integer',
        'streak_coins' => 'integer',
        'min_boxes' => 'integer',
        'full_coins' => 'integer',
        'is_active' => 'boolean',
    ];

    public function days()
    {
        return $this->hasMany(PrizeCalendarDay::class)->orderBy('position');
    }

    public function openings()
    {
        return $this->hasMany(PrizeCalendarOpening::class);
    }

    public function minItem()
    {
        return $this->belongsTo(AvatarItem::class, 'min_item_id');
    }

    public function fullItem()
    {
        return $this->belongsTo(AvatarItem::class, 'full_item_id');
    }

    /** Numero di caselle (giorni compresi gli estremi). */
    public function length(): int
    {
        return self::daysBetween($this->starts_on, $this->ends_on);
    }

    public static function daysBetween(Carbon $from, Carbon $to): int
    {
        // round: con il cambio dell'ora un giorno dura 23 o 25 ore.
        return (int) round($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay())) + 1;
    }

    public function dateOf(int $position): Carbon
    {
        return $this->starts_on->copy()->addDays($position - 1);
    }

    /** Casella di oggi (1..n), null fuori dal periodo. */
    public function todayPosition(): ?int
    {
        $today = today();

        if ($today->lt($this->starts_on) || $today->gt($this->ends_on)) {
            return null;
        }

        return self::daysBetween($this->starts_on, $today);
    }

    /** Da quando comincia, date e premi non si cambiano piu'. */
    public function hasStarted(): bool
    {
        return $this->exists && $this->starts_on->lte(today());
    }

    /** Non ancora iniziato, ma gia' annunciato sul sito. */
    public function isAnnounced(): bool
    {
        return $this->is_active && $this->starts_on->gt(today())
            && today()->gte($this->starts_on->copy()->subDays($this->announce_days));
    }

    /** programmato | in_corso | finito | sospeso */
    public function state(): string
    {
        return match (true) {
            $this->ends_on->lt(today()) => 'finito',
            ! $this->is_active => 'sospeso',
            $this->starts_on->gt(today()) => 'programmato',
            default => 'in_corso',
        };
    }

    public function scopeLive($query)
    {
        return $query->where('is_active', true)
            ->whereDate('starts_on', '<=', today())
            ->whereDate('ends_on', '>=', today());
    }

    /** Altro calendario attivo negli stessi giorni (se ne mostra uno alla volta). */
    public static function overlapping(Carbon $from, Carbon $to, ?int $exceptId = null): ?self
    {
        return self::where('is_active', true)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->whereDate('starts_on', '<=', $to)
            ->whereDate('ends_on', '>=', $from)
            ->first();
    }
}
