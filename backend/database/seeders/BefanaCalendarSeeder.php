<?php

namespace Database\Seeders;

use App\Models\AvatarItem;
use App\Models\PrizeCalendar;
use Illuminate\Database\Seeder;

/**
 * Calendario della Befana 28/12/2026 - 6/1/2027. Si puo' rilanciare: se esiste
 * gia' non lo tocca. Prima serve AvatarItemSeeder (oggetti e titolo).
 */
class BefanaCalendarSeeder extends Seeder
{
    private const DAYS = [
        [30, 'trova_intruso', 'befana_scopa'],
        [30, 'salto_temporale'],
        [40, 'one_shot'],
        [50, 'sfida'],
        [50, 'tastiera_rotta', 'capodanno_cappellino'],
        [40, 'vero_falso'],
        [40, 'training'],
        [50, 'trova_intruso', 'befana_scialle'],
        [70, 'salto_temporale'],
        [100, 'one_shot'],
    ];

    public function run(): void
    {
        if (PrizeCalendar::whereDate('starts_on', '2026-12-28')->exists()) {
            $this->command?->info('Calendario della Befana già presente.');

            return;
        }

        $calendar = PrizeCalendar::create([
            'name' => 'Calendario della Befana',
            'description' => "Ogni giorno una casella da aprire, fino all'Epifania: più sei costante, più ricca è la calza!",
            'icon' => 'bi-snow',
            'palette' => 'inverno',
            'starts_on' => '2026-12-28',
            'ends_on' => '2027-01-06',
            'streak_days' => 5,
            'streak_coins' => 100,
            'min_boxes' => 7,
            'min_item_id' => AvatarItem::where('key', 'befana_calza')->firstOrFail()->id,
            'full_coins' => 300,
            'full_item_id' => AvatarItem::where('key', 'titolo_amico_befana')->firstOrFail()->id,
            'is_active' => true,
        ]);

        foreach (self::DAYS as $i => $day) {
            $calendar->days()->create([
                'position' => $i + 1,
                'coins' => $day[0],
                'game' => $day[1],
                'avatar_item_id' => isset($day[2]) ? AvatarItem::where('key', $day[2])->firstOrFail()->id : null,
            ]);
        }

        $this->command?->info("Calendario della Befana creato (id {$calendar->id}).");
    }
}
