<?php

declare(strict_types=1);

namespace App\Modules\Chat\Application\Queries;

use App\Modules\Workload\Application\Queries\GetPeopleDirectoryQuery;

final class GetChatUsersQuery
{
    public function __construct(
        private readonly GetPeopleDirectoryQuery $peopleDirectory,
    ) {}

    /**
     * @return array<int, array{id: int, name: string, email: string, employee_id: mixed, org_unit_name: mixed}>
     */
    public function execute(int $currentUserId): array
    {
        return array_values(array_filter(
            $this->peopleDirectory->execute(),
            fn (array $person): bool => $person['id'] !== $currentUserId,
        ));
    }
}
