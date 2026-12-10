<?php

declare(strict_types=1);

namespace App\Modules\Chat\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $type
 * @property string|null $name
 * @property string|null $context_id
 * @property string|null $direct_pair_key
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class ChatRoomModel extends Model
{
    use HasUuids;

    protected $table = 'chat_rooms';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'type',
        'name',
        'context_id',
        'direct_pair_key',
        'created_by',
    ];

    /**
     * @return HasMany<ChatParticipantModel, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(ChatParticipantModel::class, 'chat_room_id');
    }

    /**
     * @return HasMany<ChatMessageModel, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessageModel::class, 'chat_room_id');
    }
}
