<?php

namespace App\Libraries;

/**
 * The eight account roles, their rank (lower = more authority) and the hierarchy
 * column each one is anchored to. See docs/02-architecture.md#roles.
 */
final class Roles
{
    public const SUPERADMIN = 'superadmin';
    public const STATE      = 'state_admin';
    public const DISTRICT   = 'district_admin';
    public const BLOCK      = 'block_admin';
    public const CLUSTER    = 'cluster_admin';
    public const PRINCIPAL  = 'principal';
    public const TEACHER    = 'teacher';
    public const STUDENT    = 'student';

    /** role => rank */
    public const RANK = [
        self::SUPERADMIN => 0,
        self::STATE      => 1,
        self::DISTRICT   => 2,
        self::BLOCK      => 3,
        self::CLUSTER    => 4,
        self::PRINCIPAL  => 5,
        self::TEACHER    => 6,
        self::STUDENT    => 7,
    ];

    /** role => the hierarchy column that must be set for it (null = none) */
    public const ANCHOR = [
        self::SUPERADMIN => null,
        self::STATE      => 'state_id',
        self::DISTRICT   => 'district_id',
        self::BLOCK      => 'block_id',
        self::CLUSTER    => 'cluster_id',
        self::PRINCIPAL  => 'school_id',
        self::TEACHER    => 'school_id',
        self::STUDENT    => 'school_id',
    ];

    /** Roles that sign in to the reports / admin side. */
    public const OFFICERS = [self::STATE, self::DISTRICT, self::BLOCK, self::CLUSTER];

    public const LABELS = [
        self::SUPERADMIN => 'Super admin',
        self::STATE      => 'State officer',
        self::DISTRICT   => 'District officer',
        self::BLOCK      => 'Block officer',
        self::CLUSTER    => 'Cluster officer',
        self::PRINCIPAL  => 'Principal',
        self::TEACHER    => 'Teacher',
        self::STUDENT    => 'Student (family)',
    ];

    public static function all(): array
    {
        return array_keys(self::RANK);
    }

    public static function isValid(string $role): bool
    {
        return isset(self::RANK[$role]);
    }

    /** May an account with $actor role create or manage an account with $target role? */
    public static function canManage(string $actor, string $target): bool
    {
        if ($actor === self::SUPERADMIN) {
            return true;
        }

        return self::RANK[$actor] < self::RANK[$target];
    }
}
