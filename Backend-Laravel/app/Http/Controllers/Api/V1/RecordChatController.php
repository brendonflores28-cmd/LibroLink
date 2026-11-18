<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\AskRecordRequest;
use App\Http\Resources\V1\ChatMessageResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Record;
use App\Services\ActivityLogger;
use App\Services\GeminiAnswerer;
use App\Services\NlpClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Ask the paper
 *
 * Conversational thesis analysis (FR-09, FR-10): questions about the opened
 * paper are answered only from that paper, with the page of every passage used.
 */
class RecordChatController extends APIController
{
    /**
     * Ask a question
     *
     * @urlParam record integer required Example: 1
     * @bodyParam question string required Example: What sampling method did they use?
     * @bodyParam sessionId integer Continue an earlier conversation. Example: 3
     */
    public function ask(AskRecordRequest $request, Record $record, NlpClient $nlp, GeminiAnswerer $gemini): JsonResponse
    {
        $this->authorize('view', $record);
        $user = $request->user();

        if (! $record->fullCopyVisibleTo($user)) {
            return $this->error('The assistant works only on papers whose full copy you can open.', 403);
        }

        // Without the NLP service the answer is written straight from the PDF text, so a PDF is enough.
        $canAnswerAlone = $gemini->isConfigured() && $record->hasFullCopy();

        if ($record->index_status !== 'indexed' && ! $canAnswerAlone) {
            return $this->error('This paper is still being processed. Try again in a few minutes.', 409);
        }

        $limit = $user->questionLimit();
        $used = $user->questionsAskedToday();

        if ($used >= $limit) {
            return $this->error("You have reached your limit of {$limit} questions for today.", 429);
        }

        $session = $request->filled('sessionId')
            ? ChatSession::where('id', $request->input('sessionId'))
                ->where('user_id', $user->id)
                ->where('record_id', $record->id)
                ->firstOrFail()
            : ChatSession::create(['user_id' => $user->id, 'record_id' => $record->id]);

        // The last few turns let users ask follow-up questions.
        $history = $session->messages()->reorder()->latest('id')->limit(4)->get()->reverse()
            ->map(fn ($m) => ['question' => $m->question, 'answer' => $m->answer])
            ->values()
            ->all();

        $result = $record->index_status === 'indexed'
            ? $nlp->ask($record->id, $request->input('question'), $history)
            : null;

        // The NLP service is off (or this paper is not indexed there): answer from the PDF text with Gemini.
        $result ??= $canAnswerAlone ? $gemini->answer($record, $request->input('question'), $history) : null;

        if ($result === null) {
            return $this->error('The assistant is unavailable right now. Search and the viewer still work.', 503);
        }

        $session->touch();

        $message = $session->messages()->create([
            'question' => $request->input('question'),
            'answer' => $result['answer'] ?? '',
            'sources' => $result['sources'] ?? [],
            'answered_by_llm' => (bool) ($result['answered_by_llm'] ?? false),
        ]);

        ActivityLogger::log('ask', $record, ['question' => $request->input('question'), 'session' => $session->id]);

        return $this->success('Answer', [
            'sessionId' => $session->id,
            'message' => new ChatMessageResource($message),
            'questions' => ['limit' => $limit, 'usedToday' => $used + 1],
        ], 201);
    }

    /**
     * Conversation history
     *
     * The current user's questions and answers on this paper.
     *
     * @urlParam record integer required Example: 1
     */
    public function history(Request $request, Record $record): JsonResponse
    {
        $this->authorize('view', $record);

        $session = ChatSession::where('user_id', $request->user()->id)
            ->where('record_id', $record->id)
            ->latest('id')
            ->first();

        return $this->ok('History', [
            'sessionId' => $session?->id,
            'messages' => ChatMessageResource::collection($session?->messages ?? collect()),
        ]);
    }

    /**
     * My chats
     *
     * The current user's conversations, newest first, with the paper title
     * and the last question asked.
     */
    public function sessions(Request $request): JsonResponse
    {
        $sessions = ChatSession::where('user_id', $request->user()->id)
            ->whereHas('messages')
            ->with(['record:id,title,status', 'latestMessage'])
            ->withCount('messages')
            ->latest('updated_at')
            ->paginate($this->perPage());

        return $this->ok('My chats', [
            'items' => $sessions->getCollection()->map(fn (ChatSession $s) => [
                'sessionId' => $s->id,
                'record' => $s->record ? [
                    'id' => $s->record->id,
                    'title' => $s->record->title,
                    'status' => $s->record->status,
                ] : null,
                'messages' => $s->messages_count,
                'lastQuestion' => $s->latestMessage?->question,
                'updatedAt' => $s->updated_at,
            ]),
            'meta' => [
                'current_page' => $sessions->currentPage(),
                'last_page' => $sessions->lastPage(),
                'total' => $sessions->total(),
            ],
        ]);
    }

    /**
     * Delete a conversation
     *
     * Removes the current user's whole conversation on this paper.
     *
     * @urlParam record integer required Example: 1
     */
    public function clear(Request $request, Record $record): JsonResponse
    {
        $this->authorize('view', $record);

        ChatSession::where('user_id', $request->user()->id)->where('record_id', $record->id)->get()
            ->each(function (ChatSession $s) {
                $s->messages()->delete();
                $s->delete();
            });

        return $this->ok('Conversation deleted', []);
    }

    /**
     * Delete or rewind messages
     *
     * Without a mode, deletes this one question and answer. `mode=from` deletes it and every later
     * message (used when editing a question). `mode=after` keeps it and deletes only the later ones
     * (rewind to here). Only the owner of the conversation can do this.
     *
     * @urlParam record integer required Example: 1
     * @urlParam message integer required Example: 5
     * @queryParam mode string One of: only, from, after. Example: after
     */
    public function destroyMessage(Request $request, Record $record, ChatMessage $message): JsonResponse
    {
        $this->authorize('view', $record);

        $session = $message->session;
        abort_unless($session && (int) $session->user_id === (int) $request->user()->id && (int) $session->record_id === (int) $record->id, 404);

        $mode = $request->query('mode', 'only');
        abort_unless(in_array($mode, ['only', 'from', 'after'], true), 422, 'mode must be only, from or after');

        $query = $session->messages()->reorder();
        match ($mode) {
            'only' => $query->where('id', $message->id),
            'from' => $query->where('id', '>=', $message->id),
            'after' => $query->where('id', '>', $message->id),
        };
        $deleted = $query->delete();

        return $this->ok('Messages deleted', ['deleted' => $deleted]);
    }
}
