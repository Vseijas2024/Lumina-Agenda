<?php

use App\Models\Service;
use App\Support\TenantContext;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public int $durationMinutes = 30;

    public string $price = '0.00';

    public bool $isActive = true;

    #[Computed]
    public function tenant()
    {
        return TenantContext::get() ?? auth()->user()?->tenant;
    }

    #[Computed]
    public function services()
    {
        return Service::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();
    }

    public function openCreateForm(): void
    {
        $this->reset(['editingId', 'name', 'durationMinutes', 'price', 'isActive']);
        $this->durationMinutes = 30;
        $this->price = '0.00';
        $this->isActive = true;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function editService(int $serviceId): void
    {
        $service = Service::findOrFail($serviceId);

        $this->editingId = $service->id;
        $this->name = $service->name;
        $this->durationMinutes = (int) $service->duration_minutes;
        $this->price = number_format((float) $service->price, 2, '.', '');
        $this->isActive = (bool) $service->is_active;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->reset(['showForm', 'editingId', 'name']);
        $this->resetValidation();
    }

    public function saveService(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'durationMinutes' => ['required', 'integer', 'min:5', 'max:480'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'isActive' => ['boolean'],
        ]);

        $payload = [
            'name' => $validated['name'],
            'duration_minutes' => $validated['durationMinutes'],
            'price' => $validated['price'],
            'is_active' => $validated['isActive'],
        ];

        if ($this->editingId) {
            Service::query()->whereKey($this->editingId)->update($payload);
        } else {
            Service::create($payload);
        }

        $this->cancelForm();
        unset($this->services);
    }

    public function toggleActive(int $serviceId): void
    {
        $service = Service::find($serviceId);

        if ($service) {
            $service->update(['is_active' => ! $service->is_active]);
            unset($this->services);
        }
    }
};
?>

<div class="max-w-6xl mx-auto p-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">
                Servicios · {{ $this->tenant?->name ?? 'LuminaAgenda' }}
            </h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Administra el catálogo de atención, tiempos estimados y tarifas.
            </p>
        </div>

        @if (! $showForm)
            <button
                type="button"
                wire:click="openCreateForm"
                class="px-4 py-2 rounded-lg bg-slate-900 dark:bg-slate-700 text-white text-sm font-medium hover:bg-slate-800 dark:hover:bg-slate-600"
            >
                + Nuevo servicio
            </button>
        @endif
    </div>

    @if ($showForm)
        <form wire:submit="saveService" class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 p-5 space-y-4 text-slate-900 dark:text-slate-100">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">
                {{ $editingId ? 'Editar servicio' : 'Registrar nuevo servicio' }}
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="lg:col-span-2">
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        Nombre del servicio
                    </label>
                    <input
                        type="text"
                        wire:model="name"
                        placeholder="Ej. Corte clásico, Limpieza dental, Consulta general"
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    >
                    @error('name') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        Duración (minutos)
                    </label>
                    <input
                        type="number"
                        step="5"
                        min="5"
                        wire:model="durationMinutes"
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    >
                    @error('durationMinutes') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        Precio ($)
                    </label>
                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        wire:model="price"
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    >
                    @error('price') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="flex items-center gap-2">
                <input
                    id="isActive"
                    type="checkbox"
                    wire:model="isActive"
                    class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                >
                <label for="isActive" class="text-sm text-slate-700 dark:text-slate-300">
                    Servicio activo (disponible para agendar)
                </label>
            </div>

            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    wire:click="cancelForm"
                    class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 hover:bg-slate-50 text-sm"
                >
                    Cancelar
                </button>
                <button
                    type="submit"
                    class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700"
                >
                    {{ $editingId ? 'Actualizar servicio' : 'Guardar servicio' }}
                </button>
            </div>
        </form>
    @else
        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 overflow-x-auto text-slate-900 dark:text-slate-100">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300">
                    <tr>
                        <th class="py-3 px-4 font-semibold">Servicio</th>
                        <th class="py-3 px-4 font-semibold">Duración</th>
                        <th class="py-3 px-4 font-semibold">Precio</th>
                        <th class="py-3 px-4 font-semibold">Estado</th>
                        <th class="py-3 px-4 font-semibold">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->services as $service)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50">
                            <td class="py-3 px-4 font-medium text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                {{ $service->name }}
                            </td>
                            <td class="py-3 px-4 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                {{ $service->duration_minutes }} min
                            </td>
                            <td class="py-3 px-4 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                ${{ number_format((float) $service->price, 2) }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-xs font-medium {{ $service->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                    {{ $service->is_active ? 'Activo' : 'Inactivo' }}
                                </span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        wire:click="editService({{ $service->id }})"
                                        class="px-2.5 py-1 text-xs font-medium rounded bg-blue-100 text-blue-900 hover:bg-blue-200"
                                    >
                                        Editar
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="toggleActive({{ $service->id }})"
                                        class="px-2.5 py-1 text-xs font-medium rounded {{ $service->is_active ? 'bg-amber-100 text-amber-900 hover:bg-amber-200' : 'bg-emerald-100 text-emerald-900 hover:bg-emerald-200' }}"
                                    >
                                        {{ $service->is_active ? 'Desactivar' : 'Activar' }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 px-4 text-center text-slate-600 dark:text-slate-400">
                                No hay servicios registrados todavía.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>