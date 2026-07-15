<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\RepeatedQuestionService;
use App\Models\User;
use App\Models\RepeatedQuestion;

$svc = app(RepeatedQuestionService::class);
$user = User::first();

echo "--- Testing RepeatedQuestionService Integration ---\n";
echo "Total Managed Questions: " . RepeatedQuestion::count() . "\n";

$testQuestions = ['Apa itu BPS?', 'Apakah data BPS gratis?', 'Apa itu inflasi menurut BPS?'];

foreach ($testQuestions as $q) {
    echo "\nQuestion: $q\n";
    $ans = $svc->findAnswerForQuestion($user, $q);
    if ($ans) {
        echo "Source: " . $ans['source'] . "\n";
        echo "Answer: " . $ans['answer'] . "\n";
        echo "Score:  " . $ans['score'] . "\n";
    } else {
        echo "Result: NOT FOUND\n";
    }
}
