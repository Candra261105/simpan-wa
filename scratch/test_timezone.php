<?php
require __DIR__ . '/vendor/autoload.php';

use Carbon\Carbon;

// Mock Laravel config if needed, or just use hardcoded for test
$appTimezone = 'Asia/Jakarta';
date_default_timezone_set($appTimezone);

echo "System Default Timezone: " . date_default_timezone_get() . PHP_EOL;

$ts = '2026-06-06T10:00:00.000Z'; // 10:00 UTC
$parsed = Carbon::parse($ts);

echo "Parsed string ($ts):" . PHP_EOL;
echo " - DateTime: " . $parsed->toDateTimeString() . PHP_EOL;
echo " - Timezone: " . $parsed->timezoneName . PHP_EOL;

$converted = $parsed->copy()->setTimezone($appTimezone);
echo "After setTimezone($appTimezone):" . PHP_EOL;
echo " - DateTime: " . $converted->toDateTimeString() . PHP_EOL;
echo " - Timezone: " . $converted->timezoneName . PHP_EOL;

$now = Carbon::now();
echo "Carbon::now():" . PHP_EOL;
echo " - DateTime: " . $now->toDateTimeString() . PHP_EOL;
echo " - Timezone: " . $now->timezoneName . PHP_EOL;
