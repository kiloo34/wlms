<?php

declare(strict_types=1);

namespace App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $chat_room_id
 * @property int $user_id
 * @property string $role
 * @property Carbon|null $last_read_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class ChatParticipantModel extends Model
{
    use HasUuids;

    protected $table = 'chat_participants';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'chat_room_id',
        'user_id',
        'role',
        'last_read_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'last_read_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<ChatRoomModel, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(ChatRoomModel::class, 'chat_room_id');
    }
}
