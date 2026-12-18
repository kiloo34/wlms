<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\UseCases\RBAC;

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class BulkCreateUsersCommand
{
    /**
     * @param  array<int, array<string, mixed>>  $userItems
     * @return array<string, mixed>
     */
    public function execute(
        array $userItems,
        string $defaultPassword,
        ?string $defaultOrgUnitId,
        ?string $defaultRoleId,
        bool $skipDuplicates,
    ): array {
        $requestedEmails = [];
        foreach ($userItems as $item) {
            if (! empty($item['email']) && is_string($item['email'])) {
                $requestedEmails[] = strtolower(trim($item['email']));
            }
        }

        $existingEmails = UserModel::whereIn('email', $requestedEmails)
            ->pluck('email')
            ->map(static fn ($e): string => strtolower(trim((string) $e)))
            ->flip()
            ->all();

        $seenInBatch = [];
        $createdUsers = [];
        $skippedUsers = [];

        if (! $skipDuplicates) {
            foreach ($userItems as $idx => $item) {
                $rawEmail = (string) $item['email'];
                $email = strtolower(trim($rawEmail));
                if (isset($existingEmails[$email]) || isset($seenInBatch[$email])) {
                    return [
                        'duplicate_error' => [
                            'message' => "Email '{$rawEmail}' already exists or is duplicated in list.",
                            'errors' => [
                                "users.{$idx}.email" => ["Email '{$rawEmail}' already exists."],
                            ],
                        ],
                    ];
                }
                $seenInBatch[$email] = true;
            }
            $seenInBatch = [];
        }

        DB::transaction(static function () use (
            $userItems,
            $defaultPassword,
            $defaultOrgUnitId,
            $defaultRoleId,
            $skipDuplicates,
            $existingEmails,
            &$seenInBatch,
            &$createdUsers,
            &$skippedUsers
        ): void {
            foreach ($userItems as $item) {
                $rawEmail = (string) $item['email'];
                $email = strtolower(trim($rawEmail));

                if (isset($existingEmails[$email]) && $skipDuplicates) {
                    $skippedUsers[] = [
                        'email' => $rawEmail,
                        'reason' => 'Already exists in database',
                    ];

                    continue;
                }

                if (isset($seenInBatch[$email]) && $skipDuplicates) {
                    $skippedUsers[] = [
                        'email' => $rawEmail,
                        'reason' => 'Duplicate in input batch',
                    ];

                    continue;
                }

                $seenInBatch[$email] = true;

                $password = ! empty($item['password']) ? (string) $item['password'] : $defaultPassword;
                $orgUnitId = ! empty($item['org_unit_id']) ? (string) $item['org_unit_id'] : $defaultOrgUnitId;
                $roleId = ! empty($item['role_id']) ? (string) $item['role_id'] : $defaultRoleId;

                $user = UserModel::create([
                    'uuid' => Str::uuid()->toString(),
                    'name' => trim((string) $item['name']),
                    'email' => $email,
                    'password' => Hash::make($password),
                    'org_unit_id' => $orgUnitId,
                ]);

                if ($roleId !== null && $roleId !== '') {
                    DB::table('user_roles')->insert([
                        'id' => Str::uuid()->toString(),
                        'user_id' => $user->id,
                        'role_id' => $roleId,
                        'context_type' => 'GLOBAL',
                        'context_id' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $createdUsers[] = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ];
            }
        });

        return [
            'data' => [
                'total_requested' => count($userItems),
                'created_count' => count($createdUsers),
                'skipped_count' => count($skippedUsers),
                'created_users' => $createdUsers,
                'skipped_users' => $skippedUsers,
            ],
        ];
    }
}
