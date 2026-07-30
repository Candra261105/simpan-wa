<?php

/**
 * TEST AI MATCHING - Debug Script
 * Untuk test kenapa saran AI tidak muncul
 */

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\KnowledgeItem;
use App\Models\User;
use App\Models\Chat;
use Illuminate\Support\Facades\DB;

echo "\n===========================================\n";
echo "TEST AI MATCHING - DEBUG SCRIPT\n";
echo "===========================================\n\n";

// Input test question
echo "Masukkan pertanyaan untuk ditest: ";
$question = trim(fgets(STDIN));

if (empty($question)) {
    die("❌ Pertanyaan tidak boleh kosong!\n");
}

// Pilih wilayah
echo "\nMasukkan wilayah (enter untuk skip): ";
$wilayah = trim(fgets(STDIN));
if (empty($wilayah)) {
    $wilayah = 'BPS Provinsi Kepulauan Bangka Belitung';
}

echo "\n📝 Testing Question: {$question}\n";
echo "📍 Wilayah: {$wilayah}\n\n";

// Normalize function
function normalize($text) {
    $text = mb_strtolower($text);
    $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
    $text = preg_replace('/\s+/', ' ', $text);
    return trim($text);
}

// Similarity function
function similarityScore($a, $b) {
    if ($a === '' || $b === '') return 0.0;
    if ($a === $b) return 1.0;

    similar_text($a, $b, $percent);
    $score1 = $percent / 100;

    $wordsA = array_filter(explode(' ', $a), fn($w) => mb_strlen($w) >= 3);
    $wordsB = array_filter(explode(' ', $b), fn($w) => mb_strlen($w) >= 3);

    $score2 = 0.0;
    if (count($wordsA) > 0) {
        $overlap = count(array_intersect($wordsA, $wordsB)) / count($wordsA);
        $score2 = $overlap;
    }

    $score3 = 0.0;
    $maxLen = max(strlen($a), strlen($b));
    if ($maxLen > 0 && $maxLen <= 255) {
        $distance = levenshtein($a, $b);
        $score3 = 1 - ($distance / $maxLen);
    }

    $score4 = 0.0;
    if (strlen($a) >= 10 && strlen($b) >= 10) {
        if (stripos($a, $b) !== false || stripos($b, $a) !== false) {
            $score4 = 0.7;
        }
    }

    return max(
        $score1 * 0.3 + $score2 * 0.4 + $score3 * 0.2 + $score4 * 0.1,
        $score2,
        $score4
    );
}

$normalized = normalize($question);

// TEST 1: Knowledge Base
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "TEST 1: KNOWLEDGE BASE\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

$knowledge = KnowledgeItem::where('is_active', true)
    ->where(function($q) use ($wilayah) {
        $q->where('wilayah', $wilayah)
          ->orWhere('wilayah', 'Semua Wilayah')
          ->orWhereNull('wilayah');
    })
    ->get(['question', 'answer', 'keywords']);

echo "Total Knowledge Items: " . $knowledge->count() . "\n\n";

if ($knowledge->count() > 0) {
    $scores = [];
    foreach ($knowledge as $item) {
        $score = similarityScore($normalized, normalize($item->question));
        $scores[] = [
            'question' => $item->question,
            'score' => $score,
            'answer' => substr($item->answer, 0, 100) . '...',
        ];
    }

    usort($scores, fn($a, $b) => $b['score'] <=> $a['score']);

    echo "Top 5 Matches:\n";
    foreach (array_slice($scores, 0, 5) as $i => $match) {
        $status = $match['score'] >= 0.35 ? '✅' : '❌';
        echo sprintf(
            "%d. %s Score: %.3f | Q: %s\n",
            $i + 1,
            $status,
            $match['score'],
            substr($match['question'], 0, 80)
        );
    }

    $best = $scores[0];
    if ($best['score'] >= 0.35) {
        echo "\n✅ MATCH FOUND (threshold: 0.35)!\n";
        echo "Answer: " . $best['answer'] . "\n";
    } else {
        echo "\n❌ NO MATCH (best score: " . round($best['score'], 3) . " < 0.35)\n";
    }
} else {
    echo "❌ Knowledge Base kosong!\n";
}

// TEST 2: Repeated Questions
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "TEST 2: REPEATED QUESTIONS\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

$user = User::where('wilayah', $wilayah)->first();
if ($user) {
    $repeatedService = app(\App\Services\RepeatedQuestionService::class);
    $result = $repeatedService->findAnswerForQuestion($user, $question);
    
    if ($result) {
        echo "✅ MATCH FOUND!\n";
        echo "Score: " . $result['score'] . "\n";
        echo "Source: " . $result['source'] . "\n";
        echo "Answer: " . substr($result['answer'], 0, 100) . "...\n";
    } else {
        echo "❌ NO MATCH in repeated questions\n";
    }
} else {
    echo "❌ User tidak ditemukan untuk wilayah: {$wilayah}\n";
}

// TEST 3: Chat History
echo "\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
echo "TEST 3: CHAT HISTORY\n";
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

$pairs = DB::table('chats as q')
    ->join('chats as a', function($join) {
        $join->on('q.contact_number', '=', 'a.contact_number')
             ->whereRaw('a.timestamp > q.timestamp')
             ->whereRaw('a.timestamp <= DATE_ADD(q.timestamp, INTERVAL 30 MINUTE)');
    })
    ->where('q.direction', 'inbound')
    ->where('a.direction', 'outbound')
    ->where('q.wilayah', $wilayah)
    ->where('q.timestamp', '>=', now()->subMonths(3))
    ->whereNotNull('a.message')
    ->where(DB::raw('LENGTH(a.message)'), '>=', 20)
    ->select('q.message as question', 'a.message as answer')
    ->limit(50)
    ->get();

echo "Total Chat Pairs (last 3 months): " . $pairs->count() . "\n\n";

if ($pairs->count() > 0) {
    $scores = [];
    foreach ($pairs as $pair) {
        $score = similarityScore($normalized, normalize($pair->question));
        $scores[] = [
            'question' => $pair->question,
            'score' => $score,
            'answer' => substr($pair->answer, 0, 100) . '...',
        ];
    }

    usort($scores, fn($a, $b) => $b['score'] <=> $a['score']);

    echo "Top 5 Matches:\n";
    foreach (array_slice($scores, 0, 5) as $i => $match) {
        $status = $match['score'] >= 0.40 ? '✅' : '❌';
        echo sprintf(
            "%d. %s Score: %.3f | Q: %s\n",
            $i + 1,
            $status,
            $match['score'],
            substr($match['question'], 0, 80)
        );
    }

    $best = $scores[0];
    if ($best['score'] >= 0.40) {
        echo "\n✅ MATCH FOUND (threshold: 0.40)!\n";
        echo "Answer: " . $best['answer'] . "\n";
    } else {
        echo "\n❌ NO MATCH (best score: " . round($best['score'], 3) . " < 0.40)\n";
    }
} else {
    echo "❌ Chat history kosong!\n";
}

echo "\n===========================================\n";
echo "TEST SELESAI\n";
echo "===========================================\n\n";

echo "💡 TIPS:\n";
echo "- Jika semua test ❌, berarti tidak ada data di database\n";
echo "- Jika score rendah, tambahkan data ke knowledge_items\n";
echo "- Threshold: KB=0.35, Repeated=0.38, Chat=0.40\n";
echo "- Check logs: storage/logs/laravel.log\n\n";
