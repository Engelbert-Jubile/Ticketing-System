<?php

namespace App\Http\Controllers\Main;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\RoleHelpers;
use App\Support\SecurityPolicy;
use App\Support\UserUnitOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /** Tampilkan daftar user. */
    public function report(Request $request): Response|JsonResponse|RedirectResponse
    {
        $this->authorize('viewAny', User::class);

        $viewer = $request->user();
        $allUnits = RoleHelpers::userIsSuperAdmin($viewer);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'unit' => $allUnits ? trim($request->string('unit')->toString()) : '',
            'roles' => $this->normalizeArrayFilter($request->query('roles', [])),
            'per_page' => $this->resolvePerPage((int) $request->query('per_page', 15)),
        ];

        $users = User::query()
            ->with('roles:id,name')
            ->when(! $allUnits, function (Builder $query) use ($viewer) {
                if (blank($viewer->unit)) {
                    $query->whereKey($viewer->getKey());
                } else {
                    $query->where('unit', $viewer->unit);
                }
            })
            ->when($filters['unit'] !== '', function (Builder $query) use ($filters) {
                if ($filters['unit'] === '__none__') {
                    $query->where(fn (Builder $q) => $q->whereNull('unit')->orWhere('unit', ''));
                } else {
                    $query->where('unit', $filters['unit']);
                }
            })
            ->when($filters['q'], function (Builder $query) use ($filters) {
                $search = $filters['q'];
                $query->where(function (Builder $builder) use ($search) {
                    $builder->where('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereRaw("CONCAT(IFNULL(first_name,''),' ',IFNULL(last_name,'')) like ?", ["%{$search}%"]);
                });
            })
            ->when($filters['roles'], function (Builder $query) use ($filters) {
                $query->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', $filters['roles']));
            })
            ->orderBy('username')->orderBy('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        if ($users->currentPage() > $users->lastPage()) {
            return redirect()->to($users->url($users->lastPage()));
        }

        $users->through(fn (User $user) => $this->transformUserSummary($user, $viewer, $request->getRequestUri()));

        if ($request->expectsJson() && $request->header('X-Report-Page') === 'users') {
            return response()->json(['users' => $users]);
        }

        $roleOptions = Role::query()
            ->select(['name'])
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'value' => $role->name,
                'label' => strtoupper($role->name),
            ])->values();

        $unitOptions = null;
        if ($allUnits) {
            $unitOptions = UserUnitOptions::groups();
            $existing = User::query()->whereNotNull('unit')->where('unit', '<>', '')->distinct()->pluck('unit');
            foreach ($existing->diff(UserUnitOptions::assignableValues()) as $value) {
                $unitOptions[str_starts_with($value, 'KFTD ') ? 'plant' : 'unit'][] = $value;
            }
        }

        return Inertia::render('Users/Report', [
            'users' => $users,
            'filters' => $filters,
            'unitOptions' => $unitOptions,
            'roles' => $roleOptions,
        ]);
    }

    /** Detail user. */
    public function show(Request $request, string $locale, User $user): Response
    {
        $this->authorize('view', $user);
        $user->load('roles');
        $from = $request->query('from');
        $reportPaths = [routeLocale('users.report', absolute: false), routeLocale('users.index', absolute: false)];
        $backUrl = is_string($from) && in_array(explode('?', $from, 2)[0], $reportPaths, true) ? $from : $reportPaths[0];

        $canUpdate = $request->user()->can('update', $user);
        $canDelete = $request->user()->can('delete', $user);

        return Inertia::render('Users/Show', [
            'user' => $this->transformUserDetail($user) + [
                'links' => [
                    'edit' => $canUpdate ? routeLocale('users.edit', ['user' => $user->id]) : null,
                    'destroy' => $canDelete ? routeLocale('users.destroy', ['user' => $user->id]) : null,
                ],
                'position' => $user->position,
                'phone_wa' => $user->phone_wa,
                'address' => $user->address,
                'bio' => $user->bio,
                'avatar_template' => $user->avatar_template ?? 'male',
                'photo_url' => $this->directoryPhotoUrl($user),
            ],
            'can' => [
                'update' => $canUpdate,
                'delete' => $canDelete,
            ],
            'meta' => [
                'backUrl' => $backUrl,
            ],
        ]);
    }

    /** Form create. */
    public function create(Request $request): Response
    {
        $this->authorize('create', User::class);

        $viewer = $request->user();
        $viewerIsSuper = RoleHelpers::userIsSuperAdmin($viewer);
        $allowed = $this->allowedRoleValues($viewer);

        return Inertia::render('Users/Create', [
            'roles' => $this->formatRoleOptions($allowed),
            'unitGroups' => UserUnitOptions::groupedOptions(),
            'meta' => [
                'canAssignSuperadmin' => in_array('superadmin', $allowed, true),
                'unitRequired' => ! $viewerIsSuper,
                'backUrl' => routeLocale('users.report'),
                'storeUrl' => routeLocale('users.store'),
                'csrfToken' => csrf_token(),
                'oldInput' => collect($request->old())->only(['username', 'email', 'first_name', 'last_name', 'role', 'unit'])->all(),
            ],
        ]);
    }

    /** Simpan user baru. */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        if (! $request->filled('unit') || trim((string) $request->input('unit')) === '') {
            $request->merge(['unit' => null]);
        }

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', SecurityPolicy::passwordRule()],
            'role' => ['required', 'string', Rule::in(['user', 'admin', 'superadmin'])],
            'unit' => ['nullable', 'string', 'max:120', Rule::in(UserUnitOptions::assignableValues())],
        ], [], ['unit' => __('Head Office/Plant')]);

        // Batas kewenangan pemilih role
        $actor = $request->user();
        $roleValue = RoleHelpers::canonical($validated['role']);
        $validated['role'] = $roleValue ?? $validated['role'];

        $actorIsSuper = RoleHelpers::userIsSuperAdmin($actor);
        if ($actorIsSuper) {
            $allowed = ['user', 'admin', 'superadmin'];
        } else {
            $allowed = ['user'];
        }
        if (! in_array($roleValue, $allowed, true)) {
            return back()->withErrors(['role' => __('Anda tidak berwenang memilih role tersebut.')])->withInput();
        }

        if (! $actorIsSuper && empty($validated['unit'])) {
            return back()->withErrors(['unit' => __('A Head Office/Plant is required when an Admin/User creates an account.')])->withInput();
        }

        // (Opsional) Pastikan hanya satu superadmin
        if ($roleValue === 'superadmin' && User::whereHas('roles', fn ($query) => $query->whereIn('name', ['superadmin', 'Super Admin']))->exists()) {
            return back()->withErrors(['role' => 'Hanya boleh ada satu superadmin.'])->withInput();
        }

        // password akan di-hash otomatis oleh cast 'hashed'
        $user = User::create([
            'username' => $validated['username'],
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'] ?? null,
            'email' => $validated['email'],
            'password' => $validated['password'], // plain; cast yang meng-hash
            'unit' => $validated['unit'] ?? null,
        ]);

        // Pastikan role ada & assign via Spatie
        Role::firstOrCreate(['name' => $validated['role'], 'guard_name' => 'web']);
        $this->authorize('assignRole', $user);
        $user->assignRole($validated['role']);
        app(\App\Services\PortalAudit::class)->change($request, 'roles', 'User #'.$user->id, null, ['roles' => $user->getRoleNames()->all()], ['subject_id' => $user->id]);

        return to_route('users.report', ['locale' => request()->route('locale')])->with('success', 'User created successfully.');
    }

    /** Form edit. */
    public function edit(Request $request, string $locale, User $user): Response
    {
        $this->authorize('update', $user);

        $user->load('roles');
        $viewer = $request->user();
        $viewerIsSuper = RoleHelpers::userIsSuperAdmin($viewer);
        $allowed = $this->allowedRoleValues($viewer, $user);


        return Inertia::render('Users/Edit', [
            'user' => $this->transformUserDetail($user),
            'roles' => $this->formatRoleOptions($allowed),
            'units' => $viewerIsSuper ? UserUnitOptions::options() : [['value' => $viewer->unit, 'label' => $viewer->unit]],
            'can' => [
                'delete' => $viewer->can('delete', $user),
            ],
            'meta' => [
                'from' => $request->query('from'),
                'backUrl' => $request->query('from') ?: routeLocale('users.report'),
                'unitRequired' => ! $viewerIsSuper,
                'updateUrl' => routeLocale('users.update', ['user' => $user->id]),
                'csrfToken' => csrf_token(),
                'oldInput' => collect($request->old())->only(['username', 'email', 'first_name', 'last_name', 'role', 'unit'])->all(),
            ],
        ]);
    }

    /** Simpan perubahan user. */
    public function update(Request $request, string $locale, User $user)
    {
        $this->authorize('update', $user);
        $actor = $request->user();
        $actorIsSuper = RoleHelpers::userIsSuperAdmin($actor);

        if (! $request->filled('unit') || trim((string) $request->input('unit')) === '') {
            $request->merge(['unit' => null]);
        }

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')->ignore($user->id)],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', SecurityPolicy::passwordRule()],
            'role' => ['required', 'string', Rule::in(['user', 'admin', 'superadmin'])],
            'unit' => ['nullable', 'string', 'max:120', Rule::in($actorIsSuper ? UserUnitOptions::assignableValues() : [$actor->unit])],
        ]);

        $roleValue = RoleHelpers::canonical($validated['role']);
        $validated['role'] = $roleValue ?? $validated['role'];

        if ($actorIsSuper) {
            $allowed = ['user', 'admin', 'superadmin'];
        } else {
            $allowed = $user->id === $actor->id ? ['admin'] : ['user'];
        }
        if (! in_array($roleValue, $allowed, true)) {
            return back()->withErrors(['role' => __('Anda tidak berwenang memilih role tersebut.')])->withInput();
        }

        if (! $actorIsSuper && empty($validated['unit'])) {
            return back()->withErrors(['unit' => __('Unit wajib diisi untuk akun yang dikelola Admin/User.')])->withInput();
        }

        if ($roleValue === 'superadmin') {
            $existsOther = User::whereHas('roles', fn ($query) => $query->whereIn('name', ['superadmin', 'Super Admin']))
                ->where('id', '!=', $user->id)
                ->exists();
            if ($existsOther) {
                return back()->withErrors(['role' => __('Sudah ada superadmin lain.')])->withInput();
            }
        }

        $user->fill([
            'username' => $validated['username'],
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'] ?? null,
            'email' => $validated['email'],
            'unit' => $validated['unit'] ?? null,
        ]);
        if (! empty($validated['password'])) {
            $user->password = $validated['password']; // auto-hash by cast
        }
        $user->save();

        // Sinkronisasi role Spatie
        Role::firstOrCreate(['name' => $validated['role'], 'guard_name' => 'web']);
        $this->authorize('assignRole', $user);
        $previousRoles = $user->getRoleNames()->sort()->values()->all();
        $user->syncRoles([$validated['role']]);
        app(\App\Services\PortalAudit::class)->change($request, 'roles', 'User #'.$user->id, ['roles' => $previousRoles], ['roles' => $user->getRoleNames()->sort()->values()->all()], ['subject_id' => $user->id]);

        return to_route('users.report', ['locale' => $locale])->with('success', 'User updated successfully.');
    }

    /** Hapus user. */
    public function destroy(Request $request, string $locale, User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        if (RoleHelpers::userIsSuperAdmin($user)) {
            return back()->withErrors(['delete' => __('Akun superadmin tidak dapat dihapus.')]);
        }

        $user->delete();

        return to_route('users.report', ['locale' => request()->route('locale')])->with('success', 'User deleted successfully.');
    }

    /**
     * @param  array<int,string>  $allowed
     * @return array<int,array{value:string,label:string}>
     */
    private function formatRoleOptions(array $allowed): array
    {
        $roles = RoleHelpers::canonicalizeList($allowed);

        return collect($roles)
            ->map(fn (string $role) => [
                'value' => $role,
                'label' => RoleHelpers::displayLabel($role),
            ])->values()->all();
    }

    private function allowedRoleValues(User $actor, ?User $subject = null): array
    {
        if (RoleHelpers::userIsSuperAdmin($actor)) {
            return ['superadmin', 'admin', 'user'];
        }

        if ($subject && $actor->is($subject)) {
            return ['admin'];
        }

        return ['user'];
    }

    private function normalizeArrayFilter($value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if ($value instanceof \Traversable) {
            $value = iterator_to_array($value);
        }

        if (! is_array($value)) {
            return [];
        }

        return collect($value)
            ->map(fn ($item) => is_string($item) ? trim($item) : $item)
            ->filter(fn ($item) => is_string($item) && $item !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function resolvePerPage(int $perPage): int
    {
        return max(10, min($perPage ?: 15, 100));
    }

    private function transformUserSummary(User $user, User $viewer, string $from): array
    {
        $canView = $viewer->can('view', $user);
        $canUpdate = $canView && $viewer->can('update', $user);
        $canDelete = $canView && $viewer->can('delete', $user);
        $roles = $user->roles->map(function ($role) {
            $canonical = RoleHelpers::canonical($role->name) ?? $role->name;

            return [
                'name' => $canonical,
                'label' => RoleHelpers::displayLabel($role->name),
                'badge' => $this->roleBadgeClass($role->name),
            ];
        })->values()->all();

        return [
            'id' => $user->id,
            'username' => $user->username,
            'name' => trim($user->first_name.' '.($user->last_name ?? '')) ?: null,
            'email' => $user->email,
            'initials' => strtoupper(substr($user->username ?? $user->email, 0, 1)),
            'photo_url' => $canView ? $this->directoryPhotoUrl($user) : null,
            'avatar_template' => $user->avatar_template ?? 'male',
            'roles' => $roles,
            'unit' => $user->unit,
            'links' => [
                'show' => $canView ? routeLocale('users.show', ['user' => $user->id, 'from' => $from]) : null,
                'edit' => $canUpdate ? routeLocale('users.edit', ['user' => $user->id]) : null,
                'destroy' => $canDelete ? routeLocale('users.destroy', ['user' => $user->id]) : null,
            ],
            'can' => [
                'update' => $canUpdate,
                'delete' => $canDelete,
            ],
        ];
    }

    private function directoryPhotoUrl(User $user): ?string
    {
        return $user->photo ? routeLocale('users.photo', [
            'user' => $user,
            'v' => substr(hash('sha256', $user->photo), 0, 16),
        ], absolute: false) : null;
    }

    private function transformUserDetail(User $user): array
    {
        $roles = $user->roles->pluck('name')->map(fn ($name) => [
            'name' => RoleHelpers::canonical($name) ?? $name,
            'label' => RoleHelpers::displayLabel($name),
            'badge' => $this->roleBadgeClass($name),
        ])->values();

        $rolesArray = $roles->all();
        $primaryRole = $rolesArray[0]['name'] ?? null;

        return [
            'id' => $user->id,
            'username' => $user->username,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'roles' => $rolesArray,
            'role' => $primaryRole,
            'unit' => $user->unit,
            'name' => trim($user->first_name.' '.($user->last_name ?? '')),
        ];
    }

    private function roleBadgeClass(?string $role): string
    {
        $normalized = RoleHelpers::normalize($role);

        return match ($normalized) {
            'superadmin' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-200',
            'admin' => 'bg-sky-100 text-sky-700 dark:bg-sky-900/30 dark:text-sky-200',
            default => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
        };
    }
}
