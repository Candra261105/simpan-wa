<?php

namespace App\Console\Commands;

use App\Models\ProviderApiKey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;

class ReEncryptApiKeys extends Command
{
    protected $signature = 'ai:reencrypt-keys 
                            {--provider= : Filter provider tertentu}
                            {--key= : Set plain text API key langsung (re-encrypt with current APP_KEY)}';

    protected $description = 'Re-encrypt API keys with current APP_KEY atau set key baru';

    public function handle(): int
    {
        $specificProvider = $this->option('provider');
        $newKey = $this->option('key');

        if ($newKey) {
            return $this->setNewKey($specificProvider, $newKey);
        }

        return $this->reencryptAll();
    }

    private function reencryptAll(): int
    {
        $query = ProviderApiKey::where('is_active', true);

        if ($this->option('provider')) {
            $query->where('provider', $this->option('provider'));
        }

        $keys = $query->get();

        if ($keys->isEmpty()) {
            $this->warn('Tidak ada API keys ditemukan.');
            return 0;
        }

        $this->info("Found {$keys->count()} key(s) to re-encrypt...");
        $reencrypted = 0;

        foreach ($keys as $key) {
            $this->output->write("  {$key->provider} ({$key->id})... ");

            $plainText = null;

            // Coba decrypt dengan APP_KEY lama
            if (!empty($key->encrypted_key)) {
                try {
                    $plainText = Crypt::decryptString($key->encrypted_key);
                } catch (\Throwable) {
                    $this->warn('decrypt legacy failed');
                }
            }

            if (!$plainText && !empty($key->api_key_encrypted)) {
                try {
                    $plainText = Crypt::decryptString($key->api_key_encrypted);
                } catch (\Throwable) {
                    $this->warn('decrypt api_key_encrypted failed');
                }
            }

            if (!$plainText) {
                // Minta user memasukkan key manual
                $this->newLine();
                $plainText = $this->secret("  Masukkan API Key untuk {$key->provider} ({$key->id}):");
                if (!$plainText) {
                    $this->line('skipped');
                    continue;
                }
            }

            try {
                $reencrypted = Crypt::encryptString($plainText);
                $key->update([
                    'encrypted_key' => $reencrypted,
                    'status' => 'valid',
                    'status_message' => 'Re-encrypted at ' . now()->toDateTimeString(),
                    'last_checked_at' => now(),
                ]);
                $this->info('OK');
                $reencrypted++;
            } catch (\Throwable $e) {
                $this->error('encrypt failed: ' . $e->getMessage());
            }
        }

        $this->newLine();
        $this->info("Selesai. {$reencrypted} key(s) re-encrypted.");

        return 0;
    }

    private function setNewKey(?string $provider, string $keyValue): int
    {
        if (!$provider) {
            $this->error('--provider wajib diisi saat menggunakan --key');
            return 1;
        }

        $existing = ProviderApiKey::where('provider', $provider)
            ->where('is_active', true)
            ->first();

        $encrypted = Crypt::encryptString($keyValue);

        if ($existing) {
            $existing->update([
                'encrypted_key' => $encrypted,
                'status' => 'valid',
                'status_message' => 'Key updated via CLI at ' . now()->toDateTimeString(),
                'last_checked_at' => now(),
            ]);
            $this->info("Key untuk {$provider} berhasil diupdate.");
        } else {
            ProviderApiKey::create([
                'provider' => $provider,
                'encrypted_key' => $encrypted,
                'is_active' => true,
                'status' => 'valid',
                'priority' => 1,
            ]);
            $this->info("Key baru untuk {$provider} berhasil dibuat.");
        }

        return 0;
    }
}
