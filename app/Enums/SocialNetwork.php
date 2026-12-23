<?php

namespace App\Enums;

/** Réseau social où le site publie lui-même (file de publications). */
enum SocialNetwork: string
{
    case Linkedin = 'linkedin';

    public function label(): string
    {
        return match ($this) {
            self::Linkedin => 'LinkedIn',
        };
    }

    /** Longueur maximale d'un post sur ce réseau. */
    public function maxLength(): int
    {
        return match ($this) {
            self::Linkedin => 3000,
        };
    }
}
