<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama');
            $table->string('username')->unique();
            $table->string('password');
            $table->enum('role', [
                'admin_provinsi',
                'admin_kabkota',
                'petugas',
                'koordinator_provinsi',
                'koordinator_kabkota',
            ])->default('petugas');
            $table->enum('level', ['provinsi', 'kabkota'])->default('kabkota');
            $table->string('wilayah');
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamp('last_login')->nullable();
            $table->rememberToken();
            $table->timestamps();

            $table->index(['role', 'status']);
            $table->index(['wilayah', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
