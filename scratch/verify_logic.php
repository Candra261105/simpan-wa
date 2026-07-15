<?php
require_once __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\User;
use App\Models\BotMenu;
use App\Models\OfficialAnswer;
use App\Models\AutoReply;

$provinceAdmin = User::where('username', 'admin_provinsi')->first();
$kabkotaAdmin = User::where('username', 'admin_beltim')->first();

echo "--- TESTING PERMISSIONS ---\n";
echo "Province User: {$provinceAdmin->username} (Wilayah: {$provinceAdmin->wilayah})\n";
echo "Kabkota User: {$kabkotaAdmin->username} (Wilayah: {$kabkotaAdmin->wilayah})\n\n";

// 1. BotMenu Test
echo "[BotMenu Test]\n";
$rootMenu = BotMenu::whereNull('parent_id')->first();
if ($rootMenu) {
    echo "Menu: {$rootMenu->title} (Prov: {$rootMenu->province_id}, Reg: {$rootMenu->regency_id})\n";
    echo "  Province can manage? " . ($rootMenu->canBeManagedBy($provinceAdmin) ? "YES" : "NO") . "\n";
    echo "  Kabkota can manage? " . ($rootMenu->canBeManagedBy($kabkotaAdmin) ? "YES" : "NO") . "\n";
}

// 2. OfficialAnswer Test
echo "\n[OfficialAnswer Test]\n";
$ans = OfficialAnswer::first();
if (!$ans) {
    echo "Creating dummy OfficialAnswer for testing...\n";
    $ans = OfficialAnswer::create([
        'id' => \Illuminate\Support\Str::uuid(),
        'pertanyaan' => 'Test Pertanyaan',
        'jawaban' => 'Test Jawaban',
        'user_id' => $kabkotaAdmin->id,
        'is_active' => true
    ]);
}
$owner = $ans->user;
echo "Answer: " . substr($ans->pertanyaan, 0, 30) . "... (Owner: " . ($owner ? $owner->username : 'System') . ")\n";
echo "  Province can manage? " . ($ans->canBeManagedBy($provinceAdmin) ? "YES" : "NO") . "\n";
echo "  Kabkota can manage? " . ($ans->canBeManagedBy($kabkotaAdmin) ? "YES" : "NO") . "\n";

// 3. AutoReply Test
echo "\n[AutoReply Test]\n";
$ar = AutoReply::first();
if (!$ar) {
    echo "Creating dummy AutoReply for testing...\n";
    $ar = AutoReply::create([
        'id' => \Illuminate\Support\Str::uuid(),
        'pertanyaan' => 'Halo',
        'jawaban' => 'Hai',
        'user_id' => $provinceAdmin->id,
        'is_active' => true
    ]);
}
$owner = $ar->user;
echo "AutoReply: {$ar->pertanyaan} (Owner: " . ($owner ? $owner->username : 'System') . ")\n";
echo "  Province can manage? " . ($ar->canBeManagedBy($provinceAdmin) ? "YES" : "NO") . "\n";
echo "  Kabkota can manage? " . ($ar->canBeManagedBy($kabkotaAdmin) ? "YES" : "NO") . "\n";

// Clean up dummy data if needed, but for now we keep it to see in UI if we want
// $ans->delete();
// $ar->delete();
