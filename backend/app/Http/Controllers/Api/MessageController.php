<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\MessageRead;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MessageController extends Controller
{
    private const SUPPORTED_EMOJIS = ['👍', '❤️', '😂', '🔥', '😮', '🙏'];

    private const MESSAGE_COLUMNS = [
        'id',
        'flat_id',
        'user_id',
        'body',
        'media_url',
        'media_type',
        'is_pinned',
        'edited_at',
        'created_at',
        'updated_at',
    ];

    private function messageRelations(): array
    {
        return [
            'user:id,name,room_no',
            'reactions:id,message_id,user_id,emoji',
            'reactions.user:id,name',
            'reads:id,message_id,user_id,read_at',
            'reads.user:id,name',
        ];
    }

    // 1. Get paginated chat messages & pinned notices strictly scoped to user's flat_id
    public function index(Request $request)
    {
        $user = $request->user();
        $flatId = (int) $user->flat_id;

        $messages = Message::select(self::MESSAGE_COLUMNS)
            ->with($this->messageRelations())
            ->where('flat_id', $flatId)
            ->orderBy('created_at', 'desc')
            ->paginate(30);

        if ($request->boolean('mark_read', false)) {
            $unreadIds = $messages->getCollection()
                ->filter(function (Message $m) use ($user) {
                    if ((int) $m->user_id === (int) $user->id) {
                        return false;
                    }
                    return !$m->reads->contains(fn (MessageRead $r) => (int) $r->user_id === (int) $user->id);
                })
                ->pluck('id')
                ->all();

            if (!empty($unreadIds)) {
                $this->recordReadsForUser($flatId, (int) $user->id, $unreadIds);
                // Single batched relation reload across the page (avoids N+1 per message)
                $messages->getCollection()->load([
                    'reads:id,message_id,user_id,read_at',
                    'reads.user:id,name',
                ]);
            }
        }

        $messages->getCollection()->transform(fn (Message $m) => $this->formatMessage($m));

        $pinnedMessages = Message::select(self::MESSAGE_COLUMNS)
            ->with($this->messageRelations())
            ->where('flat_id', $flatId)
            ->where('is_pinned', true)
            ->orderBy('updated_at', 'desc')
            ->get()
            ->map(fn (Message $m) => $this->formatMessage($m));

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

        $message->load($this->messageRelations());

        return response()->json([
            'status' => 'success',
            'message' => 'Message sent successfully',
            'chat_message' => $this->formatMessage($message),
        ], 201);
    }

    // 3. Edit own message inside current flat
    public function update(Request $request, Message $message)
    {
        $user = $request->user();
        if ((int) $message->flat_id !== (int) $user->flat_id || (int) $message->user_id !== (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. You can only edit your own messages in your flat.',
            ], 403);
        }

        $validated = $request->validate([
            'body' => $message->media_url ? 'nullable|string|max:1000' : 'required|string|max:1000',
        ]);

        $body = isset($validated['body']) ? trim($validated['body']) : '';
        if (!$message->media_url && $body === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'Message body cannot be empty.',
            ], 422);
        }

        $message->body = $body !== '' ? $body : null;
        $message->edited_at = now();
        $message->save();

        $message->load($this->messageRelations());

        return response()->json([
            'status' => 'success',
            'message' => 'Message updated successfully.',
            'chat_message' => $this->formatMessage($message),
        ]);
    }

    // 4. Delete own message inside current flat
    public function destroy(Request $request, Message $message)
    {
        $user = $request->user();
        if ((int) $message->flat_id !== (int) $user->flat_id || (int) $message->user_id !== (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. You can only delete your own messages in your flat.',
            ], 403);
        }

        if ($message->media_url && str_starts_with($message->media_url, '/storage/')) {
            $storagePath = substr($message->media_url, strlen('/storage/'));
            if ($storagePath !== '') {
                Storage::disk('public')->delete($storagePath);
            }
        }

        $deletedId = $message->id;
        $message->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Message deleted successfully.',
            'deleted_id' => $deletedId,
        ]);
    }

    // 5. Pin or unpin a message inside current flat (any member or manager of same flat)
    public function togglePin(Request $request, Message $message)
    {
        $user = $request->user();
        if (!$user || (int) $message->flat_id !== (int) $user->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Cross-flat notice access denied.',
            ], 403);
        }

        $message->is_pinned = !$message->is_pinned;
        $message->save();

        $message->load($this->messageRelations());

        return response()->json([
            'status' => 'success',
            'message' => $message->is_pinned ? 'Notice pinned to board.' : 'Notice unpinned from board.',
            'chat_message' => $this->formatMessage($message),
        ]);
    }

    // 6. Toggle an emoji reaction on a message inside current flat
    public function toggleReaction(Request $request, Message $message)
    {
        $user = $request->user();
        if ((int) $message->flat_id !== (int) $user->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Cross-flat reaction denied.',
            ], 403);
        }

        $validated = $request->validate([
            'emoji' => ['required', 'string', 'in:' . implode(',', self::SUPPORTED_EMOJIS)],
        ]);

        $emoji = $validated['emoji'];
        $existing = MessageReaction::where('message_id', $message->id)
            ->where('user_id', $user->id)
            ->where('emoji', $emoji)
            ->first();

        if ($existing) {
            $existing->delete();
            $action = 'removed';
        } else {
            MessageReaction::create([
                'flat_id' => $user->flat_id,
                'message_id' => $message->id,
                'user_id' => $user->id,
                'emoji' => $emoji,
            ]);
            $action = 'added';
        }

        $message->load($this->messageRelations());

        return response()->json([
            'status' => 'success',
            'action' => $action,
            'message' => "Reaction {$action}.",
            'chat_message' => $this->formatMessage($message),
        ]);
    }

    // 7. Mark messages as read inside current flat ("Seen By" read receipts)
    public function markRead(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'message_ids' => 'nullable|array|max:100',
            'message_ids.*' => 'integer',
        ]);

        $query = Message::where('flat_id', $user->flat_id)
            ->where('user_id', '!=', $user->id);

        if (!empty($validated['message_ids'])) {
            $query->whereIn('id', $validated['message_ids']);
        } else {
            $query->orderBy('created_at', 'desc')->limit(50);
        }

        $targetIds = $query->pluck('id')->all();
        $markedCount = $this->recordReadsForUser((int) $user->flat_id, (int) $user->id, $targetIds);

        return response()->json([
            'status' => 'success',
            'marked_count' => $markedCount,
        ]);
    }

    /**
     * Batch-record read receipts for a user across valid flat message IDs in a single query.
     */
    private function recordReadsForUser(int $flatId, int $userId, array $messageIds): int
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $messageIds)));
        if (empty($uniqueIds)) {
            return 0;
        }

        $now = now();
        $rows = array_map(fn (int $msgId) => [
            'flat_id' => $flatId,
            'message_id' => $msgId,
            'user_id' => $userId,
            'read_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $uniqueIds);

        MessageRead::upsert(
            $rows,
            ['message_id', 'user_id'],
            ['read_at', 'updated_at']
        );

        return count($rows);
    }

    /**
     * Attach aggregated reaction summary and seen_by read receipts onto a Message.
     */
    private function formatMessage(Message $message): Message
    {
        $seenBy = $message->reads
            ->filter(fn (MessageRead $read) => (int) $read->user_id !== (int) $message->user_id)
            ->sortBy('read_at')
            ->values()
            ->map(fn (MessageRead $read) => [
                'user_id' => (int) $read->user_id,
                'name' => $read->user?->name ?? "Operator #{$read->user_id}",
                'read_at' => $read->read_at?->toIso8601String(),
            ])
            ->all();

        $reactionSummary = $message->reactions
            ->groupBy('emoji')
            ->map(function ($group, $emoji) {
                return [
                    'emoji' => $emoji,
                    'count' => $group->count(),
                    'user_ids' => $group->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all(),
                    'users' => $group->map(fn ($r) => $r->user?->name ?? "Operator #{$r->user_id}")->values()->all(),
                ];
            })
            ->values()
            ->all();

        $message->setAttribute('seen_by', $seenBy);
        $message->setAttribute('reaction_summary', $reactionSummary);

        return $message;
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
