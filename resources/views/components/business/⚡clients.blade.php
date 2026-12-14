<?php

use App\Models\Appointment;
use App\Models\Client;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $fullName = '';

    public string $phone = '';

    public string $notes = '';

    public ?int $viewingHistoryClientId = null;

    protected function currentTenantId(): ?int
    {
        $tenantId = $this->tenant?->id ?? auth()->user()?->tenant_id;

        return $tenantId ? (int) $tenantId : null;
    }

    #[Computed]
    public function tenant()
    {
        return TenantContext::get() ?? auth()->user()?->tenant;
    }

    #[Computed]
    public function clientLabel(): string
    {
        return $this->tenant?->client_label ?? 'Cliente';
    }

    #[Computed]
    public function staffLabel(): string
    {
        return $this->tenant?->staff_label ?? 'Especialista';
    }

    #[Computed]
    public function clients()
    {
        $term = trim($this->search);
        $tenantId = $this->currentTenantId();

        return Client::query()
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->when($term !== '', function ($query) use ($term) {
                $query->where(function ($sub) use ($term) {
                    $sub->where('full_name', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");
                });
            })
            ->orderBy('full_name')
            ->get();
    }

    #[Computed]
    public function historyClient(): ?Client
    {
        if (! $this->viewingHistoryClientId) {
            return null;
        }

        $tenantId = $this->currentTenantId();

        return Client::query()
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereKey($this->viewingHistoryClientId)
            ->first();
    }

    #[Computed]
    public function clientAppointments()
    {
        $client = $this->historyClient;
        if (! $client) {
            return collect();
        }

        $tenantId = $this->currentTenantId();

        return Appointment::query()
            ->with(['service', 'staff'])
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('client_id', $client->id)
            ->orderByDesc('appointment_date')
            ->orderByDesc('start_time')
            ->get();
    }

    public function updatedSearch(): void
    {
        unset($this->clients);
    }

    public function openHistory(int $clientId): void
    {
        $this->cancelForm();
        $this->viewingHistoryClientId = $clientId;
        unset($this->historyClient, $this->clientAppointments);
    }

    public function closeHistory(): void
    {
        $this->viewingHistoryClientId = null;
        unset($this->historyClient, $this->clientAppointments);
    }

    public function openCreateForm(): void
    {
        $this->closeHistory();
        $this->reset(['editingId', 'fullName', 'phone', 'notes']);
        $this->resetValidation();
        $this->showForm = true;
    }

    public function editClient(int $clientId): void
    {
        $this->closeHistory();
        $tenantId = $this->currentTenantId();

        $client = Client::query()
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->findOrFail($clientId);

        $this->editingId = $client->id;
        $this->fullName = (string) $client->full_name;
        $this->phone = (string) ($client->phone ?? '');
        $this->notes = (string) ($client->notes ?? '');
        $this->resetValidation();
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->reset(['showForm', 'editingId', 'fullName', 'phone', 'notes']);
        $this->resetValidation();
    }

    public function saveClient(): void
    {
        $validated = $this->validate([
            'fullName' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $tenantId = $this->currentTenantId();

        $payload = [
            'full_name' => $validated['fullName'],
            'phone' => $validated['phone'] !== '' ? $validated['phone'] : null,
            'notes' => $validated['notes'] !== '' ? $validated['notes'] : null,
        ];

        if ($this->editingId) {
            Client::query()
                ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
                ->whereKey($this->editingId)
                ->update($payload);
        } else {
            if ($tenantId) {
                $payload['tenant_id'] = $tenantId;
            }
            Client::create($payload);
        }

        $this->cancelForm();
        unset($this->clients);
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'confirmed' => 'Confirmada',
            'completed' => 'Completada',
            'cancelled' => 'Cancelada',
            default => 'Pendiente',
        };
    }

    public function statusBadgeClasses(string $status): string
    {
        return match ($status) {
            'confirmed' => 'bg-blue-100 text-blue-800',
            'completed' => 'bg-emerald-100 text-emerald-800',
            'cancelled' => 'bg-rose-100 text-rose-800',
            default => 'bg-amber-100 text-amber-800',
        };
    }
};
?>

<div class="max-w-6xl mx-auto p-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">
                {{ \Illuminate\Support\Str::plural($this->clientLabel) }} · {{ $this->tenant?->name ?? 'LuminaAgenda' }}
            </h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Directorio, notas e historial de atención de {{ strtolower(\Illuminate\Support\Str::plural($this->clientLabel)) }}.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            @if (! $showForm && ! $viewingHistoryClientId)
                <input
                    type="text"
                    wire:model.live.debounce.250ms="search"
                    placeholder="Buscar por nombre o teléfono..."
                    class="w-full sm:w-64 rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm shadow-sm"
                >

                <button
                    type="button"
                    wire:click="openCreateForm"
                    class="px-4 py-2 rounded-lg bg-slate-900 dark:bg-slate-700 text-white text-sm font-medium hover:bg-slate-800 dark:hover:bg-slate-600 cursor-pointer"
                >
                    + Nuevo {{ strtolower($this->clientLabel) }}
                </button>
            @endif
        </div>
    </div>

    {{-- Panel de historial completo del cliente --}}
    @if ($this->historyClient)
        @php $selectedClient = $this->historyClient; @endphp
        <div class="bg-white dark:bg-slate-900 rounded-xl border border-indigo-200 dark:border-indigo-800 p-6 space-y-5 text-slate-900 dark:text-slate-100 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-200 dark:border-slate-800 pb-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                        Historial de atención
                    </p>
                    <h2 class="text-xl font-bold text-slate-900 dark:text-white mt-0.5">
                        {{ $selectedClient->full_name }}
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Teléfono: {{ $selectedClient->phone ?: 'Sin teléfono registrado' }} · Total de citas: <strong>{{ $this->clientAppointments->count() }}</strong>
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        wire:click="editClient({{ $selectedClient->id }})"
                        class="px-3 py-1.5 rounded-lg bg-blue-100 text-blue-900 hover:bg-blue-200 text-xs font-medium cursor-pointer"
                    >
                        Editar ficha
                    </button>

                    <button
                        type="button"
                        wire:click="closeHistory"
                        class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-800 hover:bg-slate-50 text-xs font-medium cursor-pointer"
                    >
                        Volver al listado
                    </button>
                </div>
            </div>

            {{-- Notas fijas del cliente --}}
            <div class="rounded-lg bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/60 p-3.5 text-xs text-amber-950 dark:text-amber-200">
                <p class="font-semibold uppercase tracking-wider text-[11px] mb-1">
                    Notas generales / preferencias
                </p>
                <p class="text-sm">
                    {{ $selectedClient->notes ?: 'Sin notas generales registradas.' }}
                </p>
            </div>

            {{-- Línea de tiempo de visitas --}}
            <div class="space-y-3">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">
                    Registro cronológico de citas
                </h3>

                @forelse ($this->clientAppointments as $visit)
                    <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/50 p-4 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="text-sm font-semibold text-slate-900 dark:text-white">
                                {{ Carbon::parse($visit->appointment_date)->format('d/m/Y') }}
                                <span class="text-xs font-normal text-slate-500 dark:text-slate-400">
                                    ({{ substr($visit->start_time, 0, 5) }} - {{ substr($visit->end_time, 0, 5) }})
                                </span>
                                · {{ $visit->service?->name ?? 'Servicio' }}
                            </div>

                            <span class="px-2.5 py-0.5 rounded-full text-xs font-medium {{ $this->statusBadgeClasses($visit->status) }}">
                                {{ $this->statusLabel($visit->status) }}
                            </span>
                        </div>

                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ $this->staffLabel }}: <strong class="text-slate-700 dark:text-slate-300">{{ $visit->staff?->name ?? 'Por asignar' }}</strong>
                        </p>

                        @if (filled($visit->visit_notes))
                            <div class="rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 p-3 text-sm text-slate-800 dark:text-slate-200 whitespace-pre-line">
                                {{ $visit->visit_notes }}
                            </div>
                        @else
                            <p class="text-xs italic text-slate-400">
                                Sin observaciones registradas para esta sesión.
                            </p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500 dark:text-slate-400 py-4 text-center border border-dashed border-slate-300 dark:border-slate-700 rounded-xl">
                        Este {{ strtolower($this->clientLabel) }} aún no tiene citas registradas.
                    </p>
                @endforelse
            </div>
        </div>
    @elseif ($showForm)
        <form wire:submit="saveClient" class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 p-5 space-y-4 text-slate-900 dark:text-slate-100">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">
                {{ $editingId ? 'Editar ' . strtolower($this->clientLabel) : 'Registrar ' . strtolower($this->clientLabel) }}
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        Nombre completo
                    </label>
                    <input
                        type="text"
                        wire:model="fullName"
                        placeholder="Ej. Laura Pérez"
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    >
                    @error('fullName') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        Teléfono / WhatsApp
                    </label>
                    <input
                        type="text"
                        wire:model="phone"
                        placeholder="Ej. 555-0103"
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    >
                    @error('phone') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Notas (opcional)
                </label>
                <textarea
                    rows="2"
                    wire:model="notes"
                    placeholder="Preferencias, alergias, estilo de corte o recordatorios..."
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                ></textarea>
                @error('notes') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>

            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    wire:click="cancelForm"
                    class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 hover:bg-slate-50 text-sm cursor-pointer"
                >
                    Cancelar
                </button>
                <button
                    type="submit"
                    class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700 cursor-pointer"
                >
                    {{ $editingId ? 'Actualizar' : 'Guardar' }}
                </button>
            </div>
        </form>
    @else
        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 overflow-x-auto text-slate-900 dark:text-slate-100">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300">
                    <tr>
                        <th class="py-3 px-4 font-semibold">{{ $this->clientLabel }}</th>
                        <th class="py-3 px-4 font-semibold">Teléfono</th>
                        <th class="py-3 px-4 font-semibold">Notas</th>
                        <th class="py-3 px-4 font-semibold">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->clients as $client)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50">
                            <td class="py-3 px-4 font-medium text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                {{ $client->full_name }}
                            </td>
                            <td class="py-3 px-4 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                {{ $client->phone ?? '—' }}
                            </td>
                            <td class="py-3 px-4 text-slate-700 dark:text-slate-300 max-w-md truncate">
                                {{ $client->notes ?? '—' }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        wire:click="openHistory({{ $client->id }})"
                                        class="px-2.5 py-1 text-xs font-medium rounded bg-indigo-100 text-indigo-900 hover:bg-indigo-200 cursor-pointer"
                                    >
                                        Historial
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="editClient({{ $client->id }})"
                                        class="px-2.5 py-1 text-xs font-medium rounded bg-blue-100 text-blue-900 hover:bg-blue-200 cursor-pointer"
                                    >
                                        Editar
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6 px-4 text-center text-slate-600 dark:text-slate-400">
                                No hay registros para mostrar.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>