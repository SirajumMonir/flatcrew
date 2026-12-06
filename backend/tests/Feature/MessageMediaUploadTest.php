<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
}
