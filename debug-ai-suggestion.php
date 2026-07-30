<?php

/**
 * DEBUG AI SUGGESTION - Test dengan data real
 */

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Chat;
use App\Models\User;
use App\Services\WaCustomerAiService;

echo "\n===========================================\n";
echo "DEBUG AI SUGGESTION\n";
echo "===========================================\n\n";

// Ambil chat terakhir dari database
$chat = Chat::where('direction', 'inbound')
    ->whereNotNull('message')
    ->orderByDesc('timestamp')
    ->first();

if (!$chat) {
    die("❌ Tidak ada chat di database!\n");
}

echo "📝 Chat ID: {$chat->id}\n";
echo "📝 Contact: {$chat->contact_name} ({$chat->contact_number})\n";
echo "📝 Message: {$chat->message}\n";
echo "📍 Wilayah: {$chat->wilayah}\n";
echo "📅 Timestamp: {$chat->timestamp}\n\n";

// Ambil user untuk wilayah ini
$user = User::where('wilayah', $chat->wilayah)->first();
if (!$user) {
    $user = User::where('role', 'admin_pusat')->first();
}

if (!$user) {
    die("❌ Tidak ada user di database!\n");
}

echo "👤 User: {$user->nama} ({$user->role})\n\n";

// Test WaCustomerAiService langsung
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "TESTING WaCustomerAiService\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$waAi = app(WaCustomerAiService::class);

try {
    $answer = $waAi->answerFromTranscript(
        $chat->message,
        $chat->wilayah,
        $chat->message
    );
    
    if ($answer) {
        echo "✅ ANSWER FOUND!\n\n";
        echo "Answer:\n";
        echo str_repeat('-', 60) . "\n";
        echo wordwrap($answer, 60) . "\n";
        echo str_repeat('-', 60) . "\n\n";
    } else {
        echo "❌ NO ANSWER (empty string)\n\n";
    }
} catch (\Throwable $e) {
    echo "❌ ERROR: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n\n";
}

// Check logs
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "RECENT LOGS (last 10 lines)\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

$logFile = __DIR__ . '/storage/logs/laravel.log';
if (file_exists($logFile)) {
    $lines = file($logFile);
    $recent = array_slice($lines, -10);
    
    foreach ($recent as $line) {
        if (stripos($line, 'WaCustomerAi') !== false) {
            echo $line;
        }
    }
} else {
    echo "❌ Log file not found\n";
}

echo "\n===========================================\n";
echo "💡 TIPS:\n";
echo "- Check logs di storage/logs/laravel.log\n";
echo "- Cari '[WaCustomerAi]' untuk detail matching\n";
echo "- Jika score rendah, tambah data atau turunkan threshold\n";
echo "===========================================\n\n";
