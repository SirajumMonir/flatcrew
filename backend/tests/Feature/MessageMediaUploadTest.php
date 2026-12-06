<?php

namespace Tests\Feature;

use App\Models\Flat;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MessageMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_upload_image_attachment_with_caption(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create());

        // 1x1 transparent PNG (avoids requiring PHP GD extension in CLI test environment)
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $image = UploadedFile::fake()->createWithContent('bazar_receipt.png', $pngBytes);

        $response = $this->post('/api/messages', [
            'body' => 'Bazar receipt uploaded',
            'media' => $image,
            'media_type' => 'image',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('chat_message.body', 'Bazar receipt uploaded')
            ->assertJsonPath('chat_message.media_type', 'image');

        $mediaUrl = $response->json('chat_message.media_url');
        $this->assertStringStartsWith('/storage/chat_media/', $mediaUrl);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $mediaUrl));
    }

    public function test_authenticated_user_can_upload_gif_attachment(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create());

        $gifBytes = "GIF89a\x01\x00\x01\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";
        $gif = UploadedFile::fake()->createWithContent('reaction.gif', $gifBytes);

        $response = $this->post('/api/messages', [
            'media' => $gif,
            'media_type' => 'gif',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('chat_message.media_type', 'gif');

        $mediaUrl = $response->json('chat_message.media_url');
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $mediaUrl));
    }

    public function test_authenticated_user_can_upload_wav_voice_note(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create());

        // Minimal valid PCM WAV header (44 bytes)
        $wavHeader = "RIFF\x24\x00\x00\x00WAVEfmt \x10\x00\x00\x00\x01\x00\x01\x00\x44\xac\x00\x00\x88\x58\x01\x00\x02\x00\x10\x00data\x00\x00\x00\x00";
        $audio = UploadedFile::fake()->createWithContent('voice_note.wav', $wavHeader);

        $response = $this->post('/api/messages', [
            'media' => $audio,
            'media_type' => 'audio',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('chat_message.media_type', 'audio');

        $mediaUrl = $response->json('chat_message.media_url');
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $mediaUrl));
    }

    public function test_invalid_file_type_or_empty_payload_returns_422(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create());

        $emptyResponse = $this->post('/api/messages', [], ['Accept' => 'application/json']);
        $emptyResponse->assertStatus(422);

        $badFile = UploadedFile::fake()->createWithContent('notes.txt', 'plain text payload');
        $invalidFileResponse = $this->post('/api/messages', [
            'media' => $badFile,
        ], ['Accept' => 'application/json']);

        $invalidFileResponse->assertStatus(422)
            ->assertJsonValidationErrors(['media']);
    }

    public function test_users_can_edit_delete_own_messages_pin_react_and_record_seen_by(): void
    {
        $flatA = Flat::factory()->create();
        $flatB = Flat::factory()->create();

        $alice = User::factory()->create(['flat_id' => $flatA->id, 'role' => 'manager', 'name' => 'Alice']);
        $bob = User::factory()->create(['flat_id' => $flatA->id, 'role' => 'member', 'name' => 'Bob']);
        $charlie = User::factory()->create(['flat_id' => $flatB->id, 'role' => 'member', 'name' => 'Charlie']);

        // 1. Bob sends a message
        Sanctum::actingAs($bob);
        $createRes = $this->postJson('/api/messages', ['body' => 'Bazar done tonight'])
            ->assertCreated();
        $msgId = $createRes->json('chat_message.id');

        // 2. Owner Bob edits his own message -> sets edited_at
        $this->patchJson("/api/messages/{$msgId}", ['body' => 'Bazar done for today!'])
            ->assertOk()
            ->assertJsonPath('chat_message.body', 'Bazar done for today!');
        $this->assertNotNull(Message::find($msgId)->edited_at);

        // 3. Alice (same flat, non-owner) cannot edit or delete Bob's message
        Sanctum::actingAs($alice);
        $this->patchJson("/api/messages/{$msgId}", ['body' => 'Tampered'])->assertForbidden();
        $this->deleteJson("/api/messages/{$msgId}")->assertForbidden();

        // 4. Bob (flat member) can pin/unpin, Alice can react, and Alice marks message as read
        Sanctum::actingAs($bob);
        $this->patchJson("/api/messages/{$msgId}/pin")
            ->assertOk()
            ->assertJsonPath('chat_message.is_pinned', true);

        Sanctum::actingAs($alice);
        $this->postJson("/api/messages/{$msgId}/reactions", ['emoji' => '👍'])
            ->assertOk()
            ->assertJsonPath('action', 'added')
            ->assertJsonPath('chat_message.reaction_summary.0.emoji', '👍')
            ->assertJsonPath('chat_message.reaction_summary.0.count', 1);

        $this->getJson('/api/messages?mark_read=1')
            ->assertOk()
            ->assertJsonPath('messages.data.0.seen_by.0.name', 'Alice');

        // Toggle same reaction off
        $this->postJson("/api/messages/{$msgId}/reactions", ['emoji' => '👍'])
            ->assertOk()
            ->assertJsonPath('action', 'removed')
            ->assertJsonCount(0, 'chat_message.reaction_summary');

        // 5. Charlie in Flat B is strictly isolated (403 on edit, delete, pin, react, and 0 marked on read)
        Sanctum::actingAs($charlie);
        $this->patchJson("/api/messages/{$msgId}", ['body' => 'Cross-flat'])->assertForbidden();
        $this->deleteJson("/api/messages/{$msgId}")->assertForbidden();
        $this->patchJson("/api/messages/{$msgId}/pin")->assertForbidden();
        $this->postJson("/api/messages/{$msgId}/reactions", ['emoji' => '👍'])->assertForbidden();
        $this->postJson('/api/messages/read', ['message_ids' => [$msgId]])
            ->assertOk()
            ->assertJsonPath('marked_count', 0);

        // 6. Owner Bob deletes his own message
        Sanctum::actingAs($bob);
        $this->deleteJson("/api/messages/{$msgId}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $msgId);
        $this->assertNull(Message::find($msgId));
    }

    public function test_chat_index_mark_read_batches_queries_without_n_plus_one(): void
    {
        $flat = Flat::factory()->create();
        $sender = User::factory()->create(['flat_id' => $flat->id, 'role' => 'manager', 'name' => 'Sender']);
        $reader = User::factory()->create(['flat_id' => $flat->id, 'role' => 'member', 'name' => 'Reader']);

        for ($i = 1; $i <= 15; $i++) {
            Message::create([
                'flat_id' => $flat->id,
                'user_id' => $sender->id,
                'body' => "Message #{$i}",
                'media_type' => 'text',
            ]);
        }

        Sanctum::actingAs($reader);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $firstRes = $this->getJson('/api/messages?mark_read=1')->assertOk();
        $firstQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(15, $firstRes->json('messages.data'));
        $this->assertEquals('Reader', $firstRes->json('messages.data.0.seen_by.0.name'));
        // Constant query count (well under N+1 threshold of 15+ extra queries)
        $this->assertLessThanOrEqual(20, $firstQueryCount);

        // Second poll with zero new messages skips all read-receipt writes & reloads
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/messages?mark_read=1')->assertOk();
        $secondQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThan($firstQueryCount, $secondQueryCount);
    }
}
