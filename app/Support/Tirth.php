<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Read helper for the tirth directory in config/tirth.php.
 * Returns plain arrays with the fields already in the current language.
 */
class Tirth
{
    public const TYPES = [
        'siddh'    => ['सिद्धक्षेत्र', 'Siddha Kshetra'],
        'atishay'  => ['अतिशय क्षेत्र', 'Atishaya Kshetra'],
        'kalyanak' => ['कल्याणक क्षेत्र', 'Kalyanak Kshetra'],
    ];

    private const LOCALIZED = ['name', 'state', 'district', 'place', 'tirthankara', 'description', 'manager', 'railway'];

    public static function all(): Collection
    {
        return collect(config('tirth', []))->map(fn(array $t) => self::localize($t));
    }

    public static function find(string $slug): ?array
    {
        return self::all()->firstWhere('slug', $slug);
    }

    public static function types(): array
    {
        $en = app()->getLocale() === 'en';
        return collect(self::TYPES)->map(fn($l) => $en ? $l[1] : $l[0])->all();
    }

    private static function localize(array $t): array
    {
        $en = app()->getLocale() === 'en';
        foreach (self::LOCALIZED as $f) {
            $t[$f] = ($en && !empty($t[$f . '_en'])) ? $t[$f . '_en'] : ($t[$f] ?? null);
        }
        $t['type_label'] = isset(self::TYPES[$t['type'] ?? '']) ? self::TYPES[$t['type']][$en ? 1 : 0] : '';
        // "State (District)" — the format the home page carousel already uses
        $t['state_line'] = trim(($t['state'] ?? '') . (!empty($t['district']) ? ' (' . $t['district'] . ')' : ''));
        $t['url'] = route('tirth.show', $t['slug']);
        $t['map_url'] = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($t['map_query'] ?? $t['name']);
        $t['tel'] = !empty($t['phone']) ? preg_replace('/[^0-9+]/', '', $t['phone']) : null;

        return $t;
    }
}
