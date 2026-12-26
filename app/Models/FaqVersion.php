<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Versi / riwayat perubahan FAQ & knowledge item (D6).
 *
 * Alur status: draft → review → published → archived.
 *
 * @property string $id
 * @property string|null $knowledge_item_id
 * @property string $question
 * @property string $answer
 * @property string|null $category
 * @property string|null $wilayah
 * @property int $version
 * @property string $status
 * @property float|null $confidence
 * @property string|null $change_note
 * @property string|null $created_by
 * @property string|null $reviewed_by
 * @property Carbon|null $published_at
 */
class FaqVersion extends Model
{
    use HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_REVIEW = 'review';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected $table = 'faq_versions';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'knowledge_item_id', 'question', 'answer', 'category', 'wilayah',
        'version', 'status', 'confidence', 'change_note', 'created_by',
        'reviewed_by', 'published_at',
    ];

    protected $casts = [
        'version' => 'integer',
        'confidence' => 'float',
        'published_at' => 'datetime',
    ];

    public function knowledgeItem()
    {
        return $this->belongsTo(KnowledgeItem::class, 'knowledge_item_id');
    }
}
