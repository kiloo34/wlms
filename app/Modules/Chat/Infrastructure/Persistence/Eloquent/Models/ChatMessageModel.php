<?php

declare(strict_types=1);

namespace App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $chat_room_id
 * @property int $sender_id
 * @property string $message
 * @property string $type
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class ChatMessageModel extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'chat_messages';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'chat_room_id',
        'sender_id',
        'message',
        'type',
    ];

    protected $casts = [
        'sender_id' => 'integer',
    ];

    /**
     * @return BelongsTo<ChatRoomModel, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(ChatRoomModel::class, 'chat_room_id');
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'sender_id');
    }

    /**
     * @return HasMany<ChatAttachmentModel, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(ChatAttachmentModel::class, 'chat_message_id');
    }
}
