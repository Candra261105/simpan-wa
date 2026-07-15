<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\RepeatedQuestionService;
use App\Models\User;
use App\Models\RepeatedQuestion;
use App\Http\Controllers\Api\FaqController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

$svc = app(RepeatedQuestionService::class);
$user = User::first();
Auth::login($user); // Authenticate for controller

echo "--- Testing Grouping Rules (MIN_FREQUENCY = 2) ---\n";

// Cleanup old tests
RepeatedQuestion::where('question', 'Test Question Frequency')->delete();

// 1. Create a test question with hit_count = 1
$q = RepeatedQuestion::create([
    'user_id' => $user->id,
    'question' => 'Test Question Frequency',
    'answer' => 'Test Answer Frequency',
    'hit_count' => 1,
    'is_active' => true
]);

$items = $svc->collectForUser($user, date('Y'));
$found = $items->where('question', 'Test Question Frequency');
echo "Hit Count 1 - Items found: " . $found->count() . "\n";
if ($found->count() > 0) {
    echo "Found Sources: " . $found->pluck('source')->implode(', ') . "\n";
}
echo "Hit Count 1 - Found in Dashboard: " . ($found->count() > 0 ? "YES (FAIL)" : "NO (SUCCESS)") . "\n";

// 2. Update hit_count = 2
$q->update(['hit_count' => 2]);
$items = $svc->collectForUser($user, date('Y'));
$found = $items->where('question', 'Test Question Frequency');
echo "Hit Count 2 - Found in Dashboard: " . ($found->count() > 0 ? "YES (SUCCESS)" : "NO (FAIL)") . "\n";

echo "\n--- Testing FaqController@destroy for RepeatedQuestion ---\n";

$controller = app(FaqController::class);
$request = new Request();
$response = $controller->destroy($q->id, $request);

$exists = RepeatedQuestion::find($q->id);
echo "Deletion Success: " . (!$exists ? "YES (SUCCESS)" : "NO (FAIL)") . "\n";

if (!$exists) {
    echo "Record deleted correctly from repeated_questions table.\n";
} else {
    echo "Record still exists. ID: " . $q->id . "\n";
}
