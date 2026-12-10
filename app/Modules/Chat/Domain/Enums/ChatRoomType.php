<?php

declare(strict_types=1);

namespace App\Modules\Chat\Domain\Enums;

enum ChatRoomType: string
{
    case DIRECT = 'direct';
    case WORKSPACE = 'workspace';
    case PROJECT = 'project';
}
