<?php

use App\Models\RepeatedQuestionStat;
use App\Models\User;
use App\Services\RepeatedQuestionService;

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "--- Verifying 5 Groups of Textual Variations ---\n";

$user = User::where('username', 'admin_provinsi')->first();
$service = app(RepeatedQuestionService::class);

$stats = RepeatedQuestionStat::where('user_id', $user->id)
    ->whereIn('question_sample', [
        'Cara Mengakses Data PDRB',
        'Permintaan Rekomendasi Statistik',
        'Jadwal Rilis Berita Resmi Statistik (BRS)',
        'Prosedur Magang/PKL di BPS Babel',
        'Akses Publikasi "Provinsi Dalam Angka"'
    ])->get();

foreach ($stats as $s) {
    echo "Group: {$s->question_sample}\n";
    echo "Hits: {$s->hit_count}\n";
    
    $variations = $service->sampleVariationsForGroup($user, $s->question_sample, $s->answer_sample);
    
    echo "Textual Variations Found: " . $variations->count() . "\n";
    foreach ($variations as $v) {
        echo "  - {$v}\n";
    }
    echo "-------------------\n";
}

if ($stats->count() === 5) {
    echo "[OK] Successfully found 5 repeated question groups with textual variations.\n";
} else {
    echo "[FAIL] Expected 5 groups, found " . $stats->count() . ".\n";
}
