<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketFeedback;
use App\Models\User;
use App\Support\RoleHelpers;
use App\Support\UnitVisibility;
use App\Support\WorkflowStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TicketCollaborationController extends Controller
{
    private const ALL_MENTION = 'all';

    public function index(Request $request, string $locale, Ticket $ticket)
    {
        $viewer = $request->user();
        UnitVisibility::ensureTicketAccess($viewer, $ticket);
        $section = $request->query('section');
        if ($section === 'feedback') {
            return response()->json($this->feedbackState($ticket, $viewer));
        }

        $internal = $ticket->canReadInternalMessages($viewer);
        $before = $request->integer('before');
        $after = $section === 'chat' && $request->has('after') ? max(0, $request->integer('after')) : null;
        $query = DB::table('ticket_messages')->join('users', 'users.id', '=', 'ticket_messages.user_id')
            ->where('ticket_id', $ticket->id)->when(! $internal, fn ($q) => $q->where('internal', false))
            ->when($before > 0, fn ($q) => $q->where('ticket_messages.id', '<', $before))
            ->when($after !== null, fn ($q) => $q->where('ticket_messages.id', '>', $after))
            ->select('ticket_messages.*', 'users.first_name', 'users.last_name')
            ->orderBy('ticket_messages.id', $after === null ? 'desc' : 'asc');
        $messages = ($section === 'chat' ? $query->simplePaginate(20) : $query->paginate(20))
            ->withQueryString()->through(function ($message) {
                $message->created_at = Carbon::parse($message->created_at)->toIso8601String();

                return $message;
            });
        $participants = $this->participants($ticket);
        $readOnly = $ticket->trashed() || $ticket->status === WorkflowStatus::DONE;
        $recipients = $readOnly ? collect() : $this->otherParticipants($ticket, $viewer, $participants);
        $canReadInternal = fn (User $user) => $internal && $this->canReceiveInternal($ticket, $user);

        return response()->json([
            'messages' => $messages,
            'checklist' => DB::table('ticket_checklist_items')->where('ticket_id', $ticket->id)->orderBy('id')->get(),
            'mentionable' => $this->individualTargets($ticket, $viewer, $recipients)->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->display_name,
                'username' => $user->username,
                'can_read_internal' => $canReadInternal($user),
            ])->values(),
            'mention_all' => ['public' => $recipients->isNotEmpty(), 'internal' => $recipients->contains($canReadInternal)],
            'mention_handles' => $participants->pluck('username')->filter(fn ($username) => filled($username))->values(),
            'can_internal' => $internal,
            'read_only' => $readOnly,
            'status' => $ticket->status,
            ...($section === 'chat' ? [] : $this->feedbackState($ticket, $viewer)),
        ]);
    }

    public function message(Request $request, string $locale, Ticket $ticket)
    {
        $actor = $request->user();
        UnitVisibility::ensureTicketAccess($actor, $ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'internal' => ['required', 'boolean']]);
        DB::transaction(function () use ($data, $request, $ticket, $actor, $locale) {
            $ticket = Ticket::lockForUpdate()->findOrFail($ticket->id);
            UnitVisibility::ensureTicketAccess($actor, $ticket);
            abort_if($ticket->status === WorkflowStatus::DONE, 403, __('Tiket sudah selesai.'));
            abort_if($data['internal'] && ! $ticket->canReadInternalMessages($actor), 403);
            $attributes = $data + ['ticket_id' => $ticket->id, 'user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()];
            $id = DB::table('ticket_messages')->insertGetId($attributes);
            app(\App\Services\PortalAudit::class)->change($request, 'tickets', 'Ticket message #'.$id, null, $attributes, ['subject_id' => $ticket->id, 'reference' => $ticket->ticket_no]);
            if (! str_contains($data['body'], '@')) {
                return;
            }

            $users = $this->otherParticipants($ticket, $actor, $this->participants($ticket));
            if ($data['internal']) {
                $users = $users->filter(fn (User $user) => $this->canReceiveInternal($ticket, $user));
            }
            if (! $this->mentions($data['body'], self::ALL_MENTION)) {
                $users = $this->individualTargets($ticket, $actor, $users)
                    ->filter(fn (User $user) => $this->mentions($data['body'], $user->username))->take(10);
            }
            foreach ($users as $user) {
                $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'ticket.mention', 'data' => [
                    'title' => 'Anda disebut di ticket '.$ticket->ticket_no,
                    'message' => 'Ada pesan baru yang membutuhkan perhatian Anda.',
                    'url' => route('tickets.report', ['locale' => $locale, 'collaboration' => $ticket->id]), 'icon' => 'alternate_email',
                    'subject_type' => 'ticket',
                    'subject_id' => $ticket->id,
                    'subject_reference' => $ticket->ticket_no,
                    'by' => $actor->display_name,
                ]]);
            }
        });

        return response()->json(['success' => true], 201);
    }

    /** @return Collection<int, User> */
    private function participants(Ticket $ticket): Collection
    {
        $ticket->loadMissing('assignedUsers');
        $ids = $ticket->assignedUsers->pluck('id')->push(
            $ticket->requester_id ?: $ticket->getAttribute('created_by'),
            $ticket->assigned_id,
            $ticket->agent_id,
        )->filter()->unique()->all();

        return User::whereKey($ids)->orderBy('first_name')->orderBy('last_name')->get(['id', 'username', 'first_name', 'last_name']);
    }

    private function otherParticipants(Ticket $ticket, User $actor, Collection $participants): Collection
    {
        if (! $ticket->isRequester($actor) && ! $ticket->isAgent($actor)) {
            return collect();
        }

        return $participants->reject(fn (User $user) => $user->is($actor));
    }

    private function individualTargets(Ticket $ticket, User $actor, Collection $participants): Collection
    {
        $isRequester = $ticket->isRequester($actor);

        return $participants->filter(fn (User $user) => filled($user->username)
            && strcasecmp($user->username, self::ALL_MENTION) !== 0
            && ($isRequester ? $ticket->isAgent($user) : $ticket->isRequester($user)));
    }

    private function canReceiveInternal(Ticket $ticket, User $user): bool
    {
        return $ticket->isAgent($user) || $ticket->canReadInternalMessages($user);
    }

    private function mentions(string $body, string $username): bool
    {
        $handle = preg_quote($username, '~');

        return preg_match('~(?<![\p{L}\p{N}_.@-])@'.$handle.'(?![\p{L}\p{N}_@-]|\.[\p{L}\p{N}_.@-])~iu', $body) === 1;
    }

    public function checklist(Request $request, string $locale, Ticket $ticket)
    {
        UnitVisibility::ensureTicketAccess($request->user(), $ticket);
        abort_unless($ticket->canReadInternalMessages($request->user()), 403);
        $data = $request->validate(['id' => ['nullable', 'integer'], 'title' => ['required_without:id', 'string', 'max:255'], 'done' => ['sometimes', 'boolean']]);
        DB::transaction(function () use ($data, $request, $ticket) {
            $ticket = Ticket::lockForUpdate()->findOrFail($ticket->id);
            UnitVisibility::ensureTicketAccess($request->user(), $ticket);
            abort_unless($ticket->canReadInternalMessages($request->user()), 403);
            abort_if($ticket->status === WorkflowStatus::DONE, 403, __('Tiket sudah selesai.'));
            $items = DB::table('ticket_checklist_items')->where('ticket_id', $ticket->id);
            if (! empty($data['id'])) {
                $item = $items->where('id', $data['id']);
                $previous = $item->first();
                abort_if($previous === null, 404);
                $changes = ['done' => $data['done'] ?? false, 'updated_by' => $request->user()->id, 'updated_at' => now()];
                $item->update($changes);
                app(\App\Services\PortalAudit::class)->change($request, 'tickets', 'Ticket checklist #'.$data['id'], (array) $previous, array_replace((array) $previous, $changes), ['subject_id' => $ticket->id, 'reference' => $ticket->ticket_no]);

                return;
            }

            abort_if($items->count() >= 100, 422, __('A ticket can have at most 100 checklist items.'));
            $attributes = ['ticket_id' => $ticket->id, 'title' => $data['title'], 'done' => false, 'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()];
            $id = $items->insertGetId($attributes);
            app(\App\Services\PortalAudit::class)->change($request, 'tickets', 'Ticket checklist #'.$id, null, $attributes, ['subject_id' => $ticket->id, 'reference' => $ticket->ticket_no]);
        });

        return response()->json(['success' => true]);
    }

    public function feedback(Request $request, string $locale, Ticket $ticket)
    {
        UnitVisibility::ensureTicketAccess($request->user(), $ticket);
        abort_unless($ticket->canBeRatedBy($request->user()), 403);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'quick_tags' => ['sometimes', 'array', 'list', 'max:4'],
            'quick_tags.*' => ['string', 'distinct', Rule::in(array_merge(...array_values(TicketFeedback::QUICK_TAGS)))],
            'hide_name' => ['sometimes', 'boolean'],
            'reopen_requested' => ['required', 'boolean'],
        ]);
        [$feedback, $created] = DB::transaction(function () use ($request, $ticket, $data, $locale): array {
            $current = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->canBeRatedBy($request->user()), 403);
            $existing = TicketFeedback::where('ticket_id', $current->id)->first();
            if ($existing) {
                return [$existing, false];
            }

            $feedback = TicketFeedback::create($data + ['ticket_id' => $current->id, 'user_id' => $request->user()->id]);
            if ($current->review_required) {
                $current->review_required = false;
                $current->save();
            }
            if (! $feedback->reopen_requested) {
                return [$feedback, true];
            }
            $participants = $current->assignedUsers()->pluck('users.id')->push($current->agent_id, $current->assigned_id)->filter()->unique();
            foreach (User::whereIn('id', $participants)->get() as $user) {
                if ($user->id === $request->user()->id || ! UnitVisibility::scopeTickets(Ticket::query(), $user)->whereKey($ticket->id)->exists()) {
                    continue;
                }
                $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'ticket.follow-up', 'data' => [
                    'title' => 'Permintaan tindak lanjut '.$ticket->ticket_no,
                    'message' => 'Tiket ini memerlukan tindak lanjut.',
                    'url' => route('tickets.show', ['locale' => $locale, 'ticket' => $ticket->id]), 'icon' => 'feedback',
                    'subject_type' => 'ticket',
                    'subject_id' => $ticket->id,
                    'subject_reference' => $ticket->ticket_no,
                ]]);
            }

            return [$feedback, true];
        });

        return response()->json([
            'success' => $created,
            'feedback' => $this->presentFeedback($feedback, $request->user()),
        ], $created ? 200 : 409);
    }

    private function feedbackState(Ticket $ticket, User $viewer): array
    {
        $feedback = TicketFeedback::where('ticket_id', $ticket->id)->first();

        return [
            'feedback' => $this->presentFeedback($feedback, $viewer),
            'can_feedback' => $feedback === null && $ticket->canBeRatedBy($viewer),
        ];
    }

    private function presentFeedback(?TicketFeedback $feedback, User $viewer): ?array
    {
        if (! $feedback) {
            return null;
        }

        $isSuperAdmin = RoleHelpers::userIsSuperAdmin($viewer);
        $canReadDetails = $isSuperAdmin || (int) $feedback->user_id === (int) $viewer->id;

        return [
            'rating' => $feedback->rating,
            'hide_name' => (bool) $feedback->hide_name,
            'reviewer' => $feedback->hide_name && ! $isSuperAdmin ? null : $feedback->reviewer?->display_name,
            'created_at' => $feedback->created_at?->toIso8601String(),
            'updated_at' => $feedback->updated_at?->toIso8601String(),
            'details_visible' => $canReadDetails,
            ...($canReadDetails ? [
                'comment' => $feedback->comment,
                'quick_tags' => $feedback->quick_tags ?? [],
                'reopen_requested' => $feedback->reopen_requested,
            ] : []),
        ];
    }
}
