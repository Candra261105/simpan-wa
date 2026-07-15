<?php

namespace App\Services;

use App\Models\User;
use App\Models\WhatsAppSession;

class UserProvisioningService
{
    /** Sesi WA per wilayah — semua user dalam satu wilayah pakai sesi yang sama. */
    public function provisionTenantResources(User $user): void
    {
        $regionCode = RegionCodeService::getCode($user->wilayah ?? '');
        
        // Update or create by user_id — jika user sudah punya sesi, update.
        // Jika belum, buat baru (firstOrCreate by wilayah agar tidak duplikat).
        $session = WhatsAppSession::where('user_id', $user->id)->first();
        if ($session) {
            $session->update([
                'wilayah'     => $user->wilayah,
                'region_code' => $regionCode,
            ]);
        } else {
            WhatsAppSession::firstOrCreate(
                ['wilayah' => $user->wilayah],
                [
                    'user_id'     => $user->id,
                    'region_code' => $regionCode,
                    'session_key' => 'wa_user_' . str_replace('-', '', $user->id),
                    'connected'   => false,
                ]
            );
        }
    }
}
