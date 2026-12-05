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

        return response()->json([
            'status' => 'success',
            'messages' => $messages,
        ]);
    }

    // 2. Send a new message (Supports Text, Emojis, Images, Receipts, and Voice Notes)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'body' => 'nullable|string|max:1000',
            'media' => 'nullable|file|mimes:jpeg,png,jpg,webp,mp3,wav,webm|max:5120', // Max 5MB for images/audio
            'media_type' => 'nullable|in:text,image,audio',
        ]);

        if (empty($validated['body']) && !$request->hasFile('media')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Message body or media file is required.',
            ], 422);
        }

        $mediaUrl = null;
        $mediaType = $validated['media_type'] ?? 'text';

        // Handle File Upload (Image / Voice Note / Receipt)
        if ($request->hasFile('media')) {
            $file = $request->file('media');
            $extension = $file->getClientOriginalExtension();
            
            // Determine media type automatically if not provided
            if (in_array($extension, ['mp3', 'wav', 'webm'])) {
                $mediaType = 'audio';
            } else {
                $mediaType = 'image';
            }

            // Store file in public disk (Can be replaced with Cloudinary/AWS S3 driver easily)
            $path = $file->store('chat_media', 'public');
            $mediaUrl = asset('storage/' . $path);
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
}