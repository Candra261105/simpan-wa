<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ARSITEKTUR BARU: Session WA per WILAYAH.
 *
 * Perbedaan utama dari arsitektur lama (per user):
 *  - Kolom `user_id` dihapus → diganti `wilayah` (string unik per kabkota)
 *  - Satu wilayah = satu nomor WA = satu session
 *  - Login/logout akun web tidak mempengaruhi session WA sama sekali
 *  - Semua petugas di wilayah yang sama share nomor WA yang sama
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Wilayah sebagai owner session — UNIK per wilayah
            $table->string('wilayah')->unique();

            $table->string('session_key')->unique();
            $table->boolean('connected')->default(false);
            $table->string('wa_number', 30)->nullable();
            $table->string('wa_name')->nullable();
            $table->text('qr_code')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();

            $table->index(['wilayah', 'connected']);
            $table->index(['session_key', 'connected']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_sessions');
    }
};
