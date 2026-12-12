<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeDocument;
use App\Models\KnowledgeEntry;
use App\Models\User;
use App\Support\RoleHelpers;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class KnowledgeController extends Controller
{
    private const DOCUMENT_TYPES = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public function index(Request $request, string $locale)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'kind' => ['nullable', Rule::in(KnowledgeEntry::KINDS)],
            'category' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['published', 'draft'])],
            'sort' => ['nullable', Rule::in(['updated', 'title'])],
        ]);

        $user = $request->user();
        $visible = KnowledgeEntry::visibleTo($user);
        $counts = (clone $visible)->selectRaw('kind, COUNT(*) AS total')->groupBy('kind')->pluck('total', 'kind');
        $categories = (clone $visible)->whereNotNull('category')->where('category', '!=', '')
            ->distinct()->orderBy('category')->pluck('category');
        $entries = $visible->withCount('documents')
            ->when(isset($filters['q']), function ($query) use ($filters) {
                $pattern = '%'.$filters['q'].'%';
                $query->where(fn ($matches) => $matches->where('title', 'like', $pattern)
                    ->orWhere('category', 'like', $pattern)->orWhere('body', 'like', $pattern)
                    ->orWhereHas('documents', fn ($files) => $files->where('name', 'like', $pattern)));
            })
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))
            ->when(isset($filters['category']), fn ($query) => $query->where('category', $filters['category']))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('published', $status === 'published'));

        if (($filters['sort'] ?? null) === 'title') {
            $entries->orderBy('title');
        } else {
            $entries->latest('updated_at');
        }

        return Inertia::render('Knowledge/Index', [
            ...$this->pageProps($user, $locale),
            'entries' => $entries->orderByDesc('id')->paginate(12)->appends(array_filter($filters, fn ($value) => $value !== null))
                ->through(fn (KnowledgeEntry $entry) => [
                    ...$this->entrySummary($entry, $locale),
                    'excerpt' => Str::limit(Str::squish($entry->body), 150),
                    'documents_count' => $entry->documents_count,
                ]),
            'categories' => $categories,
            'counts' => $counts,
            'filters' => $filters,
            'has_drafts' => KnowledgeEntry::visibleTo($user)->where('published', false)->exists(),
        ]);
    }

    public function show(Request $request, string $locale, int $entry)
    {
        $user = $request->user();
        $entry = KnowledgeEntry::visibleTo($user)->with('documents')->findOrFail($entry);
        $canEdit = $this->canEdit($user, $entry);

        return Inertia::render('Knowledge/Index', [
            ...$this->pageProps($user, $locale),
            'entry' => [
                ...$this->entrySummary($entry, $locale),
                'body' => $entry->body,
                'checklist' => $entry->checklist ?? [],
                'default_assignee_id' => $canEdit ? $entry->default_assignee_id : null,
                'can_edit' => $canEdit,
                'delete_url' => $canEdit ? route('knowledge.destroy', ['locale' => $locale, 'entry' => $entry], false) : null,
                'documents' => $entry->documents->map(fn (KnowledgeDocument $document) => $this->documentProps($document, $entry, $locale)),
            ],
        ]);
    }

    public function document(Request $request, string $locale, int $entry, int $document)
    {
        $entry = KnowledgeEntry::visibleTo($request->user())->findOrFail($entry);
        $document = $entry->documents()->findOrFail($document);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->path), 404);

        $disposition = $request->boolean('preview') && $document->mime_type === 'application/pdf' ? 'inline' : 'attachment';

        return $disk->response($document->path, $document->name, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $disposition);
    }

    public function save(Request $request, string $locale)
    {
        $user = $request->user();
        abort_unless($this->canManage($user), 403);

        $file = $request->file('document');
        $extension = $file instanceof UploadedFile ? strtolower($file->getClientOriginalExtension()) : '';
        $kind = $request->input('kind');
        $isTemplate = $kind !== KnowledgeEntry::GUIDE && in_array($kind, KnowledgeEntry::KINDS, true);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'kind' => ['required', Rule::in(KnowledgeEntry::KINDS)],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', Rule::requiredIf($isTemplate), 'string', 'max:20000'],
            'category' => ['nullable', 'string', 'max:100'],
            'published' => ['required', 'boolean'],
            'checklist' => ['sometimes', 'array', 'max:30'],
            'checklist.*' => ['required', 'string', 'max:255'],
            'default_assignee_id' => ['exclude_unless:kind,'.KnowledgeEntry::TICKET_TEMPLATE, 'nullable', 'integer', Rule::exists('users', 'id')->where(fn ($query) => $query->whereNull('deleted_at')
                ->when(! RoleHelpers::userIsSuperAdmin($user), fn ($query) => $query->where('unit', $user->unit)))],
            'document' => ['bail', 'nullable', 'file', 'max:10240', 'extensions:pdf,doc,docx',
                'mimes:'.(isset(self::DOCUMENT_TYPES[$extension]) ? $extension : 'pdf,doc,docx')],
            'remove_documents' => ['sometimes', 'array'],
            'remove_documents.*' => ['required', 'integer', 'distinct'],
        ]);

        $existing = isset($data['id']) ? KnowledgeEntry::visibleTo($user)->findOrFail($data['id']) : null;
        abort_if($existing && ! $this->canEdit($user, $existing), 403);

        $path = null;
        if ($file instanceof UploadedFile) {
            $path = $file->storeAs('knowledge', Str::uuid().'.'.$extension, 'local');
            if ($path === false) {
                throw ValidationException::withMessages(['document' => __('Dokumen tidak dapat disimpan. Coba lagi.')]);
            }
        }

        try {
            [$entry, $removedPaths] = DB::transaction(function () use ($user, $existing, $data, $file, $extension, $path, $isTemplate) {
                $entry = $existing
                    ? KnowledgeEntry::visibleTo($user)->lockForUpdate()->findOrFail($existing->id)
                    : new KnowledgeEntry(['author_id' => $user->id, 'unit' => $user->unit ?: null]);
                abort_if($entry->exists && ! $this->canEdit($user, $entry), 403);

                $removed = $entry->documents()->whereIn('id', $data['remove_documents'] ?? []);
                $removedPaths = $entry->exists ? $removed->pluck('path')->all() : [];
                $body = $data['body'] ?? '';
                if ($body === '' && $path === null && (! $entry->exists || $entry->documents()->count() === count($removedPaths))) {
                    throw ValidationException::withMessages(['body' => __('Isi panduan atau unggah satu dokumen.')]);
                }

                $entry->fill([
                    'kind' => $data['kind'],
                    'title' => $data['title'],
                    'body' => $body,
                    'category' => $data['category'] ?? null,
                    'published' => $data['published'],
                    'checklist' => $isTemplate ? $data['checklist'] ?? [] : null,
                    'default_assignee_id' => $data['default_assignee_id'] ?? null,
                ])->save();

                if ($removedPaths !== []) {
                    $removed->delete();
                }
                if ($path !== null) {
                    $stem = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                    $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '_', $stem);
                    $entry->documents()->create([
                        'name' => mb_substr($name ?: 'document', 0, 254 - strlen($extension)).'.'.$extension,
                        'path' => $path,
                        'mime_type' => self::DOCUMENT_TYPES[$extension],
                        'size' => $file->getSize(),
                    ]);
                }

                return [$entry, $removedPaths];
            });
        } catch (\Throwable $error) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        if ($removedPaths !== []) {
            Storage::disk('local')->delete($removedPaths);
        }

        return redirect()->route('knowledge.show', ['locale' => $locale, 'entry' => $entry])
            ->with('success', __('Artikel atau template tersimpan.'));
    }

    public function destroy(Request $request, string $locale, int $entry)
    {
        $user = $request->user();
        abort_unless($this->canManage($user), 403);
        $paths = DB::transaction(function () use ($user, $entry) {
            $entry = KnowledgeEntry::visibleTo($user)->lockForUpdate()->findOrFail($entry);
            abort_unless($this->canEdit($user, $entry), 403);
            $paths = $entry->documents()->pluck('path')->all();
            $entry->delete();

            return $paths;
        });
        if ($paths !== []) {
            Storage::disk('local')->delete($paths);
        }

        return redirect()->route('knowledge.index', ['locale' => $locale])->with('success', __('Panduan atau template dihapus.'));
    }

    private function canManage(User $user): bool
    {
        return RoleHelpers::userIsSuperAdmin($user) || ($user->hasRole('admin') && trim((string) $user->unit) !== '');
    }

    private function canEdit(User $user, KnowledgeEntry $entry): bool
    {
        return $this->canManage($user) && (RoleHelpers::userIsSuperAdmin($user) || (int) $entry->author_id === (int) $user->id);
    }

    private function pageProps(User $user, string $locale): array
    {
        $canManage = $this->canManage($user);

        return [
            'can_manage' => $canManage,
            'kinds' => [
                ['value' => KnowledgeEntry::GUIDE, 'label' => __('Panduan'), 'icon' => 'menu_book'],
                ['value' => KnowledgeEntry::TICKET_TEMPLATE, 'label' => __('Template ticket'), 'icon' => 'confirmation_number'],
                ['value' => KnowledgeEntry::TASK_TEMPLATE, 'label' => __('Template task'), 'icon' => 'task_alt'],
                ['value' => KnowledgeEntry::PROJECT_TEMPLATE, 'label' => __('Template project'), 'icon' => 'folder_open'],
            ],
            'index_url' => route('knowledge.index', ['locale' => $locale], false),
            'save_url' => $canManage ? route('knowledge.save', ['locale' => $locale], false) : null,
            'assignees' => $canManage ? User::query()
                ->when(! RoleHelpers::userIsSuperAdmin($user), fn ($query) => $query->where('unit', $user->unit))
                ->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'unit']) : [],
        ];
    }

    private function entrySummary(KnowledgeEntry $entry, string $locale): array
    {
        return [
            ...$entry->only('id', 'kind', 'title', 'category', 'published', 'unit', 'updated_at'),
            'url' => route('knowledge.show', ['locale' => $locale, 'entry' => $entry], false),
            'use_url' => $entry->kind === KnowledgeEntry::TICKET_TEMPLATE && $entry->published
                ? route('tickets.create', ['locale' => $locale, 'template' => $entry->id], false) : null,
        ];
    }

    private function documentProps(KnowledgeDocument $document, KnowledgeEntry $entry, string $locale): array
    {
        $params = ['locale' => $locale, 'entry' => $entry, 'document' => $document];

        return [
            ...$document->only('id', 'name', 'size', 'mime_type'),
            'download_url' => route('knowledge.document', $params, false),
            'preview_url' => in_array($document->mime_type, [self::DOCUMENT_TYPES['pdf'], self::DOCUMENT_TYPES['docx']], true)
                ? route('knowledge.document', $params + ['preview' => 1], false) : null,
        ];
    }
}
