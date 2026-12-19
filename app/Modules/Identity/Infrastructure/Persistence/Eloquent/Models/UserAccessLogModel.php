<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

final class UserAccessLogModel extends Model
{
    use MassPrunable;

    protected $table = 'user_access_logs';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'method',
        'url',
        'route_name',
        'response_code',
        'duration_ms',
        'ip_address',
        'user_agent',
        'referer',
        'session_id',
        'accessed_at',
    ];

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('accessed_at', '<', now()->subDays(365));
    }
}
