<?php

namespace App\Libraries;

/** Holds the signed-in user for the current request (set by the jwt filter). */
final class AuthContext
{
    private static ?array $user = null;

    public static function set(?array $user): void
    {
        self::$user = $user;
    }

    public static function user(): ?array
    {
        return self::$user;
    }

    /** The user's position in the hierarchy, used to limit what they can see. */
    public static function chain(): array
    {
        $u = self::$user ?? [];
        if (($u['role'] ?? null) === Roles::SUPERADMIN) {
            return [];
        }
        $out = [];
        foreach (['state_id', 'district_id', 'block_id', 'cluster_id', 'school_id'] as $c) {
            if (! empty($u[$c])) {
                $out[$c] = (int) $u[$c];
            }
        }

        return $out;
    }
}
