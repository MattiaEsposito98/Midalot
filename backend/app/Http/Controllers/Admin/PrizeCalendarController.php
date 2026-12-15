<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AvatarItem;
use App\Models\PrizeCalendar;
use App\Services\PrizeCalendarService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Calendari a premi: si programmano (o si duplicano) da qui, poi pagina,
 * banner e premi partono e finiscono da soli.
 */
class PrizeCalendarController extends Controller
{
    public const ICONS = [
        'bi-calendar-heart' => 'Calendario',
        'bi-snow' => 'Neve (Natale, Befana)',
        'bi-gift-fill' => 'Regalo',
        'bi-stars' => 'Stelle',
        'bi-sun-fill' => 'Sole (estate)',
        'bi-umbrella-fill' => 'Ombrellone (estate)',
        'bi-flower1' => 'Fiore (primavera)',
        'bi-egg-fill' => 'Uovo (Pasqua)',
        'bi-moon-stars-fill' => 'Luna (Halloween)',
        'bi-balloon-fill' => 'Palloncino (Carnevale)',
    ];

    public function index(PrizeCalendarService $service)
    {
        $calendars = PrizeCalendar::with(['days.item', 'minItem', 'fullItem'])->orderByDesc('starts_on')->get();

        return view('admin.prize-calendars.index', [
            'calendars' => $calendars,
            'stats' => $calendars->mapWithKeys(fn ($c) => [$c->id => $service->stats($c)]),
            'games' => config('calendars.games'),
        ]);
    }

    public function create()
    {
        return view('admin.prize-calendars.form', $this->formData(new PrizeCalendar([
            'icon' => 'bi-calendar-heart',
            'palette' => 'midalot',
            'announce_days' => 2,
            'streak_days' => 5,
            'streak_coins' => 100,
            'min_boxes' => 7,
            'full_coins' => 300,
            'is_active' => false,
        ])));
    }

    public function edit(PrizeCalendar $calendar)
    {
        return view('admin.prize-calendars.form', $this->formData($calendar->load('days')));
    }

    public function store(Request $request)
    {
        $calendar = $this->save($request, new PrizeCalendar());

        return redirect()->route('admin.prize-calendars.index')->with('success', "Calendario creato: {$calendar->name}.");
    }

    public function update(Request $request, PrizeCalendar $calendar)
    {
        $this->save($request, $calendar);

        return redirect()->route('admin.prize-calendars.index')->with('success', "Calendario aggiornato: {$calendar->name}.");
    }

    /** Copia tutto tranne le date e le aperture; la copia nasce non attiva. */
    public function duplicate(PrizeCalendar $calendar)
    {
        $start = $calendar->ends_on->copy()->max(today())->addDay();

        $copy = DB::transaction(function () use ($calendar, $start) {
            $copy = $calendar->replicate();
            $copy->fill([
                'name' => mb_substr('Copia di '.$calendar->name, 0, 80),
                'starts_on' => $start,
                'ends_on' => $start->copy()->addDays($calendar->length() - 1),
                'is_active' => false,
            ])->save();

            foreach ($calendar->days as $day) {
                $copy->days()->create($day->only(['position', 'coins', 'avatar_item_id', 'game']));
            }

            return $copy;
        });

        return redirect()->route('admin.prize-calendars.edit', $copy)
            ->with('success', 'Calendario duplicato: cambia nome, date e premi, poi attivalo.');
    }

    public function toggle(PrizeCalendar $calendar)
    {
        if (! $calendar->is_active && ($other = PrizeCalendar::overlapping($calendar->starts_on, $calendar->ends_on, $calendar->id))) {
            return back()->withErrors(['is_active' => "Negli stessi giorni è già attivo «{$other->name}»."]);
        }

        $calendar->update(['is_active' => ! $calendar->is_active]);

        return back()->with('success', $calendar->is_active ? "Calendario attivato: {$calendar->name}." : "Calendario sospeso: {$calendar->name}.");
    }

    public function destroy(PrizeCalendar $calendar)
    {
        if ($calendar->openings()->exists()) {
            return back()->withErrors(['calendar' => 'Qualcuno ha già aperto delle caselle: il calendario si può solo sospendere.']);
        }

        $name = $calendar->name;
        $calendar->delete();

        return redirect()->route('admin.prize-calendars.index')->with('success', "Calendario eliminato: {$name}.");
    }

    private function save(Request $request, PrizeCalendar $calendar): PrizeCalendar
    {
        $active = $request->boolean('is_active');
        $texts = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['required', Rule::in(array_keys(self::ICONS))],
            'palette' => ['required', Rule::in(array_keys(config('calendars.palettes')))],
        ]);

        // Iniziato: si cambiano solo testi e aspetto, mai date e premi.
        if ($calendar->hasStarted()) {
            $this->checkOverlap($active, $calendar->starts_on, $calendar->ends_on, $calendar->id);
            $calendar->update($texts + ['is_active' => $active]);

            return $calendar;
        }

        $data = $request->validate([
            'starts_on' => ['required', 'date', 'after_or_equal:today'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'announce_days' => ['required', 'integer', 'min:0', 'max:14'],
        ]);
        $from = Carbon::parse($data['starts_on'])->startOfDay();
        $to = Carbon::parse($data['ends_on'])->startOfDay();
        $length = PrizeCalendar::daysBetween($from, $to);
        $maxDays = config('calendars.max_days');

        if ($length > $maxDays) {
            throw ValidationException::withMessages(['ends_on' => "Un calendario può durare al massimo {$maxDays} giorni."]);
        }

        // Solo oggetti regalabili: non quelli che arrivano salendo di livello.
        $item = Rule::exists('avatar_items', 'id')->where('is_active', true)->whereNull('unlock_level');
        $minBoxes = (int) $request->input('min_boxes');

        $data += $request->validate([
            'days' => ['required', 'array', 'size:'.$length],
            'days.*.coins' => ['required', 'integer', 'min:0', 'max:5000'],
            'days.*.avatar_item_id' => ['nullable', 'distinct', 'different:min_item_id', 'different:full_item_id', $item],
            'days.*.game' => ['nullable', Rule::in(array_keys(config('calendars.games')))],
            'streak_days' => ['required', 'integer', 'min:0', 'max:'.$length],
            'streak_coins' => ['required', 'integer', 'min:'.((int) $request->input('streak_days') > 0 ? 1 : 0), 'max:10000'],
            'min_boxes' => ['required', 'integer', 'min:0', 'max:'.$length],
            'min_item_id' => [$minBoxes > 0 ? 'required' : 'nullable', $item],
            'full_coins' => ['required', 'integer', 'min:0', 'max:10000'],
            'full_item_id' => ['nullable', 'different:min_item_id', $item],
        ], [
            'days.size' => "Servono {$length} caselle, una per ogni giorno.",
            'days.*.avatar_item_id.distinct' => 'Lo stesso oggetto è in più caselle: ognuno si può dare una volta sola.',
            'days.*.avatar_item_id.different' => "L'oggetto di una casella non può essere anche un premio per la costanza.",
            'streak_coins.min' => 'Indica quante monete dare per i giorni di fila (oppure metti 0 giorni).',
            'streak_days.max' => "I giorni di fila non possono superare le {$length} caselle.",
            'min_boxes.max' => "Le caselle minime non possono superare le {$length} del calendario.",
            'min_item_id.required' => "Scegli l'oggetto per chi raggiunge le caselle minime (oppure metti 0 caselle).",
            'full_item_id.different' => 'I due premi devono essere oggetti diversi.',
        ]);

        $this->checkOverlap($active, $from, $to, $calendar->id);

        DB::transaction(function () use ($calendar, $texts, $data, $active) {
            $days = array_values($data['days']);
            unset($data['days']);
            $calendar->fill($texts + $data + ['min_item_id' => null, 'full_item_id' => null, 'is_active' => $active])->save();

            $calendar->days()->delete();
            foreach ($days as $i => $day) {
                $calendar->days()->create([
                    'position' => $i + 1,
                    'coins' => $day['coins'],
                    'avatar_item_id' => $day['avatar_item_id'] ?? null,
                    'game' => $day['game'] ?? null,
                ]);
            }
        });

        return $calendar;
    }

    private function checkOverlap(bool $active, Carbon $from, Carbon $to, ?int $id): void
    {
        if ($active && ($other = PrizeCalendar::overlapping($from, $to, $id))) {
            throw ValidationException::withMessages(['starts_on' => "Negli stessi giorni è già attivo «{$other->name}»: se ne può tenere uno alla volta."]);
        }
    }

    private function formData(PrizeCalendar $calendar): array
    {
        $items = AvatarItem::where('is_active', true)->whereNull('unlock_level')
            ->where(fn ($q) => $q->where('is_exclusive', true)->orWhereNotNull('price'))
            ->orderBy('name')->get();

        $itemGroups = $items->groupBy(fn ($i) => $i->is_exclusive ? 'Esclusivi' : 'Oggetti del negozio')->sortKeys();

        return [
            'calendar' => $calendar,
            'locked' => $calendar->hasStarted(),
            'icons' => self::ICONS,
            'palettes' => config('calendars.palettes'),
            'games' => config('calendars.games'),
            'maxDays' => config('calendars.max_days'),
            'itemGroups' => $itemGroups,
            // Per le caselle, disegnate dal browser quando cambiano le date.
            'itemOptions' => $itemGroups->map(fn ($group) => $group->map(fn ($i) => ['id' => $i->id, 'name' => $i->name])->values()),
            'duplicateCoins' => config('calendars.duplicate_coins'),
            'slotLabels' => AvatarController::SLOT_LABELS,
        ];
    }
}
