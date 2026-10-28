<?php

namespace App\Service;

/**
 * Affiche une taille en octets de façon lisible (o, Ko, Mo).
 */
final class Taille
{
    public static function lisible(int $octets): string
    {
        if ($octets >= 1048576) {
            return str_replace('.', ',', (string) round($octets / 1048576, 1)) . ' Mo';
        }
        if ($octets >= 1024) {
            return round($octets / 1024) . ' Ko';
        }

        return $octets . ' o';
    }
}