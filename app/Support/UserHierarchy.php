<?php

namespace App\Support;

use App\Models\User;

/**
 * Hierarki role: angka lebih besar = lebih tinggi.
 * User hanya boleh melihat/mengelola akun dengan rank lebih rendah (bukan diri sendiri).
 */
class UserHierarchy
{
    public const RANKS = [
        'admin_provinsi'       => 100,
        'koordinator_provinsi' => 80,
        'admin_kabkota'        => 60,
        'koordinator_kabkota'  => 40,
        'petugas'              => 20,
    ];

    public const PROVINSI_ROLES = ['admin_provinsi', 'koordinator_provinsi'];

    public const KABKOTA_ROLES = ['admin_kabkota', 'koordinator_kabkota', 'petugas'];

    public static function rank(string $role): int
    {
        return self::RANKS[$role] ?? 0;
    }

    public static function levelForRole(string $role): string
    {
        return in_array($role, self::PROVINSI_ROLES, true) ? 'provinsi' : 'kabkota';
    }

    public static function isHigherOrEqual(User $actor, User $target): bool
    {
        return self::rank($target->role) >= self::rank($actor->role);
    }

    public static function canView(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }

        if (self::isHigherOrEqual($actor, $target)) {
            return false;
        }

        if ($actor->role === 'admin_provinsi') {
            return true;
        }

        if ($actor->role === 'admin_kabkota') {
            return $target->wilayah === $actor->wilayah
                && ! in_array($target->role, self::PROVINSI_ROLES, true);
        }

        return false;
    }

    public static function canManage(User $actor, User $target): bool
    {
        return self::canView($actor, $target);
    }

    /** Role yang boleh dipilih saat membuat/mengedit user. */
    public static function assignableRoles(User $actor): array
    {
        $actorRank = self::rank($actor->role);

        $roles = array_keys(array_filter(
            self::RANKS,
            fn (int $rank) => $rank < $actorRank
        ));

        if ($actor->role === 'admin_kabkota') {
            $roles = array_values(array_filter(
                $roles,
                fn (string $role) => in_array($role, ['koordinator_kabkota', 'petugas'], true)
            ));
        }

        return $roles;
    }

    public static function assignableWilayah(User $actor): array
    {
        if ($actor->role === 'admin_provinsi') {
            return WilayahCatalog::all();
        }

        return [$actor->wilayah];
    }

    public static function wilayahForRole(User $actor, string $role): array
    {
        if ($role === '' || ! isset(self::RANKS[$role])) {
            return self::assignableWilayah($actor);
        }

        if (self::levelForRole($role) === 'provinsi') {
            return [WilayahCatalog::PROVINSI];
        }

        if ($actor->role === 'admin_provinsi') {
            return WilayahCatalog::kabkota();
        }

        return [$actor->wilayah];
    }

    /** Opsi role untuk form (label sederhana + scope wilayah). */
    public static function roleOptionsFor(User $actor): array
    {
        $labelMap = [
            'koordinator_provinsi' => 'Koordinator',
            'admin_kabkota'        => 'Admin',
            'koordinator_kabkota'  => 'Koordinator',
            'petugas'              => 'Petugas',
        ];

        return array_values(array_map(function (string $role) use ($labelMap) {
            $scope = self::levelForRole($role);
            $base  = $labelMap[$role] ?? ucfirst(str_replace('_', ' ', $role));

            return [
                'value' => $role,
                'label' => $base,
                'scope' => $scope,
                'hint'  => $scope === 'provinsi'
                    ? 'Wilayah: Provinsi'
                    : 'Wilayah: Kabupaten/Kota',
            ];
        }, self::assignableRoles($actor)));
    }

    public static function wilayahMatchesRole(string $role, string $wilayah): bool
    {
        if (self::levelForRole($role) === 'provinsi') {
            return $wilayah === WilayahCatalog::PROVINSI;
        }

        return $wilayah !== WilayahCatalog::PROVINSI
            && in_array($wilayah, WilayahCatalog::kabkota(), true);
    }
}
