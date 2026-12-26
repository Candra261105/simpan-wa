<?php

namespace App\Models;

use App\Casts\DeterministicEncrypted;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Riwayat penggunaan template balasan (E5).
 *
 * @property int $id
 * @property int $template_id
 * @property string|null $user_id
 * @property string|null $chat_id
 * @property string|null $contact_number
 * @property array|null $variables
 * @property Carbon|null $used_at
 */
class TemplateUsage extends Model
{
    protected $table = 'template_usages';

    public $timestamps = false;

    protected $fillable = [
        'template_id', 'user_id', 'chat_id', 'contact_number', 'variables', 'used_at',
    ];

    protected $casts = [
        'contact_number' => DeterministicEncrypted::class,
        'variables' => 'encrypted:array',
        'used_at' => 'datetime',
    ];

    public function template()
    {
        return $this->belongsTo(ChatTemplate::class, 'template_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function chat()
    {
        return $this->belongsTo(Chat::class, 'chat_id');
    }
}
