<?php

declare(strict_types=1);

use App\Modules\Chat\Infrastructure\Broadcasting\ChatMessageSent;
use App\Modules\Chat\Infrastructure\Broadcasting\ChatRoomUpdated;
use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
