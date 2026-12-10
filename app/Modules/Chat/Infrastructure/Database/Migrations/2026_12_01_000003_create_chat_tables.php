<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_rooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type', 20)->index();
            $table->string('name', 255)->nullable();
            $table->uuid('context_id')->nullable();
            $table->string('direct_pair_key', 64)->nullable()->unique('chat_rooms_direct_pair_unique');
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['type', 'context_id'], 'chat_rooms_type_context_unique');
        });

        Schema::create('chat_participants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('chat_room_id')->constrained('chat_rooms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 20)->default('member');
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();

            $table->unique(['chat_room_id', 'user_id'], 'chat_participants_room_user_unique');
            $table->index(['user_id', 'chat_room_id'], 'chat_participants_user_room_idx');
        });

        Schema::create('chat_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('chat_room_id')->constrained('chat_rooms')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('message');
            $table->string('type', 20)->default('text');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['chat_room_id', 'created_at'], 'chat_messages_room_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_participants');
        Schema::dropIfExists('chat_rooms');
    }
};
