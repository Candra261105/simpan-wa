<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "Checking database...\n\n";

// Check knowledge_items
$totalKB = DB::table('knowledge_items')->count();
echo "Knowledge Items: {$totalKB}\n";

// Check repeated_question_stats
$totalRQ = DB::table('repeated_question_stats')->whereNotNull('answer_sample')->count();
echo "Repeated Questions (with answers): {$totalRQ}\n";

// Check chats
$totalChats = DB::table('chats')
    ->where('direction', 'outbound')
    ->where('timestamp', '>=', now()->subMonths(3))
    ->count();
echo "Outbound Chats (last 3 months): {$totalChats}\n\n";

if ($totalKB > 0) {
    echo "Sample Knowledge Items:\n";
    echo str_repeat('=', 70) . "\n";
    $samples = DB::table('knowledge_items')->limit(5)->get();
    foreach ($samples as $item) {
        echo "Q: " . substr($item->question, 0, 60) . "...\n";
        echo "A: " . substr($item->answer, 0, 60) . "...\n";
        echo "Category: " . ($item->category ?? 'N/A') . "\n";
        echo "Wilayah: " . ($item->wilayah ?? 'N/A') . "\n\n";
    }
}

if ($totalKB == 0 && $totalRQ == 0 && $totalChats == 0) {
    echo "⚠️ WARNING: Database kosong!\n";
    echo "AI tidak akan bisa memberikan saran tanpa data.\n\n";
    echo "Solusi:\n";
    echo "1. Import data ke knowledge_items\n";
    echo "2. Tunggu akumulasi chat organik\n";
    echo "3. Atau AI akan generate generic answer\n";
}
