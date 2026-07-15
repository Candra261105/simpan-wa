<?php

use App\Models\RepeatedQuestionStat;

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "--- Verifying JSON Variations in RepeatedQuestionStat ---\n";

$stats = RepeatedQuestionStat::orderByDesc('hit_count')->limit(10)->get();

foreach ($stats as $s) {
    echo "ID: {$s->id}\n";
    echo "Sample: {$s->question_sample}\n";
    echo "Variations (count: " . count($s->contact_numbers ?? []) . "):\n";
    
    if (is_array($s->contact_numbers)) {
        foreach (array_slice($s->contact_numbers, 0, 5) as $v) {
            echo "  - " . (is_string($v) ? $v : json_encode($v)) . "\n";
        }
        if (count($s->contact_numbers) > 5) {
            echo "  ... and " . (count($s->contact_numbers) - 5) . " more\n";
        }
    } else {
        echo "  [ERROR] contact_numbers is not an array\n";
    }
    echo "-------------------\n";
}

$first = $stats->first();
if ($first && is_array($first->contact_numbers) && count($first->contact_numbers) > 0) {
    $item = $first->contact_numbers[0];
    if (is_string($item) && !preg_match('/^\d+$/', $item)) {
        echo "[OK] Successfully verified that variations are stored as text, not phone numbers.\n";
    } else {
        echo "[WARNING] First variation looks like a number: {$item}\n";
    }
}
