<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public bool $showCreateForm = false;

    public string $businessName = '';

    public string $slug = '';

    public string $ownerName = '';

    public string $ownerEmail = '';

    public string $ownerPassword = '';

    public string $whatsappNumber = '';

    public string $clientLabel = 'Cliente';

    public string $staffLabel = 'Especialista';

    public string $statusMessage = '';

    public function updatedBusinessName(string $value): void
    {
        $this->slug = Str::slug($value);
    }

    public function updatedSlug(string $value): void
    {
        $this->slug = Str::slug($value);
    }

    #[Computed]
    public function tenants()
    {
        return Tenant::query()
            ->withCount('users')
            ->orderByDesc('created_at')
            ->get();
    }

    public function toggleCreateForm(): void
    {
        $this->resetValidation();
        $this->showCreateForm = ! $this->showCreateForm;
    }

    public function createTenant(): void
    {
        abort_unless(auth()->user()?->role === 'super_admin', 403);

        $this->businessName = trim($this->businessName);
        $this->ownerName = trim($this->ownerName);
        $this->ownerEmail = strtolower(trim($this->ownerEmail));
        $this->clientLabel = trim($this->clientLabel);
        $this->staffLabel = trim($this->staffLabel);
        $this->slug = Str::slug($this->slug !== '' ? $this->slug : $this->businessName);

        $cleanWhatsapp = preg_replace('/\D+/', '', $this->whatsappNumber ?? '');
        $this->whatsappNumber = $cleanWhatsapp !== '' ? $cleanWhatsapp : '';

        $validated = $this->validate([
            'businessName' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:120', Rule::unique('tenants', 'slug')],
            'ownerName' => ['required', 'string', 'max:120'],
            'ownerEmail' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'ownerPassword' => ['required', 'string', 'min:8'],
            'whatsappNumber' => ['nullable', 'string', 'min:7', 'max:20'],
            'clientLabel' => ['required', 'string', 'max:40'],
            'staffLabel' => ['required', 'string', 'max:40'],
        ], [
            'businessName.required' => 'El nombre del negocio es obligatorio.',
            'slug.required' => 'El identificador de URL (slug) es obligatorio.',
            'slug.unique' => 'Ya existe un negocio con ese identificador (slug).',
            'ownerName.required' => 'El nombre del dueño es obligatorio.',
            'ownerEmail.required' => 'El correo del dueño es obligatorio.',
            'ownerEmail.email' => 'Ingresa un correo electrónico válido.',
            'ownerEmail.unique' => 'Ese correo ya está registrado.',
            'ownerPassword.required' => 'La contraseña inicial es obligatoria.',
            'ownerPassword.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'whatsappNumber.min' => 'El número de WhatsApp debe tener al menos 7 dígitos.',
            'clientLabel.required' => 'La etiqueta de clientes es obligatoria.',
            'staffLabel.required' => 'La etiqueta de equipo es obligatoria.',
        ]);

        DB::transaction(function () use ($validated) {
            $tenant = Tenant::create([
                'name' => $validated['businessName'],
                'slug' => $validated['slug'],
                'whatsapp_number' => $validated['whatsappNumber'] !== '' ? $validated['whatsappNumber'] : null,
                'primary_color' => '#0f172a',
                'client_label' => $validated['clientLabel'],
                'staff_label' => $validated['staffLabel'],
                'open_time' => '08:00:00',
                'close_time' => '18:00:00',
                'is_active' => true,
            ]);

            User::create([
                'tenant_id' => $tenant->id,
                'name' => $validated['ownerName'],
                'email' => $validated['ownerEmail'],
                'password' => Hash::make($validated['ownerPassword']),
                'role' => 'owner',
            ]);
        });

        $this->reset([
            'businessName',
            'slug',
            'ownerName',
            'ownerEmail',
            'ownerPassword',
            'whatsappNumber',
            'showCreateForm',
        ]);
        $this->clientLabel = 'Cliente';
        $this->staffLabel = 'Especialista';

        unset($this->tenants);
        $this->statusMessage = 'Negocio y cuenta de dueño creados correctamente.';
    }

    public function toggleTenantStatus(int $tenantId): void
    {
        abort_unless(auth()->user()?->role === 'super_admin', 403);

        $tenant = Tenant::find($tenantId);

        if (! $tenant) {
            return;
        }

        $nextState = ! ($tenant->is_active ?? true);

        $tenant->update([
            'is_active' => $nextState,
        ]);

        unset($this->tenants);
        $this->statusMessage = $nextState
            ? "El negocio {$tenant->name} ahora está Activo."
            : "El negocio {$tenant->name} ahora está Suspendido.";
    }
};
?>

<div class="max-w-6xl mx-auto p-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">
                Administración de Negocios · LuminaAgenda
            </h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Crea nuevas cuentas cliente y controla el acceso activo de cada negocio.
            </p>
        </div>

        <button
            type="button"
            wire:click="toggleCreateForm"
            class="px-4 py-2 rounded-lg bg-slate-900 dark:bg-slate-700 text-white text-sm font-medium hover:bg-slate-800 dark:hover:bg-slate-600 cursor-pointer"
        >
            {{ $showCreateForm ? 'Cerrar formulario' : '+ Nuevo negocio' }}
        </button>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-900 flex items-center justify-between">
            <span>{{ $statusMessage }}</span>
            <button type="button" wire:click="$set('statusMessage', '')" class="text-xs font-semibold underline cursor-pointer">
                Cerrar
            </button>
        </div>
    @endif

    @if ($showCreateForm)
        <form wire:submit="createTenant" class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 p-5 space-y-5 text-slate-900 dark:text-slate-100">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">
                Registrar nuevo negocio cliente
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Nombre del negocio</label>
                    <input type="text" wire:model.live="businessName" placeholder="Ej. Clínica Dental Sonrisa" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                    @error('businessName') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Identificador URL (slug)</label>
                    <input type="text" wire:model.blur="slug" placeholder="clinica-dental-sonrisa" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                    @error('slug') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">WhatsApp del negocio</label>
                    <input type="text" wire:model="whatsappNumber" placeholder="584120000000" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                    @error('whatsappNumber') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Etiqueta de clientes</label>
                    <input type="text" wire:model="clientLabel" placeholder="Cliente / Paciente" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                    @error('clientLabel') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Etiqueta de equipo</label>
                    <input type="text" wire:model="staffLabel" placeholder="Especialista / Doctor / Barbero" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                    @error('staffLabel') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="border-t border-slate-200 dark:border-slate-700 pt-4">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-3">
                    Cuenta del dueño inicial
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Nombre del dueño</label>
                        <input type="text" wire:model="ownerName" placeholder="Dr. Luis Gómez" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                        @error('ownerName') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Correo de acceso</label>
                        <input type="email" wire:model="ownerEmail" placeholder="luis@clinica.com" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                        @error('ownerEmail') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Contraseña inicial</label>
                        <input type="password" wire:model="ownerPassword" placeholder="Mínimo 8 caracteres" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                        @error('ownerPassword') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    wire:click="toggleCreateForm"
                    class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 hover:bg-slate-50 text-sm cursor-pointer"
                >
                    Cancelar
                </button>
                <button
                    type="submit"
                    class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700 cursor-pointer"
                >
                    Crear negocio
                </button>
            </div>
        </form>
    @endif

    <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 overflow-x-auto text-slate-900 dark:text-slate-100">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300">
                <tr>
                    <th class="py-3 px-4 font-semibold">Negocio</th>
                    <th class="py-3 px-4 font-semibold">Portal público</th>
                    <th class="py-3 px-4 font-semibold">Usuarios</th>
                    <th class="py-3 px-4 font-semibold">Estado</th>
                    <th class="py-3 px-4 font-semibold">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-900 dark:text-slate-100">
                @forelse ($this->tenants as $tenant)
                    @php $active = $tenant->is_active ?? true; @endphp
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50">
                        <td class="py-3 px-4 font-medium text-slate-900 dark:text-slate-100 whitespace-nowrap">
                            {{ $tenant->name }}
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            <a
                                href="{{ route('public.booking', ['slug' => $tenant->slug]) }}"
                                target="_blank"
                                rel="noopener"
                                class="text-xs font-mono text-indigo-400 hover:underline"
                            >
                                /reservar/{{ $tenant->slug }} ↗
                            </a>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            {{ $tenant->users_count }}
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            @if ($active)
                                <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                                    Activo
                                </span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-rose-100 text-rose-800">
                                    Suspendido
                                </span>
                            @endif
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            <button
                                type="button"
                                wire:click="toggleTenantStatus({{ $tenant->id }})"
                                class="px-2.5 py-1 text-xs font-medium rounded cursor-pointer {{ $active ? 'bg-amber-100 text-amber-900 hover:bg-amber-200' : 'bg-emerald-100 text-emerald-900 hover:bg-emerald-200' }}"
                            >
                                {{ $active ? 'Suspender' : 'Activar' }}
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="py-6 px-4 text-center text-slate-600 dark:text-slate-400">
                            No hay negocios registrados aún.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>