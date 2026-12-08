<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Evento del negozio: periodo con oggetti in sconto, esclusivi in vendita e
 * (facoltativo) un regalo di monete a tutti quando comincia.
 */
class ShopEvent extends Model
{
    protected $fillable = [
        'name',
        'description',
        'icon',
        'starts_at',
        'ends_at',
        'discount',
        'exclusives_until',
        'gift_coins',
        'gift_sent_at',
        'is_active',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'exclusives_until' => 'datetime',
        'gift_sent_at' => 'datetime',
        'discount' => 'integer',
        'gift_coins' => 'integer',
        'is_active' => 'boolean',
    ];

    public function items()
    {
        return $this->belongsToMany(AvatarItem::class, 'shop_event_items')->withPivot('role')->withTimestamps();
    }

    public function saleItems()
    {
        return $this->items()->wherePivot('role', 'sale');
    }

    public function exclusiveItems()
    {
        return $this->items()->wherePivot('role', 'exclusive');
    }

    /** Fine della vendita degli esclusivi (se non indicata, la fine dell'evento). */
    public function exclusivesEnd(): ?\Illuminate\Support\Carbon
    {
        return $this->exclusives_until ?? $this->ends_at;
    }

    public function isLive(): bool
    {
        return $this->is_active && $this->starts_at?->isPast() && $this->ends_at?->isFuture();
    }

    /** programmato | in_corso | finito | sospeso */
    public function state(): string
    {
        if (! $this->is_active) {
            return 'sospeso';
        }
        if ($this->starts_at?->isFuture()) {
            return 'programmato';
        }
        if ($this->ends_at?->isFuture()) {
            return 'in_corso';
        }
        // Evento finito ma esclusivi ancora in vendita (es. maghi: sconto 1 settimana, esclusivi 3).
        if ($this->exclusivesEnd()?->isFuture() && $this->exclusiveItems()->exists()) {
            return 'solo_esclusivi';
        }

        return 'finito';
    }

    /**
     * Allinea gli oggetti esclusivi dell'evento: in vendita da inizio evento
     * fino alla fine degli esclusivi. Si richiama a ogni salvataggio.
     */
    public function syncExclusives(): void
    {
        foreach ($this->exclusiveItems()->get() as $item) {
            $item->update([
                'is_exclusive' => true,
                'exclusive_open' => $this->is_active,
                'exclusive_from' => $this->starts_at,
                'exclusive_until' => $this->exclusivesEnd(),
            ]);
        }
    }
}
