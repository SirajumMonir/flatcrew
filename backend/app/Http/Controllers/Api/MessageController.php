<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    // 1. Get paginated chat messages / notice board posts
    public function index(Request $request)
    {
        // Paginate 30 messages per request to keep the app extremely fast
        $messages = Message::with('user:id,name,room_no')
            ->orderBy('created_at', 'desc')
            ->paginate(30);

        $pinnedMessages = Message::with('user:id,name,room_no')
            ->where('is_pinned', true)
            ->orderBy('updated_at', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'messages' => $messages,
            'pinned_messages' => $pinnedMessages,
        ]);
    }

    // 2. Send a new message (Supports Text, Emojis, Images, GIFs, Receipts, and Voice Notes)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'body' => 'nullable|string|max:1000',
            'media' => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,mp3,wav,ogg,webm,m4a|max:5120', // Max 5MB for images/GIFs/audio
            'media_type' => 'nullable|in:text,image,gif,audio',
        ]);

        if (empty($validated['body']) && !$request->hasFile('media')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Message body or media file is required.',
            ], 422);
        }

        $mediaUrl = null;
        $mediaType = $validated['media_type'] ?? 'text';

        // Handle File Upload (Image / GIF / Voice Note / Receipt)
        if ($request->hasFile('media')) {
            $file = $request->file('media');
            $mediaType = $this->resolveMediaType(
                $file->getClientOriginalExtension(),
                (string) $file->getMimeType(),
                $validated['media_type'] ?? null
            );

            // Store file in public disk (Can be replaced with Cloudinary/AWS S3 driver easily)
            $path = $file->store('chat_media', 'public');
            $mediaUrl = '/storage/' . $path;
        }

        $message = Message::create([
            'user_id' => $request->user()->id,
            'body' => $validated['body'] ?? null,
            'media_url' => $mediaUrl,
            'media_type' => $mediaType,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Message sent successfully',
            'chat_message' => $message->load('user:id,name,room_no'),
        ], 201);
    }

    // 3. Pin or unpin a notice board message (Manager only)
    public function togglePin(Request $request, Message $message)
    {
        if (!$request->user() || $request->user()->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only mess manager can pin notice board messages.',
            ], 403);
        }

        $message->is_pinned = !$message->is_pinned;
        $message->save();

        return response()->json([
            'status' => 'success',
            'message' => $message->is_pinned ? 'Notice pinned to board.' : 'Notice unpinned from board.',
            'chat_message' => $message->load('user:id,name,room_no'),
        ]);
    }

    /**
     * Resolve persisted media_type from extension, MIME type, and explicit hint.
     */
    private function resolveMediaType(string $extension, string $mimeType, ?string $requestedType): string
    {
        $ext = strtolower($extension);
        $mime = strtolower($mimeType);

        if (
            $requestedType === 'audio' ||
            str_starts_with($mime, 'audio/') ||
            in_array($ext, ['mp3', 'wav', 'ogg', 'webm', 'm4a'], true)
        ) {
            return 'audio';
        }

        if ($mime === 'image/gif' || $ext === 'gif') {
            return 'gif';
        }

        return 'image';
    }
}