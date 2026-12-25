<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\RegionCodeService;
use App\Services\UserProvisioningService;
use App\Support\WilayahCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('SEED_ADMIN_PASSWORD');
        if (!$password || $password === 'changeme' || strlen($password) < 12) {
            $this->command?->error('Set SEED_ADMIN_PASSWORD (minimal 12 karakter) di .env sebelum seeding.');
            return;
        }

        $this->seedAdminUsers($password);

        $this->command->info('Database seeding completed.');
        
    }

    private function seedAdminUsers(string $password): void
    {
        $rows = [
            ['Administrator Provinsi', 'admin_provinsi', 'admin_provinsi', 'provinsi', WilayahCatalog::PROVINSI],
            ['Koordinator Provinsi', 'koordinator_provinsi', 'koordinator_provinsi', 'provinsi', WilayahCatalog::PROVINSI],
        ];

        foreach (WilayahCatalog::kabkota() as $wilayah) {
            $slug = $this->slugWilayah($wilayah);
            $rows[] = ['Admin ' . str_replace('BPS ', '', $wilayah), 'admin_' . $slug, 'admin_kabkota', 'kabkota', $wilayah];
            $rows[] = ['Koordinator ' . str_replace('BPS ', '', $wilayah), 'koordinator_' . $slug, 'koordinator_kabkota', 'kabkota', $wilayah];
        }

        $provisioner = app(UserProvisioningService::class);

        foreach ($rows as [$nama, $username, $role, $level, $wilayah]) {
            $user = User::updateOrCreate(
                ['username' => $username],
                [
                    'nama' => $nama,
                    'password' => Hash::make($password),
                    'role' => $role,
                    'level' => $level,
                    'wilayah' => $wilayah,
                    'region_code' => RegionCodeService::getCode($wilayah),
                    'status' => 'aktif',
                ]
            );

            $provisioner->provisionTenantResources($user);
        }

        $this->command->info('Admin users seeded: ' . count($rows));
    }

    private function slugWilayah(string $wilayah): string
    {
        $slug = strtolower($wilayah);
        $slug = str_replace(['bps ', 'kota ', 'kabupaten '], '', $slug);
        return preg_replace('/[^a-z0-9]+/', '_', trim($slug, ' _'));
    }
}
