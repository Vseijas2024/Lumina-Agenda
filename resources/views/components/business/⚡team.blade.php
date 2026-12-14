<?php

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public bool $showCreateForm = false;

    public string $statusMessage = '';

    #[Computed]
    public function tenant()
    {
        return TenantContext::get() ?? auth()->user()?->tenant;
    }

    #[Computed]
    public function teamMembers()
    {
        $tenant = $this->tenant;

        if (! $tenant) {
            return collect();
        }

        return User::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('role', ['owner', 'staff'])
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();
    }

    public function toggleCreateForm(): void
    {
        $this->resetValidation();
        $this->showCreateForm = ! $this->showCreateForm;
    }

    public function createStaffMember(): void
    {
        $tenant = $this->tenant;

        if (! $tenant || auth()->user()?->role !== 'owner') {
            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
        ], [
            'email.unique' => 'Ese correo electrónico ya está registrado en el sistema.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        User::create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'staff',
        ]);

        $this->reset(['name', 'email', 'password', 'showCreateForm']);
        unset($this->teamMembers);

        $this->statusMessage = 'Miembro del equipo agregado correctamente.';
    }

    public function resetPassword(int $userId): void
    {
        $tenant = $this->tenant;

        if (! $tenant || auth()->user()?->role !== 'owner') {
            return;
        }

        $member = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('role', 'staff')
            ->whereKey($userId)
            ->first();

        if (! $member) {
            return;
        }

        $member->update([
            'password' => Hash::make('12345678'),
        ]);

        $this->statusMessage = "Contraseña de {$member->name} restablecida a: 12345678";
    }

    public function removeStaffMember(int $userId): void
    {
        $tenant = $this->tenant;

        if (! $tenant || auth()->user()?->role !== 'owner') {
            return;
        }

        $member = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('role', 'staff')
            ->whereKey($userId)
            ->first();

        if (! $member) {
            return;
        }

        $member->delete();
        unset($this->teamMembers);

        $this->statusMessage = 'Miembro del equipo eliminado.';
    }
};
?>

<div class="max-w-6xl mx-auto p-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">
                {{ \Illuminate\Support\Str::plural($this->tenant?->staff_label ?? 'Especialista') }} · {{ $this->tenant?->name ?? 'LuminaAgenda' }}
            </h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Administra las cuentas del equipo para asignar citas en la agenda.
            </p>
        </div>

        <button
            type="button"
            wire:click="toggleCreateForm"
            class="px-4 py-2 rounded-lg bg-slate-900 dark:bg-slate-700 text-white text-sm font-medium hover:bg-slate-800 dark:hover:bg-slate-600"
        >
            {{ $showCreateForm ? 'Cerrar formulario' : '+ Nuevo integrante' }}
        </button>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-900 flex items-center justify-between">
            <span>{{ $statusMessage }}</span>
            <button type="button" wire:click="$set('statusMessage', '')" class="text-xs font-semibold underline">
                Cerrar
            </button>
        </div>
    @endif

    @if ($showCreateForm)
        <form wire:submit="createStaffMember" class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 p-5 space-y-4 text-slate-900 dark:text-slate-100">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">
                Agregar {{ strtolower($this->tenant?->staff_label ?? 'especialista') }}
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Nombre completo</label>
                    <input
                        type="text"
                        wire:model="name"
                        placeholder="Ej. Ana Pérez"
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    >
                    @error('name') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Correo electrónico</label>
                    <input
                        type="email"
                        wire:model="email"
                        placeholder="ana@negocio.com"
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    >
                    @error('email') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Contraseña inicial</label>
                    <input
                        type="password"
                        wire:model="password"
                        placeholder="Mínimo 8 caracteres"
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    >
                    @error('password') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    wire:click="toggleCreateForm"
                    class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 hover:bg-slate-50 text-sm"
                >
                    Cancelar
                </button>
                <button
                    type="submit"
                    class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700"
                >
                    Guardar integrante
                </button>
            </div>
        </form>
    @endif

    <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 overflow-x-auto text-slate-900 dark:text-slate-100">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300">
                <tr>
                    <th class="py-3 px-4 font-semibold">Nombre</th>
                    <th class="py-3 px-4 font-semibold">Correo</th>
                    <th class="py-3 px-4 font-semibold">Rol</th>
                    <th class="py-3 px-4 font-semibold">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-900 dark:text-slate-100">
                @forelse ($this->teamMembers as $member)
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50">
                        <td class="py-3 px-4 font-medium text-slate-900 dark:text-slate-100 whitespace-nowrap">
                            {{ $member->name }}
                        </td>
                        <td class="py-3 px-4 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                            {{ $member->email }}
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            @if ($member->role === 'owner')
                                <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800">
                                    Dueño
                                </span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-800">
                                    {{ $this->tenant?->staff_label ?? 'Especialista' }}
                                </span>
                            @endif
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            @if ($member->role === 'staff' && $member->id !== auth()->id())
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        wire:click="resetPassword({{ $member->id }})"
                                        class="px-2 py-1 text-xs font-medium rounded bg-amber-100 text-amber-900 hover:bg-amber-200"
                                    >
                                        Reset clave
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="removeStaffMember({{ $member->id }})"
                                        wire:confirm="¿Eliminar este integrante del equipo?"
                                        class="px-2 py-1 text-xs font-medium rounded bg-rose-100 text-rose-900 hover:bg-rose-200"
                                    >
                                        Eliminar
                                    </button>
                                </div>
                            @else
                                <span class="text-xs text-slate-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="py-6 px-4 text-center text-slate-600 dark:text-slate-400">
                            Aún no hay integrantes registrados.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>