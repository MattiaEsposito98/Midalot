<?php

namespace App\Services;

use App\Models\AvatarItem;
use App\Models\PrizeCalendar;
use App\Models\PrizeCalendarOpening;
use App\Models\User;
use App\Models\UserAvatarItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Calendari a premi: apertura delle caselle e premi per la costanza.
 * La data la decide sempre il server; ogni premio arriva una volta sola.
 */
class PrizeCalendarService
{
    public function __construct(private AvatarService $avatar)
    {
    }

    public function current(): ?PrizeCalendar
    {
        return PrizeCalendar::live()->with(['days.item', 'minItem', 'fullItem'])->orderBy('starts_on')->first();
    }

    /** Prossimo calendario programmato: lo vedono tutti dai giorni di annuncio, prima solo gli admin. */
    public function upcoming(): ?PrizeCalendar
    {
        return PrizeCalendar::where('is_active', true)->whereDate('starts_on', '>', today())
            ->with(['days.item', 'minItem', 'fullItem'])->orderBy('starts_on')->first();
    }

    /**
     * Apre la casella di oggi.
     *
     * @return array{coins: int, item: ?array, duplicate: bool, extras: array<int, array{type: string, coins: int, item: ?array}>}
     */
    public function open(User $user, PrizeCalendar $calendar, int $position): array
    {
        if ($user->is_admin || $user->is_bot) {
            throw ValidationException::withMessages(['position' => 'Questo account non partecipa al calendario.']);
        }

        if ($position !== $calendar->todayPosition()) {
            throw ValidationException::withMessages(['position' => 'Puoi aprire solo la casella di oggi: ricarica la pagina.']);
        }

        $day = $calendar->days->firstWhere('position', $position);

        return DB::transaction(function () use ($user, $calendar, $position, $day) {
            $inserted = PrizeCalendarOpening::insertOrIgnore([
                'prize_calendar_id' => $calendar->id,
                'user_id' => $user->id,
                'position' => $position,
                'coins' => (int) $day?->coins,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                throw ValidationException::withMessages(['position' => 'Hai già aperto la casella di oggi: torna domani!']);
            }

            $opening = PrizeCalendarOpening::where('prize_calendar_id', $calendar->id)
                ->where('user_id', $user->id)->where('position', $position)->firstOrFail();

            // Oggetto della casella: chi lo ha gia' riceve monete al suo posto.
            $item = $day?->item;
            $duplicate = $item && ! $this->giveItem($user, $item);
            if ($duplicate) {
                $opening->increment('coins', (int) config('calendars.duplicate_coins'));
            }
            $this->avatar->addCoins($user->id, 'calendar_day', $opening->id, $opening->coins);

            return [
                'coins' => $opening->coins,
                'item' => $item?->toCatalog(),
                'duplicate' => $duplicate,
                'extras' => $this->grantMilestones($user, $calendar),
            ];
        });
    }

    private function grantMilestones(User $user, PrizeCalendar $calendar): array
    {
        $opened = $this->openedPositions($calendar, $user);
        $extras = [];

        if ($calendar->streak_days > 0 && self::bestStreak($opened) >= $calendar->streak_days
            && $this->avatar->addCoins($user->id, 'calendar_streak', $calendar->id, $calendar->streak_coins)) {
            $extras[] = ['type' => 'streak', 'coins' => $calendar->streak_coins, 'item' => null];
        }

        if ($calendar->min_boxes > 0 && count($opened) >= $calendar->min_boxes && $this->giveItem($user, $calendar->minItem)) {
            $extras[] = ['type' => 'min', 'coins' => 0, 'item' => $calendar->minItem->toCatalog()];
        }

        if (count($opened) >= $calendar->length()) {
            $coins = $this->avatar->addCoins($user->id, 'calendar_full', $calendar->id, $calendar->full_coins);
            $item = $this->giveItem($user, $calendar->fullItem);

            if ($coins || $item) {
                $extras[] = [
                    'type' => 'full',
                    'coins' => $coins ? $calendar->full_coins : 0,
                    'item' => $item ? $calendar->fullItem->toCatalog() : null,
                ];
            }
        }

        return $extras;
    }

    /** False se l'oggetto non c'e' o l'utente lo ha gia'. */
    private function giveItem(User $user, ?AvatarItem $item): bool
    {
        if (! $item) {
            return false;
        }

        // Gia' visto: l'avviso lo mostra la pagina del calendario.
        return UserAvatarItem::insertOrIgnore([
            'user_id' => $user->id,
            'avatar_item_id' => $item->id,
            'source' => 'calendar',
            'seen_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]) > 0;
    }

    /** @return int[] */
    private function openedPositions(PrizeCalendar $calendar, User $user): array
    {
        return PrizeCalendarOpening::where('prize_calendar_id', $calendar->id)->where('user_id', $user->id)
            ->orderBy('position')->pluck('position')->map(fn ($p) => (int) $p)->all();
    }

    /** Serie piu' lunga di caselle consecutive. @param int[] $positions in ordine */
    public static function bestStreak(array $positions): int
    {
        $best = $run = 0;
        $previous = null;

        foreach ($positions as $position) {
            $run = $previous !== null && $position === $previous + 1 ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $position;
        }

        return $best;
    }

    /** Stato del calendario per la pagina del sito (utente null = visitatore). */
    public function payload(PrizeCalendar $calendar, ?User $user, bool $preview = false): array
    {
        $opened = $user ? $this->openedPositions($calendar, $user) : [];
        $today = $calendar->todayPosition();
        $length = $calendar->length();
        $games = config('calendars.games');
        $missed = $today ? $today - 1 - count(array_filter($opened, fn ($p) => $p < $today)) : 0;

        return [
            'id' => $calendar->id,
            'name' => $calendar->name,
            'description' => $calendar->description,
            'icon' => $calendar->icon ?? 'bi-calendar-event',
            'palette' => $calendar->palette,
            'starts_on' => $calendar->starts_on->toDateString(),
            'ends_on' => $calendar->ends_on->toDateString(),
            'preview' => $preview,
            'upcoming' => $calendar->starts_on->gt(today()),
            'today' => $today,
            'opened_count' => count($opened),
            'max_coins' => (int) $calendar->days->sum('coins') + $calendar->streak_coins + $calendar->full_coins,
            'days' => $calendar->days->map(function ($day) use ($calendar, $opened, $today, $games) {
                $isOpen = in_array($day->position, $opened, true);

                return [
                    'position' => $day->position,
                    'date' => $calendar->dateOf($day->position)->toDateString(),
                    'state' => match (true) {
                        $isOpen => 'opened',
                        $today === null || $day->position > $today => 'future',
                        $day->position === $today => 'today',
                        default => 'missed',
                    },
                    // Le caselle chiuse restano una sorpresa: si sa solo che c'e' un oggetto.
                    'coins' => $isOpen ? $day->coins : null,
                    'has_item' => $day->item !== null,
                    'item' => $isOpen ? $day->item?->toCatalog() : null,
                    'game' => $isOpen ? ($games[$day->game] ?? null) : null,
                ];
            })->values(),
            'streak' => $calendar->streak_days > 0 ? [
                'days' => $calendar->streak_days,
                'coins' => $calendar->streak_coins,
                'best' => min(self::bestStreak($opened), $calendar->streak_days),
            ] : null,
            'min' => $calendar->min_boxes > 0 && $calendar->minItem ? [
                'boxes' => $calendar->min_boxes,
                'item' => $calendar->minItem->toCatalog(),
                'possible' => $length - $missed >= $calendar->min_boxes,
            ] : null,
            'full' => $calendar->full_coins > 0 || $calendar->fullItem ? [
                'coins' => $calendar->full_coins,
                'item' => $calendar->fullItem?->toCatalog(),
                'possible' => $missed === 0,
            ] : null,
        ];
    }

    /** Numeri per il pannello admin. */
    public function stats(PrizeCalendar $calendar): array
    {
        $byUser = PrizeCalendarOpening::where('prize_calendar_id', $calendar->id)
            ->orderBy('position')->get(['user_id', 'position'])->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('position')->map(fn ($p) => (int) $p)->all());

        $streak = $calendar->streak_days > 0 ? $byUser->filter(fn ($p) => self::bestStreak($p) >= $calendar->streak_days)->count() : 0;
        $full = $byUser->filter(fn ($p) => count($p) >= $calendar->length())->count();

        return [
            'users' => $byUser->count(),
            'by_day' => PrizeCalendarOpening::where('prize_calendar_id', $calendar->id)
                ->selectRaw('position, COUNT(*) as total')->groupBy('position')->pluck('total', 'position')->all(),
            'streak' => $streak,
            'min' => $calendar->min_boxes > 0 ? $byUser->filter(fn ($p) => count($p) >= $calendar->min_boxes)->count() : 0,
            'full' => $full,
            'coins' => (int) PrizeCalendarOpening::where('prize_calendar_id', $calendar->id)->sum('coins')
                + $streak * $calendar->streak_coins + $full * $calendar->full_coins,
        ];
    }
}
