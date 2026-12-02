<?php

namespace App\Http\Controllers;

use App\Models\AssistantConversation;
use App\Services\Assistant\AssistantServiceUnavailable;
use App\Services\Assistant\ChatService;
use App\Services\Assistant\SensitiveDataRedactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AssistantController extends Controller
{
    public function publicPage(): View
    {
        return view('assistant.public', ['assistantEnabled' => (bool) config('assistant.enabled')]);
    }

    public function internalPage(): View
    {
        return view('assistant.internal', ['assistantEnabled' => (bool) config('assistant.enabled')]);
    }

    public function publicChat(Request $request, ChatService $chat, SensitiveDataRedactor $redactor): JsonResponse
    {
        return $this->send($request, $chat, $redactor, 'public');
    }

    public function internalChat(Request $request, ChatService $chat, SensitiveDataRedactor $redactor): JsonResponse
    {
        return $this->send($request, $chat, $redactor, 'internal');
    }

    public function publicHistory(Request $request): JsonResponse
    {
        return $this->historyList($request, 'public');
    }

    public function internalHistory(Request $request): JsonResponse
    {
        return $this->historyList($request, 'internal');
    }

    public function publicConversation(Request $request, string $conversation): JsonResponse
    {
        return $this->conversationDetail($request, $conversation, 'public');
    }

    public function internalConversation(Request $request, string $conversation): JsonResponse
    {
        return $this->conversationDetail($request, $conversation, 'internal');
    }

    public function renamePublicConversation(Request $request, string $conversation, SensitiveDataRedactor $redactor): JsonResponse
    {
        $owned = $this->ownedConversation($request, $conversation, 'public');

        return $this->renameConversation($request, $owned, $redactor);
    }

    public function deletePublicConversation(Request $request, string $conversation)
    {
        $owned = $this->ownedConversation($request, $conversation, 'public');
        $owned->delete();

        return response()->noContent();
    }

    public function clearPublicHistory(Request $request)
    {
        $hash = $this->sessionHash($request);
        AssistantConversation::query()
            ->where('audience', 'public')
            ->where('session_hash', $hash)
            ->get()
            ->each(fn (AssistantConversation $conv) => $conv->delete());

        return response()->noContent();
    }

    public function renameInternalConversation(Request $request, string $conversation, SensitiveDataRedactor $redactor): JsonResponse
    {
        $owned = $this->ownedConversation($request, $conversation, 'internal');
        $this->authorize('update', $owned);

        return $this->renameConversation($request, $owned, $redactor);
    }

    public function deleteInternalConversation(Request $request, string $conversation)
    {
        $owned = $this->ownedConversation($request, $conversation, 'internal');
        $this->authorize('delete', $owned);
        $owned->delete();

        return response()->noContent();
    }

    public function clearInternalHistory(Request $request)
    {
        AssistantConversation::query()
            ->where('audience', 'internal')
            ->where('user_id', $request->user()->id)
            ->get()
            ->each(function (AssistantConversation $conv) use ($request) {
                $this->authorize('delete', $conv);
                $conv->delete();
            });

        return response()->noContent();
    }

    private function renameConversation(Request $request, AssistantConversation $conversation, SensitiveDataRedactor $redactor): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:120'],
        ]);

        $title = trim($redactor->redact($validated['title']));
        if ($title === '') {
            $title = 'Percakapan tanpa judul';
        }

        $conversation->update([
            'title' => Str::limit($title, 120, ''),
        ]);

        return response()->json([
            'conversation' => [
                'id' => $conversation->uuid,
                'title' => $conversation->title,
            ],
        ]);
    }

    private function send(
        Request $request,
        ChatService $chat,
        SensitiveDataRedactor $redactor,
        string $audience,
    ): JsonResponse {
        if (! config('assistant.enabled')) {
            return $this->privateJson([
                'message' => 'Asisten AI belum diaktifkan.',
                'code' => 'assistant_unavailable',
            ], 503);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:2000'],
            'conversation_id' => ['nullable', 'uuid'],
        ]);
        $user = $audience === 'internal' ? $request->user() : null;
        $sessionHash = $audience === 'public' ? $this->sessionHash($request) : null;
        $conversation = null;

        if (! empty($validated['conversation_id'])) {
            $conversation = $this->ownedConversation($request, $validated['conversation_id'], $audience, $sessionHash);

            if ($audience === 'internal') {
                $this->authorize('view', $conversation);
            }
        }

        $safeMessage = $redactor->redact($validated['message']);

        try {
            $reply = $chat->reply(
                $validated['message'],
                $audience,
                $user,
                $conversation?->uuid,
                $sessionHash,
            );
        } catch (AssistantServiceUnavailable $exception) {
            return $this->privateJson([
                'message' => $exception->getMessage(),
                'code' => 'assistant_unavailable',
            ], 503);
        }

        DB::transaction(function () use (&$conversation, $audience, $user, $sessionHash, $safeMessage, $reply): void {
            if (! $conversation) {
                $conversation = AssistantConversation::create([
                    'uuid' => (string) Str::uuid(),
                    'user_id' => $audience === 'internal' ? $user?->id : null,
                    'session_hash' => $audience === 'public' ? $sessionHash : null,
                    'audience' => $audience,
                    'title' => mb_substr($safeMessage, 0, 120),
                ]);
            }

            $conversation->messages()->create([
                'role' => 'user',
                'content' => $safeMessage,
            ]);
            $conversation->messages()->create([
                'role' => 'assistant',
                'content' => $reply['answer'],
                'sources' => $reply['sources'],
            ]);
            $conversation->touch();
        });

        return $this->privateJson([
            'conversation_id' => $conversation->uuid,
            'answer' => $reply['answer'],
            'sources' => $reply['sources'],
            'created_at' => $reply['created_at'],
        ]);
    }

    private function historyList(Request $request, string $audience): JsonResponse
    {
        $query = AssistantConversation::query()
            ->where('audience', $audience)
            ->latest('updated_at')
            ->limit(30);

        if ($audience === 'internal') {
            $query->where('user_id', $request->user()->id);
        } else {
            $query->where('session_hash', $this->sessionHash($request));
        }

        return $this->privateJson([
            'conversations' => $query->get(['uuid', 'title', 'updated_at'])->map(fn (AssistantConversation $item) => [
                'id' => $item->uuid,
                'title' => $item->title,
                'updated_at' => $item->updated_at?->toISOString(),
            ]),
        ]);
    }

    private function conversationDetail(Request $request, string $uuid, string $audience): JsonResponse
    {
        $conversation = $this->ownedConversation($request, $uuid, $audience);

        if ($audience === 'internal') {
            $this->authorize('view', $conversation);
        }

        return $this->privateJson([
            'conversation' => [
                'id' => $conversation->uuid,
                'title' => $conversation->title,
                'messages' => $conversation->messages()
                    ->oldest('id')
                    ->get(['role', 'content', 'sources', 'created_at'])
                    ->map(fn ($message) => [
                        'role' => $message->role,
                        'content' => $message->content,
                        'sources' => $message->sources ?? [],
                        'created_at' => $message->created_at?->toISOString(),
                    ]),
            ],
        ]);
    }

    private function ownedConversation(
        Request $request,
        string $uuid,
        string $audience,
        ?string $sessionHash = null,
    ): AssistantConversation {
        $query = AssistantConversation::query()
            ->where('uuid', $uuid)
            ->where('audience', $audience);

        if ($audience === 'internal') {
            $query->where('user_id', $request->user()->id);
        } else {
            $query->where('session_hash', $sessionHash ?? $this->sessionHash($request));
        }

        return $query->firstOrFail();
    }

    private function sessionHash(Request $request): string
    {
        return hash_hmac('sha256', $request->session()->getId(), (string) config('app.key'));
    }

    private function privateJson(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate')
            ->header('Pragma', 'no-cache');
    }
}
