<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$cols = DB::select('DESCRIBE knowledge_items');
echo "Columns in knowledge_items:\n";
echo str_repeat('=', 50) . "\n";
foreach($cols as $c) {
    echo $c->Field . " (" . $c->Type . ")\n";
}
