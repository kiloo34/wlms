<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('chat_message_id')->constrained('chat_messages')->cascadeOnDelete();
            $table->string('file_path', 500);
            $table->string('file_name', 255);
            $table->unsignedBigInteger('file_size');
            $table->string('mime_type', 100);
            $table->timestamps();

            $table->index('chat_message_id', 'chat_attachments_message_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_attachments');
    }
};
