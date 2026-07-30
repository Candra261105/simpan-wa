<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Chat;
use App\Services\WaCustomerAiService;

echo "\n===========================================\n";
echo "TEST WITH REAL QUESTION FROM DATABASE\n";
echo "===========================================\n\n";

// Ambil sample pertanyaan yang lebih substansial
$inboundChats = Chat::where('direction', 'inbound')
    ->whereNotNull('message')
    ->where(DB::raw('LENGTH(message)'), '>', 10)
    ->whereNotIn(DB::raw('LOWER(message)'), ['oke', 'ok', 'ya', 'halo', 'test', 'tes', 'hai'])
    ->orderByDesc('timestamp')
    ->limit(10)
    ->get();

if ($inboundChats->count() == 0) {
    die("❌ Tidak ada pertanyaan substansial di database!\n");
}

echo "Found " . $inboundChats->count() . " sample questions:\n";
echo str_repeat('=', 70) . "\n";

foreach ($inboundChats as $i => $chat) {
    echo ($i + 1) . ". " . substr($chat->message, 0, 60) . "...\n";
    echo "   Wilayah: {$chat->wilayah}\n";
    echo "   Time: {$chat->timestamp}\n\n";
}

echo "\nPilih nomor untuk test (1-" . $inboundChats->count() . "): ";
$choice = trim(fgets(STDIN));

if (!is_numeric($choice) || $choice < 1 || $choice > $inboundChats->count()) {
    die("❌ Pilihan tidak valid!\n");
}

$selectedChat = $inboundChats[$choice - 1];

echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "TESTING SELECTED QUESTION\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";
echo "Question: {$selectedChat->message}\n";
echo "Wilayah: {$selectedChat->wilayah}\n\n";

$waAi = app(WaCustomerAiService::class);

try {
    $answer = $waAi->answerFromTranscript(
        $selectedChat->message,
        $selectedChat->wilayah,
        $selectedChat->message
    );
    
    if ($answer) {
        echo "✅ ANSWER FOUND!\n\n";
        echo "Answer:\n";
        echo str_repeat('-', 70) . "\n";
        echo $answer . "\n";
        echo str_repeat('-', 70) . "\n\n";
    } else {
        echo "❌ NO ANSWER (empty string)\n\n";
    }
} catch (\Throwable $e) {
    echo "❌ ERROR: " . $e->getMessage() . "\n";
}

echo "\n💡 Check logs untuk detail matching:\n";
echo "Get-Content storage\\logs\\laravel.log -Tail 30 | Select-String 'WaCustomerAi'\n\n";
