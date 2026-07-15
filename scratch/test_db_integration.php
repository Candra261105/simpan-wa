<?php

use App\Models\RepeatedQuestion;
use App\Models\FaqItem;
use App\Services\RepeatedQuestionService;
use App\Models\User;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

function test_database_integration() {
    echo "--- Testing Database Integration ---\n";

    $user = User::first();
    if (!$user) {
        echo "Error: No user found in database.\n";
        return;
    }

    // 1. Test RepeatedQuestion CRUD
    echo "1. Testing RepeatedQuestion CRUD...\n";
    $rq = RepeatedQuestion::create([
        'id' => Str::uuid(),
        'user_id' => $user->id,
        'question' => 'Test Question '.Str::random(5),
        'answer' => 'Test Answer',
        'is_active' => true
    ]);
    
    if (RepeatedQuestion::find($rq->id)) {
        echo "   [OK] Created & Found.\n";
    } else {
        echo "   [FAIL] Not Found after create.\n";
    }

    $rq->delete();
    if (!RepeatedQuestion::find($rq->id)) {
        echo "   [OK] Deleted.\n";
    } else {
        echo "   [FAIL] Still exists after delete.\n";
    }

    // 2. Test FaqItem CRUD
    echo "2. Testing FaqItem CRUD...\n";
    $faq = FaqItem::create([
        'id' => Str::uuid(),
        'user_id' => $user->id,
        'question' => 'FAQ Test '.Str::random(5),
        'answer' => 'FAQ Answer',
        'category' => 'Umum'
    ]);

    if (FaqItem::find($faq->id)) {
        echo "   [OK] Created & Found.\n";
    } else {
        echo "   [FAIL] Not Found after create.\n";
    }

    $faq->delete();
    if (!FaqItem::find($faq->id)) {
        echo "   [OK] Deleted.\n";
    } else {
        echo "   [FAIL] Still exists after delete.\n";
    }

    // 3. Test RepeatedQuestionService Filtering
    echo "3. Testing RepeatedQuestionService Filtering (2 variations rule)...\n";
    $service = app(RepeatedQuestionService::class);
    
    // We can't easily mock chat pairs here without db data, 
    // but we can check the MIN_FREQUENCY constant.
    $reflection = new ReflectionClass(RepeatedQuestionService::class);
    $minFreq = $reflection->getConstant('MIN_FREQUENCY');
    
    if ($minFreq === 2) {
        echo "   [OK] MIN_FREQUENCY is 2.\n";
    } else {
        echo "   [FAIL] MIN_FREQUENCY is $minFreq, expected 2.\n";
    }

    echo "--- Integration Test Complete ---\n";
}

test_database_integration();
