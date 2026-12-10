<?php

declare(strict_types=1);

namespace App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $chat_message_id
 * @property string $file_path
 * @property string $file_name
 * @property int $file_size
 * @property string $mime_type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class ChatAttachmentModel extends Model
{
    use HasUuids;

    protected $table = 'chat_attachments';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'chat_message_id',
        'file_path',
        'file_name',
        'file_size',
        'mime_type',
    ];

    protected $casts = [
        'file_size' => 'integer',
    ];

    /**
     * @return BelongsTo<ChatMessageModel, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessageModel::class, 'chat_message_id');
    }
}
