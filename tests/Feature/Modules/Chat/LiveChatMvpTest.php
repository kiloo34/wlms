<?php

declare(strict_types=1);

use App\Modules\Chat\Infrastructure\Broadcasting\ChatMessageSent;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatRoomRead;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatRoomUpdated;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function seedChatFixture(): array
{
    $bankUnitId = (string) Str::uuid();
    $miiUnitId = (string) Str::uuid();
    $outsiderUnitId = (string) Str::uuid();

    $bankUser = UserModel::factory()->create(['name' => 'Andi Bank Jatim', 'org_unit_id' => $bankUnitId, 'status' => 'ACTIVE']);
    $miiUser = UserModel::factory()->create(['name' => 'Sari MII', 'org_unit_id' => $miiUnitId, 'status' => 'ACTIVE']);
    $outsiderUser = UserModel::factory()->create(['name' => 'Deni Outsider', 'org_unit_id' => $outsiderUnitId, 'status' => 'ACTIVE']);
    $inactiveUser = UserModel::factory()->create(['name' => 'Inactive Staff', 'org_unit_id' => $bankUnitId, 'status' => 'INACTIVE']);

    $workspaceId = (string) Str::uuid();
    DB::table('workspaces')->insert([
        'id' => $workspaceId,
        'owner_group_id' => $bankUnitId,
        'name' => 'Bank Jatim Core',
        'status' => 'ACTIVE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ([$bankUser, $miiUser] as $member) {
        DB::table('workspace_members')->insert([
            'workspace_id' => $workspaceId,
            'user_id' => $member->id,
            'role' => 'member',
            'daily_capacity_hours' => 8,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $projectId = (string) Str::uuid();
    DB::table('projects')->insert([
        'id' => $projectId,
        'workspace_id' => $workspaceId,
        'key' => 'BJTM',
        'name' => 'Modernisasi WLMS',
        'status' => 'ACTIVE',
        'lead_id' => $bankUser->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [$bankUser, $miiUser, $outsiderUser, $inactiveUser, $workspaceId, $projectId];
}

test('authenticated user can access /chat page and direct chat is idempotent and isolated from outsiders', function () {
    [$bankUser, $miiUser, $outsiderUser, $inactiveUser] = seedChatFixture();

    $this->get('/chat')->assertRedirect('/login');
    $this->actingAs($bankUser)->get('/chat')->assertStatus(200);

    // Self-chat dan inactive target ditolak
    $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $bankUser->id])
        ->assertStatus(422);

    $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $inactiveUser->id])
        ->assertStatus(422);

    // Buat room direct pertama kali -> 201
    $first = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $miiUser->id]);
    $first->assertStatus(201)
        ->assertJsonPath('data.type', 'direct')
        ->assertJsonPath('data.name', 'Sari MII');

    $roomId = (string) $first->json('data.id');

    // Inisiasi ulang dari pihak lawan -> 200 dengan room id sama
    $second = $this->actingAs($miiUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $bankUser->id]);
    $second->assertStatus(200)
        ->assertJsonPath('data.id', $roomId)
        ->assertJsonPath('data.name', 'Andi Bank Jatim');

    // Outsider ditolak akses baca, kirim, maupun mark-read
    $this->actingAs($outsiderUser)->getJson("/api/chat/rooms/{$roomId}/messages")->assertStatus(403);
    $this->actingAs($outsiderUser)->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Intip'])->assertStatus(403);
    $this->actingAs($outsiderUser)->postJson("/api/chat/rooms/{$roomId}/read")->assertStatus(403);
});

test('workspace and project context rooms enforce zero-trust WorkloadAccessChecker isolation', function () {
    [$bankUser, $miiUser, $outsiderUser, , $workspaceId, $projectId] = seedChatFixture();

    // Contexts hanya menampilkan workspace/project milik user terkait
    $outsiderContexts = $this->actingAs($outsiderUser)->getJson('/api/chat/contexts')->assertStatus(200);
    expect($outsiderContexts->json('data.workspaces'))->toBe([])
        ->and($outsiderContexts->json('data.projects'))->toBe([]);

    // Outsider ditolak membuka context room workspace / project
    $this->actingAs($outsiderUser)->postJson('/api/chat/rooms/context', [
        'type' => 'workspace',
        'context_id' => $workspaceId,
    ])->assertStatus(403);

    $this->actingAs($outsiderUser)->postJson('/api/chat/rooms/context', [
        'type' => 'project',
        'context_id' => $projectId,
    ])->assertStatus(403);

    // Member (MII vendor di workspace Bank Jatim) bisa membuka project room
    $projRes = $this->actingAs($miiUser)->postJson('/api/chat/rooms/context', [
        'type' => 'project',
        'context_id' => $projectId,
    ]);
    $projRes->assertStatus(201)->assertJsonPath('data.type', 'project');
    $roomId = (string) $projRes->json('data.id');

    // Sesama member (Bank Jatim) melihat room tersebut dan bisa mengirim pesan
    $rooms = $this->actingAs($bankUser)->getJson('/api/chat/rooms')->assertStatus(200);
    expect(collect($rooms->json('data'))->pluck('id')->all())->toContain($roomId);

    $this->actingAs($bankUser)
        ->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Update sprint siap'])
        ->assertStatus(201)
        ->assertJsonPath('data.message', 'Update sprint siap');

    // Outsider tetap ditolak mengakses room & pesannya
    $this->actingAs($outsiderUser)->getJson("/api/chat/rooms/{$roomId}/messages")->assertStatus(403);
    $this->actingAs($outsiderUser)->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Hacked'])->assertStatus(403);
});

test('sending message updates unread count, marks read cleanly, and dispatches ID-only broadcasts', function () {
    [$bankUser, $miiUser] = seedChatFixture();

    $roomRes = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $miiUser->id])
        ->assertStatus(201);
    $roomId = (string) $roomRes->json('data.id');

    Event::fake([ChatMessageSent::class, ChatRoomUpdated::class]);

    $this->travel(2)->seconds();

    $sendRes = $this->actingAs($bankUser)
        ->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Halo tim MII']);
    $sendRes->assertStatus(201);
    $messageId = (string) $sendRes->json('data.id');

    Event::assertDispatched(ChatMessageSent::class, function (ChatMessageSent $e) use ($roomId, $messageId, $bankUser): bool {
        $payload = $e->broadcastWith();

        return $e instanceof ShouldBroadcast
            && $e instanceof ShouldBroadcastNow
            && $e instanceof ShouldDispatchAfterCommit
            && $e->broadcastAs() === 'chat.message.sent'
            && $payload === [
                'room_id' => $roomId,
                'message_id' => $messageId,
                'sender_id' => (int) $bankUser->id,
            ]
            && ! array_key_exists('message', $payload);
    });

    Event::assertDispatched(ChatRoomUpdated::class, function (ChatRoomUpdated $e) use ($miiUser, $roomId, $messageId): bool {
        return $e instanceof ShouldBroadcast
            && $e instanceof ShouldBroadcastNow
            && $e instanceof ShouldDispatchAfterCommit
            && $e->userId === (int) $miiUser->id
            && $e->broadcastAs() === 'chat.room.updated'
            && $e->broadcastWith() === [
                'room_id' => $roomId,
                'message_id' => $messageId,
            ];
    });

    // Penerima melihat unread_count = 1
    $miiRooms = $this->actingAs($miiUser)->getJson('/api/chat/rooms')->assertStatus(200);
    $targetRoom = collect($miiRooms->json('data'))->firstWhere('id', $roomId);
    expect($targetRoom['unread_count'])->toBe(1);

    // Setelah mark-read -> unread_count kembali 0
    $this->actingAs($miiUser)->postJson("/api/chat/rooms/{$roomId}/read")->assertStatus(200);

    $miiRoomsAfter = $this->actingAs($miiUser)->getJson('/api/chat/rooms')->assertStatus(200);
    $targetRoomAfter = collect($miiRoomsAfter->json('data'))->firstWhere('id', $roomId);
    expect($targetRoomAfter['unread_count'])->toBe(0);
});

test('chat presence channel authorizes room participants/members and denies outsiders', function () {
    [$bankUser, $miiUser, $outsiderUser, , $workspaceId] = seedChatFixture();

    $wsRes = $this->actingAs($bankUser)->postJson('/api/chat/rooms/context', [
        'type' => 'workspace',
        'context_id' => $workspaceId,
    ])->assertStatus(201);
    $wsRoomId = (string) $wsRes->json('data.id');

    $channels = Broadcast::getChannels();
    $callback = $channels->get('chat.room.{roomId}');

    expect($callback)->not->toBeNull()
        ->and($callback($miiUser, $wsRoomId))->toBe([
            'id' => (int) $miiUser->id,
            'name' => 'Sari MII',
        ])
        ->and($callback($outsiderUser, $wsRoomId))->toBeFalse();
});

test('room members can upload and download valid chat attachments while disallowed files and outsiders are blocked', function () {
    Storage::fake();
    [$bankUser, $miiUser, $outsiderUser] = seedChatFixture();

    $roomRes = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $miiUser->id])
        ->assertStatus(201);
    $roomId = (string) $roomRes->json('data.id');

    // Disallowed extension -> 422
    $badFile = UploadedFile::fake()->create('malware.exe', 100, 'application/octet-stream');
    $this->actingAs($bankUser)
        ->post("/api/chat/rooms/{$roomId}/attachments", ['file' => $badFile])
        ->assertStatus(422);

    // Oversized file (> 5 MB default) -> 422
    $hugeFile = UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf');
    $this->actingAs($bankUser)
        ->post("/api/chat/rooms/{$roomId}/attachments", ['file' => $hugeFile])
        ->assertStatus(422);

    // Outsider upload -> 403
    $outsiderFile = UploadedFile::fake()->create('note.pdf', 10, 'application/pdf');
    $this->actingAs($outsiderUser)
        ->post("/api/chat/rooms/{$roomId}/attachments", ['file' => $outsiderFile])
        ->assertStatus(403);

    Event::fake([ChatMessageSent::class, ChatRoomUpdated::class]);

    $validFile = UploadedFile::fake()->createWithContent('spec-uji.pdf', '%PDF-1.4 content');
    $uploadRes = $this->actingAs($bankUser)
        ->post("/api/chat/rooms/{$roomId}/attachments", [
            'file' => $validFile,
            'message' => 'Dokumen spesifikasi',
        ]);

    $uploadRes->assertStatus(201)
        ->assertJsonPath('data.type', 'file')
        ->assertJsonPath('data.message', 'Dokumen spesifikasi')
        ->assertJsonPath('data.attachments.0.file_name', 'spec-uji.pdf');

    $attachmentId = (string) $uploadRes->json('data.attachments.0.id');
    $downloadUrl = (string) $uploadRes->json('data.attachments.0.download_url');
    expect($downloadUrl)->toBe("/api/chat/attachments/{$attachmentId}/download");

    Event::assertDispatched(ChatMessageSent::class);
    Event::assertDispatched(ChatRoomUpdated::class);

    // Peer (MII) bisa download lampiran
    $downloadRes = $this->actingAs($miiUser)->get($downloadUrl);
    $downloadRes->assertStatus(200);
    expect($downloadRes->streamedContent())->toBe('%PDF-1.4 content');

    // Outsider ditolak download
    $this->actingAs($outsiderUser)->get($downloadUrl)->assertStatus(403);
});

test('room messages support cursor pagination for loading older messages', function () {
    [$bankUser, $miiUser] = seedChatFixture();

    $roomRes = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $miiUser->id])
        ->assertStatus(201);
    $roomId = (string) $roomRes->json('data.id');

    $this->actingAs($bankUser)->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Pesan 1'])->assertStatus(201);
    $this->travel(1)->seconds();
    $this->actingAs($miiUser)->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Pesan 2'])->assertStatus(201);
    $this->travel(1)->seconds();
    $this->actingAs($bankUser)->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Pesan 3'])->assertStatus(201);

    $page1 = $this->actingAs($bankUser)->getJson("/api/chat/rooms/{$roomId}/messages?limit=2")->assertStatus(200);
    $page1->assertJsonPath('meta.has_more', true)
        ->assertJsonPath('data.0.message', 'Pesan 2')
        ->assertJsonPath('data.1.message', 'Pesan 3');

    $before = (string) $page1->json('data.0.created_at');
    $page2 = $this->actingAs($bankUser)->getJson("/api/chat/rooms/{$roomId}/messages?limit=2&before=".urlencode($before))->assertStatus(200);
    $page2->assertJsonPath('meta.has_more', false)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.message', 'Pesan 1');
});

test('zero-access outsider receives empty room list even when other rooms and messages exist', function () {
    [$bankUser, $miiUser, $outsiderUser, , $workspaceId, $projectId] = seedChatFixture();

    $directRoom = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $miiUser->id])
        ->assertStatus(201);
    $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/'.$directRoom->json('data.id').'/messages', ['message' => 'Rahasia Bank Jatim'])
        ->assertStatus(201);

    $wsRoom = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/context', ['type' => 'workspace', 'context_id' => $workspaceId])
        ->assertStatus(201);
    $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/'.$wsRoom->json('data.id').'/messages', ['message' => 'Diskusi Workspace'])
        ->assertStatus(201);

    $projRoom = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/context', ['type' => 'project', 'context_id' => $projectId])
        ->assertStatus(201);
    $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/'.$projRoom->json('data.id').'/messages', ['message' => 'Diskusi Project'])
        ->assertStatus(201);

    $outsiderRooms = $this->actingAs($outsiderUser)->getJson('/api/chat/rooms')->assertStatus(200);
    expect($outsiderRooms->json('data'))->toBe([]);
});

test('room list aggregates ignore soft-deleted messages and keep query count bounded across many contexts', function () {
    [$bankUser, $miiUser, , , $workspaceId] = seedChatFixture();

    $directRoom = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $miiUser->id])
        ->assertStatus(201);
    $directRoomId = (string) $directRoom->json('data.id');

    $wsRoom = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/context', ['type' => 'workspace', 'context_id' => $workspaceId])
        ->assertStatus(201);
    $wsRoomId = (string) $wsRoom->json('data.id');

    $this->travel(1)->seconds();

    // Kirim pesan valid lalu pesan lebih baru yang di-soft-delete -> last_message & unread harus pakai pesan valid.
    $this->actingAs($bankUser)
        ->postJson("/api/chat/rooms/{$directRoomId}/messages", ['message' => 'Pesan valid 1'])
        ->assertStatus(201);
    $this->travel(1)->seconds();
    $deletedMsgRes = $this->actingAs($bankUser)
        ->postJson("/api/chat/rooms/{$directRoomId}/messages", ['message' => 'Pesan dihapus'])
        ->assertStatus(201);
    $deletedMsgId = (string) $deletedMsgRes->json('data.id');
    DB::table('chat_messages')->where('id', $deletedMsgId)->update(['deleted_at' => now()]);

    $this->actingAs($bankUser)
        ->postJson("/api/chat/rooms/{$wsRoomId}/messages", ['message' => 'Update workspace'])
        ->assertStatus(201);

    // Tambah 12 workspace & 12 project tambahan untuk memastikan query tetap O(1), bukan N+1.
    for ($i = 1; $i <= 12; $i++) {
        $extraWsId = (string) Str::uuid();
        DB::table('workspaces')->insert([
            'id' => $extraWsId,
            'owner_group_id' => (string) Str::uuid(),
            'name' => "Extra WS {$i}",
            'status' => 'ACTIVE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_members')->insert([
            'workspace_id' => $extraWsId,
            'user_id' => $miiUser->id,
            'role' => 'member',
            'daily_capacity_hours' => 8,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('projects')->insert([
            'id' => (string) Str::uuid(),
            'workspace_id' => $extraWsId,
            'key' => "EX{$i}",
            'name' => "Extra Project {$i}",
            'status' => 'ACTIVE',
            'lead_id' => $miiUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $roomsRes = $this->actingAs($miiUser)->getJson('/api/chat/rooms')->assertStatus(200);
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    $roomsById = collect($roomsRes->json('data'))->keyBy('id');
    expect($roomsById->get($directRoomId)['last_message']['message'])->toBe('Pesan valid 1')
        ->and($roomsById->get($directRoomId)['unread_count'])->toBe(1)
        ->and($roomsById->get($wsRoomId)['unread_count'])->toBe(1)
        ->and($queryCount)->toBeLessThanOrEqual(25);
});

test('archived workspaces and projects in archived workspaces are excluded from chat contexts and rooms', function () {
    [$bankUser] = seedChatFixture();

    $archivedWsId = (string) Str::uuid();
    DB::table('workspaces')->insert([
        'id' => $archivedWsId,
        'owner_group_id' => $bankUser->org_unit_id,
        'name' => 'Archived Core',
        'status' => 'ARCHIVED',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('workspace_members')->insert([
        'workspace_id' => $archivedWsId,
        'user_id' => $bankUser->id,
        'role' => 'member',
        'daily_capacity_hours' => 8,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $projectInArchivedWsId = (string) Str::uuid();
    DB::table('projects')->insert([
        'id' => $projectInArchivedWsId,
        'workspace_id' => $archivedWsId,
        'key' => 'ARCH',
        'name' => 'Project Di Workspace Arsip',
        'status' => 'ACTIVE',
        'lead_id' => $bankUser->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Pre-existing room untuk workspace yang kini diarsipkan tidak boleh ikut muncul.
    DB::table('chat_rooms')->insert([
        'id' => (string) Str::uuid(),
        'type' => 'workspace',
        'name' => 'Archived Core',
        'context_id' => $archivedWsId,
        'direct_pair_key' => null,
        'created_by' => $bankUser->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $contextsRes = $this->actingAs($bankUser)->getJson('/api/chat/contexts')->assertStatus(200);
    expect(collect($contextsRes->json('data.workspaces'))->pluck('id')->all())->not->toContain($archivedWsId)
        ->and(collect($contextsRes->json('data.projects'))->pluck('id')->all())->not->toContain($projectInArchivedWsId);

    $roomsRes = $this->actingAs($bankUser)->getJson('/api/chat/rooms')->assertStatus(200);
    expect(collect($roomsRes->json('data'))->pluck('context_id')->all())->not->toContain($archivedWsId);
});

test('upload rejects disguised PHP or HTML payloads even with allowed extension', function () {
    Storage::fake();
    [$bankUser, $miiUser] = seedChatFixture();

    $roomRes = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $miiUser->id])
        ->assertStatus(201);
    $roomId = (string) $roomRes->json('data.id');

    $phpAsPdf = UploadedFile::fake()->createWithContent('exploit.pdf', '<?php echo "pwned";');
    $this->actingAs($bankUser)
        ->post("/api/chat/rooms/{$roomId}/attachments", ['file' => $phpAsPdf])
        ->assertStatus(422);

    $htmlAsPdf = UploadedFile::fake()->createWithContent('xss.pdf', '<html><script>alert(1)</script></html>');
    $this->actingAs($bankUser)
        ->post("/api/chat/rooms/{$roomId}/attachments", ['file' => $htmlAsPdf])
        ->assertStatus(422);
});

test('cursor pagination with before_id preserves all messages created in the same second', function () {
    [$bankUser, $miiUser] = seedChatFixture();

    $roomRes = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $miiUser->id])
        ->assertStatus(201);
    $roomId = (string) $roomRes->json('data.id');

    Carbon::setTestNow('2026-12-10 10:00:00');
    try {
        $this->actingAs($bankUser)->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Burst 1'])->assertStatus(201);
        $this->actingAs($miiUser)->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Burst 2'])->assertStatus(201);
        $this->actingAs($bankUser)->postJson("/api/chat/rooms/{$roomId}/messages", ['message' => 'Burst 3'])->assertStatus(201);

        $page1 = $this->actingAs($bankUser)->getJson("/api/chat/rooms/{$roomId}/messages?limit=2")->assertStatus(200);
        $page1->assertJsonPath('meta.has_more', true)
            ->assertJsonCount(2, 'data');

        $oldestInPage1 = $page1->json('data.0');
        $page2 = $this->actingAs($bankUser)
            ->getJson("/api/chat/rooms/{$roomId}/messages?limit=2&before=".urlencode((string) $oldestInPage1['created_at']).'&before_id='.$oldestInPage1['id'])
            ->assertStatus(200);

        $page2->assertJsonPath('meta.has_more', false)
            ->assertJsonCount(1, 'data');

        $allTexts = collect($page2->json('data'))
            ->merge($page1->json('data'))
            ->pluck('message')
            ->all();

        expect($allTexts)->toHaveCount(3)
            ->and(array_unique($allTexts))->toHaveCount(3)
            ->and($allTexts)->toContain('Burst 1', 'Burst 2', 'Burst 3');
    } finally {
        Carbon::setTestNow();
    }
});

test('workspace room message dispatches ChatRoomUpdated to members who have not sent a message yet', function () {
    [$bankUser, $miiUser, $outsiderUser, , $workspaceId] = seedChatFixture();

    $wsRoom = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/context', ['type' => 'workspace', 'context_id' => $workspaceId])
        ->assertStatus(201);
    $wsRoomId = (string) $wsRoom->json('data.id');

    Event::fake([ChatMessageSent::class, ChatRoomUpdated::class]);

    $this->actingAs($bankUser)
        ->postJson("/api/chat/rooms/{$wsRoomId}/messages", ['message' => 'Pengumuman tim'])
        ->assertStatus(201);

    Event::assertDispatched(ChatRoomUpdated::class, fn (ChatRoomUpdated $e): bool => $e->userId === (int) $miiUser->id && $e->roomId === $wsRoomId);
    Event::assertNotDispatched(ChatRoomUpdated::class, fn (ChatRoomUpdated $e): bool => $e->userId === (int) $outsiderUser->id);
});

test('direct room exposes peer_last_read_at and markRead dispatches ChatRoomRead', function () {
    [$bankUser, $miiUser] = seedChatFixture();

    $roomRes = $this->actingAs($bankUser)
        ->postJson('/api/chat/rooms/direct', ['target_user_id' => $miiUser->id])
        ->assertStatus(201);
    $roomId = (string) $roomRes->json('data.id');

    $roomsBefore = $this->actingAs($bankUser)->getJson('/api/chat/rooms')->assertStatus(200);
    $beforeItem = collect($roomsBefore->json('data'))->firstWhere('id', $roomId);
    expect($beforeItem['peer_last_read_at'])->toBeNull();

    Event::fake([ChatRoomRead::class]);
    $this->travel(2)->seconds();

    $this->actingAs($miiUser)->postJson("/api/chat/rooms/{$roomId}/read")->assertStatus(200);

    Event::assertDispatched(ChatRoomRead::class, function (ChatRoomRead $e) use ($roomId, $miiUser): bool {
        return $e instanceof ShouldBroadcast
            && $e instanceof ShouldBroadcastNow
            && $e instanceof ShouldDispatchAfterCommit
            && $e->roomId === $roomId
            && $e->readerId === (int) $miiUser->id
            && $e->broadcastAs() === 'chat.room.read'
            && $e->broadcastWith()['room_id'] === $roomId;
    });

    $roomsAfter = $this->actingAs($bankUser)->getJson('/api/chat/rooms')->assertStatus(200);
    $afterItem = collect($roomsAfter->json('data'))->firstWhere('id', $roomId);
    expect($afterItem['peer_last_read_at'])->not->toBeNull();
});
