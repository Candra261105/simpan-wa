<?php

use App\Models\RepeatedQuestionStat;

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "--- Verifying Repeated Question Variations ---\n";

$stats = RepeatedQuestionStat::orderBy('hit_count')->get();

foreach ($stats as $s) {
    echo "Question: {$s->question_sample}\n";
    echo "Frequency (Hit): {$s->hit_count}\n";
    echo "Variations (Contact): {$s->contact_count}\n";
    echo "Contacts: " . implode(', ', $s->contact_numbers ?? []) . "\n";
    echo "-------------------\n";
}

if ($stats->count() >= 3) {
    echo "[OK] Successfully found " . $stats->count() . " repeated question groups.\n";
} else {
    echo "[FAIL] Expected at least 3 groups, found " . $stats->count() . ".\n";
}
