<?php

namespace App\Support;

/** Deterministic colours: the same Department / Category / Machine name always gets the same colour. */
class ChartPalette
{
    public const COLORS = ['#2457C5', '#15803D', '#B45309', '#7C3AED', '#0E7490', '#B42318', '#BE185D', '#4D7C0F', '#C2410C', '#4338CA', '#0F766E', '#A16207'];

    public const NEUTRAL = '#94A3B8';

    public static function for(string $key): string
    {
        return self::COLORS[crc32(mb_strtolower($key)) % count(self::COLORS)];
    }

    /** @param  iterable<string>  $keys */
    public static function many(iterable $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[] = self::for((string) $k);
        }

        return $out;
    }

    /** Series colours for compared financial years (index order, not name-based). */
    public static function series(int $i): string
    {
        return ['#2457C5', '#F28C28', '#15803D', '#7C3AED'][$i % 4];
    }
}
