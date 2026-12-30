<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketDeadlineChange;
use App\Models\TmpUpload;
use App\Models\User;
use App\Support\RoleHelpers;
use App\Support\WorkflowStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TicketLifecycle
{
    public function __construct(private WorkItemDescriptionImages $images) {}

    public static function confirmationRules(): array
    {
        return [
            'confirmation_note' => ['nullable', 'string', 'max:'.WorkItemDescriptionImages::MAX_REQUEST_LENGTH],
            'evidence' => ['nullable', 'array', 'max:10'],
            'evidence.*' => ['uuid', 'distinct'],
        ];
    }

    public static function statusUpdateRules(): array
    {
        return [
            ...self::confirmationRules(),
            'status_note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function changeStatus(Ticket $ticket, User $actor, string $status, array $input = [], bool $rejecting = false): void
    {
        $ticket->ensureEditable($actor);

        if ($ticket->status === $status) {
            return;
        }

        if ($ticket->status === WorkflowStatus::DONE) {
            throw ValidationException::withMessages(['status' => __('Tiket sudah selesai.')]);
        }

        if (! WorkflowStatus::canTransition($ticket->status, $status)) {
            throw ValidationException::withMessages(['status' => __('Transisi status tidak valid.')]);
        }

        if (! $rejecting && ! $ticket->canUserSetStatus($actor, $status)) {
            throw ValidationException::withMessages(['status' => __('Anda tidak memiliki izin untuk mengubah status tiket ini.')]);
        }

        $this->recordStatusUpdate($ticket, $actor, $status, $input);
        if ($status === WorkflowStatus::DONE && $ticket->getRawOriginal('review_required') !== null && $ticket->isRequester($actor)) {
            $ticket->review_required = true;
        }

        $ticket->status = $status;
    }

    public function requiredReviews(User $requester): array
    {
        if (! Schema::hasColumn('tickets', 'review_required') || ! Schema::hasTable('ticket_feedback')) {
            return [];
        }

        return WorkflowStatus::filterStatus(Ticket::query(), WorkflowStatus::DONE)
            ->where('requester_id', $requester->id)
            ->where('review_required', true)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('ticket_feedback')
                ->whereColumn('ticket_feedback.ticket_id', 'tickets.id'))
            ->orderBy('id')
            ->get(['id', 'ticket_no', 'title'])
            ->map(fn (Ticket $ticket) => $ticket->only(['id', 'ticket_no', 'title']))
            ->all();
    }

    public function canEditDeadline(Ticket $ticket, User $actor): bool
    {
        if (in_array($ticket->status, [WorkflowStatus::DONE, WorkflowStatus::CANCELLED], true)
            || (! $ticket->isRequester($actor) && ! $ticket->isAgent($actor))) {
            return false;
        }

        $now = now();
        $deadline = $ticket->deadline();

        return $ticket->status === WorkflowStatus::IN_PROGRESS
            || ($ticket->created_at && $now->lte($ticket->created_at->copy()->addHours(48))
                && (! $deadline || $now->lt($deadline)));
    }

    public function changeDeadline(Ticket $ticket, User $actor, Carbon $deadline, ?string $reason = null): ?TicketDeadlineChange
    {
        $previousDeadline = $ticket->deadline();
        if ($previousDeadline?->eq($deadline)) {
            return null;
        }
        if (! $this->canEditDeadline($ticket, $actor)) {
            $message = $ticket->status === WorkflowStatus::IN_PROGRESS
                ? __('Deadline tiket In Progress hanya dapat diubah oleh requester atau penerima.')
                : __('Deadline dapat diubah oleh requester atau penerima dalam 48 jam sejak tiket dibuat dan sebelum tenggat.');

            throw ValidationException::withMessages(['due_at' => $message]);
        }
        if ($deadline->lt(now())) {
            throw ValidationException::withMessages(['due_at' => __('Deadline harus berada di masa mendatang.')]);
        }

        $reason = trim($reason ?? '');
        if ($reason === '') {
            throw ValidationException::withMessages(['deadline_reason' => __('Alasan perubahan deadline wajib diisi.')]);
        }

        $ticket->due_at = $deadline;
        $ticket->due_date = $deadline->toDateString();

        return $ticket->deadlineChanges()->create([
            'user_id' => $actor->id,
            'previous_due_at' => $previousDeadline,
            'due_at' => $deadline,
            'reason' => $reason,
        ]);
    }

    public function canEditPriority(Ticket $ticket, User $actor): bool
    {
        return $ticket->canBeEditedBy($actor)
            && (RoleHelpers::userIsSuperAdmin($actor)
                || $ticket->isRequester($actor) || $ticket->isAgent($actor));
    }

    public function changePriority(Ticket $ticket, User $actor, string $priority): void
    {
        if ($ticket->priority === $priority) {
            return;
        }

        abort_unless($this->canEditPriority($ticket, $actor), 403);
        $ticket->priorityChanges()->create([
            'user_id' => $actor->id,
            'previous_priority' => $ticket->priority,
            'priority' => $priority,
        ]);
        $ticket->priority = $priority;
    }

    public function history(Ticket $ticket, bool $forPdf = false): array
    {
        $ticket->loadMissing(['confirmations.actor', 'confirmations.evidence', 'deadlineChanges.actor']);
        $statusUpdates = $ticket->confirmations->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();
        $deadlineChanges = $ticket->deadlineChanges->sortByDesc('id')->values();
        $locale = app()->getLocale();
        $rounds = [WorkflowStatus::CONFIRMATION => 0, WorkflowStatus::REVISION => 0];

        $statusChanges = $statusUpdates->map(function ($entry) use ($ticket, $forPdf, $locale, &$rounds) {
            $status = WorkflowStatus::normalize($entry->status ?? WorkflowStatus::CONFIRMATION);
            $noteHtml = $entry->note_html;
            if ($noteHtml) {
                $noteHtml = $forPdf ? $this->images->forPdf($noteHtml, $ticket) : $this->images->forWeb($noteHtml, $ticket);
            }

            return [
                'id' => $entry->id,
                'status' => $status,
                'previous_status' => $entry->previous_status,
                'number' => isset($rounds[$status]) ? ++$rounds[$status] : null,
                'actor' => $entry->actor?->display_name,
                'note' => $entry->note,
                'note_html' => $noteHtml,
                'created_at' => $entry->created_at?->toIso8601String(),
                'evidence' => $entry->evidence->map(fn ($file) => [
                    'id' => $file->id,
                    'name' => $file->original_name,
                    'view_url' => route('attachments.view', ['locale' => $locale, 'attachment' => $file]),
                    'download_url' => route('attachments.download', ['locale' => $locale, 'attachment' => $file]),
                ])->all(),
            ];
        });

        return [
            'confirmations' => $statusChanges->whereNotNull('number')->values()->all(),
            'status_changes' => $statusChanges->all(),
            'deadline_changes' => $deadlineChanges->map(fn ($entry) => [
                'id' => $entry->id,
                'actor' => $entry->actor?->display_name,
                'reason' => $entry->reason,
                'previous_due_at' => $entry->previous_due_at?->toIso8601String(),
                'due_at' => $entry->due_at?->toIso8601String(),
                'created_at' => $entry->created_at?->toIso8601String(),
            ])->all(),
        ];
    }

    public function priorityHistory(Ticket $ticket): array
    {
        return $ticket->priorityChanges()->with('actor')->latest('id')->get()->map(fn ($entry) => [
            'id' => $entry->id,
            'actor' => $entry->actor?->display_name,
            'previous_priority' => $entry->previous_priority,
            'priority' => $entry->priority,
            'created_at' => $entry->created_at?->toIso8601String(),
        ])->all();
    }

    public function closeExpired(?Builder $scope = null, bool $onlyUnworkedOrConfirmation = false): int
    {
        $now = now()->startOfSecond();
        $confirmationCutoff = $now->copy()->subHours(24);
        $closed = 0;
        $scope ??= Ticket::query();
        (clone $scope)->select('id')
            ->where(fn ($query) => $query
                ->whereNotIn('status', ['done', 'completed', 'complete', 'closed', 'cancelled', 'cancel', 'canc'])
                ->orWhereNull('status'))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $confirmation) => WorkflowStatus::filterStatus($confirmation, WorkflowStatus::CONFIRMATION)
                    ->where('confirmation_at', '<=', $confirmationCutoff))
                ->orWhere(fn (Builder $overdue) => $overdue
                    ->when($onlyUnworkedOrConfirmation, fn (Builder $query) => $query->whereNull('worked_on_at'))
                    ->where(fn (Builder $deadline) => $deadline->where('due_at', '<=', $now)
                        ->orWhere(fn (Builder $legacy) => $legacy->whereNull('due_at')->where('due_date', '<=', $now->toDateString())))))
            ->chunkById(200, function ($tickets) use ($scope, $now, $onlyUnworkedOrConfirmation, &$closed): void {
                foreach ($tickets as $candidate) {
                    $transition = DB::transaction(function () use ($scope, $candidate, $now, $onlyUnworkedOrConfirmation): ?array {
                        $ticket = (clone $scope)->lockForUpdate()->find($candidate->id);
                        if (! $ticket || in_array($ticket->status, [WorkflowStatus::DONE, WorkflowStatus::CANCELLED], true)) {
                            return null;
                        }
                        $unworked = $ticket->hasNotStartedWork();
                        $closedWithoutWork = $unworked && $ticket->deadline()?->lt($now);
                        $closeAt = match (true) {
                            $ticket->status === WorkflowStatus::CONFIRMATION => $ticket->confirmation_at?->copy()->addHours(24),
                            $closedWithoutWork => $now,
                            $unworked || $onlyUnworkedOrConfirmation => null,
                            default => $ticket->deadline()?->endOfDay()->setMicrosecond(0),
                        };
                        if (! $closeAt || $closeAt->gt($now)) {
                            return null;
                        }

                        $previousStatus = $ticket->status;
                        if ($closedWithoutWork) {
                            $ticket->closed_without_work = true;
                            $ticket->review_required = false;
                        }
                        $ticket->completed_at = $closeAt;
                        $ticket->status = WorkflowStatus::DONE;
                        $ticket->confirmations()->create([
                            'status' => WorkflowStatus::DONE,
                            'previous_status' => $previousStatus,
                            'note' => '',
                            'created_at' => $closeAt,
                        ]);
                        $ticket->save();

                        return [$ticket, $previousStatus];
                    });

                    if ($transition) {
                        [$ticket, $previousStatus] = $transition;
                        app(WorkItemNotifier::class)->notifyStatusChanged($ticket, $previousStatus);
                        $closed++;
                    }
                }
            });

        return $closed;
    }

    private function recordStatusUpdate(Ticket $ticket, User $actor, string $status, array $input): void
    {
        $ids = array_values(array_unique($input['evidence'] ?? []));

        $uploads = TmpUpload::query()->whereIn('id', $ids)
            ->where('uploaded_by', $actor->id)->lockForUpdate()->get();
        $disk = Storage::disk('public');
        if ($uploads->count() !== count($ids) || $uploads->contains(fn ($upload) => ! $disk->exists($upload->path))) {
            throw ValidationException::withMessages(['evidence' => __('Unggah ulang lampiran bukti yang tidak tersedia.')]);
        }

        $isConfirmation = $status === WorkflowStatus::CONFIRMATION;
        $note = $isConfirmation
            ? $this->images->saveConfirmationNote($input['confirmation_note'] ?? '', $ticket)
            : ['text' => trim($input['status_note'] ?? $input['rejection_reason'] ?? ''), 'html' => null];
        if ($isConfirmation && $ids === [] && ! $note['has_images']) {
            throw ValidationException::withMessages(['evidence' => __('Unggah file bukti atau tempel tangkapan layar di keterangan.')]);
        }

        $confirmation = $ticket->confirmations()->create([
            'status' => $status,
            'previous_status' => $ticket->status,
            'user_id' => $actor->id,
            'note' => $note['text'],
            'note_html' => $note['html'],
        ]);
        foreach ($uploads as $upload) {
            // Retain the temporary upload until the transaction commits.
            $extension = pathinfo($upload->path, PATHINFO_EXTENSION);
            $path = 'attachments/'.now()->format('Y/m').'/'.Str::uuid().($extension ? '.'.$extension : '');
            if (! $disk->copy($upload->path, $path)) {
                throw ValidationException::withMessages(['evidence' => __('Lampiran bukti gagal disimpan.')]);
            }
            DB::afterRollBack(fn () => $disk->delete($path));
            $attachment = $ticket->attachments()->make($upload->only(['original_name', 'mime', 'size', 'uploaded_by']));
            $attachment->path = $path;
            $attachment->ticket_confirmation_id = $confirmation->id;
            $attachment->save();
            $upload->delete();
            DB::afterCommit(fn () => $disk->delete($upload->path));
        }
    }
}
