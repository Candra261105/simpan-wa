<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id'       => Str::uuid(),
            'nama'     => fake()->name(),
            'username' => fake()->unique()->userName(),
            'password' => Hash::make('password'),
            'role'     => 'petugas',
            'level'    => 'kabkota',
            'wilayah'  => fake()->randomElement([
                'Kota Pangkalpinang', 'Kabupaten Bangka', 'Kabupaten Belitung',
                'Kabupaten Bangka Barat', 'Kabupaten Bangka Tengah',
                'Kabupaten Bangka Selatan', 'Kabupaten Belitung Timur',
            ]),
            'status'    => 'aktif',
            'last_login'=> null,
        ];
    }
}
