<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    // 1. Get paginated chat messages & pinned notices strictly scoped to user's flat_id
    public function index(Request $request)
    {
        $flatId = $request->user()->flat_id;

        $messages = Message::with('user:id,name,room_no')
            ->where('flat_id', $flatId)
            ->orderBy('created_at', 'desc')
            ->paginate(30);

        $pinnedMessages = Message::with('user:id,name,room_no')
            ->where('flat_id', $flatId)
            ->where('is_pinned', true)
            ->orderBy('updated_at', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'messages' => $messages,
            'pinned_messages' => $pinnedMessages,
        ]);
    }

    // 2. Send a new message inside the user's flat
    public function store(Request $request)
    {
        $validated = $request->validate([
            'body' => 'nullable|string|max:1000',
            'media' => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,mp3,wav,ogg,webm,m4a|max:5120',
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

        if ($request->hasFile('media')) {
            $file = $request->file('media');
            $mediaType = $this->resolveMediaType(
                $file->getClientOriginalExtension(),
                (string) $file->getMimeType(),
                $validated['media_type'] ?? null
            );

            $path = $file->store('chat_media', 'public');
            $mediaUrl = '/storage/' . $path;
        }

        $user = $request->user();
        $message = Message::create([
            'flat_id' => $user->flat_id,
            'user_id' => $user->id,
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

    // 3. Pin or unpin a notice board message inside current flat (Manager only)
    public function togglePin(Request $request, Message $message)
    {
        $user = $request->user();
        if (!$user || $user->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only mess manager can pin notice board messages.',
            ], 403);
        }

        if ((int) $message->flat_id !== (int) $user->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Cross-flat notice access denied.',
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
