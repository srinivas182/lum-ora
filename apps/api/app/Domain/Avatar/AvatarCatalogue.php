<?php

declare(strict_types=1);

namespace App\Domain\Avatar;

use RuntimeException;

/**
 * The shared avatar catalogue and palettes (copy of packages/avatar/src/catalogue.json;
 * a package test keeps the two identical).
 */
final class AvatarCatalogue
{
    public const SLOTS = ['face', 'eyes', 'hair', 'top', 'bottom', 'shoes', 'glasses', 'headwear', 'accessory', 'held'];

    public const OPTIONAL_SLOTS = ['glasses', 'headwear', 'accessory', 'held'];

    /** Choice fields that hold a clothing colour. */
    public const CLOTHING_COLOUR_FIELDS = ['fabricColour', 'topColour', 'bottomColour', 'shoesColour'];

    public const DEFAULT_CHOICE = [
        'skin' => 6,
        'face' => 'face-round',
        'eyes' => 'eyes-bright',
        'hair' => 'puffs',
        'hairColour' => 'black',
        'fabricColour' => 'coral',
        'top' => 'tshirt',
        'topColour' => 'coral',
        'bottom' => 'trousers',
        'bottomColour' => 'navy',
        'shoes' => 'sneakers',
        'shoesColour' => 'navy',
        'glasses' => null,
        'headwear' => null,
        'accessory' => null,
        'held' => null,
        'pose' => 'stand',
    ];

    /** @var array{version: int, skinTones: int, hairColours: list<string>, clothingColours: list<string>, poses: list<string>, items: list<array{key: string, slot: string, name: string, unlock: string, world?: string, milestone?: string, hint?: string}>}|null */
    private static ?array $data = null;

    /** @return array{version: int, skinTones: int, hairColours: list<string>, clothingColours: list<string>, poses: list<string>, items: list<array{key: string, slot: string, name: string, unlock: string, world?: string, milestone?: string, hint?: string}>} */
    public static function data(): array
    {
        if (self::$data === null) {
            $json = file_get_contents(database_path('data/avatar-catalogue.json'));
            $decoded = $json === false ? null : json_decode($json, true);
            if (! is_array($decoded) || ! isset($decoded['items'])) {
                throw new RuntimeException('Avatar catalogue missing or unreadable.');
            }
            /** @var array{version: int, skinTones: int, hairColours: list<string>, clothingColours: list<string>, poses: list<string>, items: list<array{key: string, slot: string, name: string, unlock: string, world?: string, milestone?: string, hint?: string}>} $decoded */
            self::$data = $decoded;
        }

        return self::$data;
    }
}
