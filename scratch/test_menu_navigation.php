<?php

use App\Models\Chat;
use App\Models\User;
use App\Models\BotMenu;
use App\Services\BotMenuService;
use App\Models\WhatsAppSession;
use Illuminate\Support\Facades\Cache;

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "--- Testing Enhanced Bot Menu Navigation ---\n";

$user = User::where('level', 'provinsi')->where('wilayah', '19')->first();
if (!$user) {
    echo "[FAIL] No user found for wilayah 19 (Babel).\n";
    exit(1);
}

$session = WhatsAppSession::ensureForUser($user);
$botMenuService = app(BotMenuService::class);
$contact = "628123456789";
$stateKey = "bot_menu_state_{$contact}";

// 1. Test Session Start (Any Message)
echo "1. Testing Session Start (Any Message: 'Halo')...\n";
Cache::forget($stateKey);
$chat = new Chat(['contact_number' => $contact, 'message' => 'Halo', 'timestamp' => now()->toIso8601String()]);
$result = $botMenuService->processMenu($chat, $user, $session);
if ($result && $result['replied'] && str_contains($result['message'], 'Layanan Statistik Terpadu')) {
    echo "   [OK] Session started with welcome menu.\n";
} else {
    echo "   [FAIL] Welcome menu not triggered.\n";
}

// 2. Test Numeric Trigger (1: Jadwal)
echo "2. Testing Numeric Trigger ('1')...\n";
$chat = new Chat(['contact_number' => $contact, 'message' => '1', 'timestamp' => now()->toIso8601String()]);
$result = $botMenuService->processMenu($chat, $user, $session);
if ($result && str_contains($result['message'], 'Jadwal Pelayanan')) {
    echo "   [OK] Numeric trigger worked.\n";
} else {
    echo "   [FAIL] Numeric trigger failed.\n";
}

// 3. Test Title Trigger (Back to Root then 'Jadwal Pelayanan')
echo "3. Testing Title Trigger ('Jadwal Pelayanan')...\n";
Cache::put($stateKey, 'ROOT', 10);
$chat = new Chat(['contact_number' => $contact, 'message' => 'jadwal pelayanan', 'timestamp' => now()->toIso8601String()]);
$result = $botMenuService->processMenu($chat, $user, $session);
if ($result && str_contains($result['message'], 'Jadwal Pelayanan')) {
    echo "   [OK] Title trigger worked.\n";
} else {
    echo "   [FAIL] Title trigger failed.\n";
}

echo "--- Menu Navigation Test Complete ---\n";
