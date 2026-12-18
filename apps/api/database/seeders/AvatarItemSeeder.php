<?php

namespace Database\Seeders;

use App\Domain\Avatar\AvatarCatalogue;
use App\Models\AvatarItem;
use Illuminate\Database\Seeder;

/** Loads the shared avatar catalogue (database/data/avatar-catalogue.json, a copy of packages/avatar). */
class AvatarItemSeeder extends Seeder
{
    public function run(): void
    {
        foreach (AvatarCatalogue::data()['items'] as $sort => $item) {
            AvatarItem::updateOrCreate(['key' => $item['key']], [
                'slot' => $item['slot'],
                'name' => $item['name'],
                'unlock_rule' => $item['unlock'],
                'min_world' => $item['world'] ?? null,
                'milestone' => $item['milestone'] ?? null,
                'hint' => $item['hint'] ?? null,
                'sort' => $sort,
                'active' => true,
            ]);
        }
    }
}
