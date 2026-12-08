<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AvatarItem;
use App\Models\ShopEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Eventi del negozio: periodi (dal... al...) con oggetti in sconto, oggetti
 * esclusivi in vendita solo in quel periodo e un regalo di monete all'inizio.
 */
class ShopEventController extends Controller
{
    public const ICONS = [
        'bi-calendar-event' => 'Calendario',
        'bi-snow' => 'Neve (Natale)',
        'bi-lightning-charge-fill' => 'Fulmine (supereroi)',
        'bi-magic' => 'Bacchetta (magia)',
        'bi-moon-stars-fill' => 'Luna (Halloween)',
        'bi-balloon-fill' => 'Palloncino (Carnevale)',
        'bi-stars' => 'Stelle',
        'bi-gift-fill' => 'Regalo',
        'bi-fire' => 'Fuoco',
    ];

    public function index()
    {
        $events = ShopEvent::with('items')->orderBy('starts_at')->get();

        return view('admin.shop-events.index', [
            'events' => $events,
            'slotLabels' => AvatarController::SLOT_LABELS,
        ]);
    }

    public function create()
    {
        return view('admin.shop-events.form', $this->formData(new ShopEvent([
            'is_active' => true,
            'discount' => 30,
            'gift_coins' => 0,
            'icon' => 'bi-calendar-event',
        ])));
    }

    public function edit(ShopEvent $event)
    {
        $event->load('items');

        return view('admin.shop-events.form', $this->formData($event));
    }

    public function store(Request $request)
    {
        $event = new ShopEvent();
        $this->save($request, $event);

        return redirect()->route('admin.shop-events.index')->with('success', "Evento creato: {$event->name}.");
    }

    public function update(Request $request, ShopEvent $event)
    {
        $this->save($request, $event);

        return redirect()->route('admin.shop-events.index')->with('success', "Evento aggiornato: {$event->name}.");
    }

    public function toggle(ShopEvent $event)
    {
        $event->update(['is_active' => ! $event->is_active]);
        $event->syncExclusives();

        return back()->with('success', $event->is_active ? "Evento riattivato: {$event->name}." : "Evento sospeso: {$event->name} (esclusivi chiusi).");
    }

    public function destroy(ShopEvent $event)
    {
        // Gli esclusivi dell'evento si chiudono (chi li ha comprati li tiene).
        $this->closeExclusives($event->exclusiveItems()->pluck('avatar_items.id')->all(), $event->id);
        $name = $event->name;
        $event->delete();

        return redirect()->route('admin.shop-events.index')->with('success', "Evento eliminato: {$name}.");
    }

    private function save(Request $request, ShopEvent $event): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::ICONS))],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'discount' => ['required', 'integer', 'min:0', 'max:90'],
            'exclusives_until' => ['nullable', 'date', 'after:starts_at'],
            'gift_coins' => ['required', 'integer', 'min:0', 'max:5000'],
            'sale_items' => ['nullable', 'array'],
            'sale_items.*' => ['string', 'exists:avatar_items,key'],
            'exclusive_items' => ['nullable', 'array'],
            'exclusive_items.*' => ['string', 'exists:avatar_items,key'],
        ]);

        $sale = AvatarItem::whereIn('key', $data['sale_items'] ?? [])->get();
        $exclusive = AvatarItem::whereIn('key', $data['exclusive_items'] ?? [])->get();

        if ($both = $sale->pluck('key')->intersect($exclusive->pluck('key'))->all()) {
            throw ValidationException::withMessages(['sale_items' => 'Un oggetto non può essere sia in sconto sia esclusivo: '.implode(', ', $both)]);
        }
        if ($bad = $sale->filter(fn ($i) => $i->is_exclusive || $i->price === null)->pluck('name')->all()) {
            throw ValidationException::withMessages(['sale_items' => 'In sconto vanno solo oggetti normali del negozio (con prezzo, non esclusivi): '.implode(', ', $bad)]);
        }
        if ($bad = $exclusive->filter(fn ($i) => ! $i->is_exclusive || $i->unlock_level !== null)->pluck('name')->all()) {
            throw ValidationException::withMessages(['exclusive_items' => 'Come esclusivi vanno solo gli oggetti esclusivi del catalogo: '.implode(', ', $bad)]);
        }

        // Il regalo parte una sola volta: se e' gia' stato mandato non si cambia la cifra.
        if ($event->gift_sent_at && (int) $data['gift_coins'] !== (int) $event->gift_coins) {
            throw ValidationException::withMessages(['gift_coins' => 'Il regalo di questo evento è già stato mandato: la cifra non si può più cambiare.']);
        }

        $previousExclusives = $event->exists ? $event->exclusiveItems()->pluck('avatar_items.id')->all() : [];

        DB::transaction(function () use ($event, $data, $request, $sale, $exclusive, $previousExclusives) {
            $event->fill([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'icon' => $data['icon'] ?? 'bi-calendar-event',
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'discount' => $data['discount'],
                'exclusives_until' => $data['exclusives_until'] ?? null,
                'gift_coins' => $data['gift_coins'],
                'is_active' => $request->boolean('is_active'),
            ])->save();

            $pivot = [];
            foreach ($sale as $item) {
                $pivot[$item->id] = ['role' => 'sale'];
            }
            foreach ($exclusive as $item) {
                $pivot[$item->id] = ['role' => 'exclusive'];
                // Un esclusivo senza prezzo usa quello proposto per la sua rarita'.
                if ($item->price === null) {
                    $item->update(['price' => (int) config('avatar.default_prices.'.$item->rarity, 150)]);
                }
            }
            $event->items()->sync($pivot);

            $event->syncExclusives();
            $this->closeExclusives(array_diff($previousExclusives, $exclusive->pluck('id')->all()), $event->id);
        });
    }

    /**
     * Chiude gli esclusivi tolti da un evento, se nessun altro evento attivo li usa.
     *
     * @param  int[]  $itemIds
     */
    private function closeExclusives(array $itemIds, int $eventId): void
    {
        foreach ($itemIds as $id) {
            $usedElsewhere = DB::table('shop_event_items as p')
                ->join('shop_events as e', 'e.id', '=', 'p.shop_event_id')
                ->where('p.avatar_item_id', $id)
                ->where('p.role', 'exclusive')
                ->where('e.id', '!=', $eventId)
                ->where('e.is_active', true)
                ->exists();

            if (! $usedElsewhere) {
                AvatarItem::whereKey($id)->update(['exclusive_open' => false, 'exclusive_from' => null, 'exclusive_until' => null]);
            }
        }
    }

    private function formData(ShopEvent $event): array
    {
        $themes = config('avatar.themes', []);

        // Oggetti che si possono mettere in sconto (normali del negozio) o come esclusivi
        // (tutti quelli che non sono regali di livello), raggruppati per tema.
        $items = AvatarItem::where('is_active', true)->whereNull('unlock_level')
            ->orderByRaw('theme IS NULL')->orderBy('theme')->orderBy('sort_order')->get();

        $group = fn ($i) => $i->theme ? ($themes[$i->theme]['name'] ?? $i->theme) : 'Senza tema';

        return [
            'event' => $event,
            'icons' => self::ICONS,
            'saleGroups' => $items->filter(fn ($i) => ! $i->is_exclusive && $i->price !== null)->groupBy($group),
            'exclusiveGroups' => $items->filter(fn ($i) => $i->is_exclusive)->groupBy($group),
            'selected' => $event->exists ? $event->items->mapWithKeys(fn ($i) => [$i->key => $i->pivot->role])->all() : [],
            'slotLabels' => AvatarController::SLOT_LABELS,
        ];
    }
}
