<?php

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $selectedDate = '';

    public bool $showCreateForm = false;

    public ?int $clientId = null;

    public ?int $serviceId = null;

    public ?int $staffId = null;

    public string $startTime = '09:00';

    public string $endTime = '09:45';

    // Estado para ver/editar el registro de atención (visit_notes)
    public ?int $editingNotesAppointmentId = null;

    public string $visitNotesInput = '';

    public ?string $notesSavedNotice = null;

    public function mount(): void
    {
        $this->selectedDate = Carbon::today()->toDateString();

        if (auth()->user()?->role === 'staff') {
            $this->staffId = auth()->id();
        }
    }

    public function updatedServiceId($value): void
    {
        $this->recalculateEndTime();
    }

    public function updatedStartTime($value): void
    {
        $this->recalculateEndTime();
    }

    protected function recalculateEndTime(): void
    {
        if (! $this->serviceId || ! $this->startTime) {
            return;
        }

        $service = Service::find($this->serviceId);

        if ($service && $service->duration_minutes) {
            $this->endTime = Carbon::createFromFormat('H:i', $this->startTime)
                ->addMinutes((int) $service->duration_minutes)
                ->format('H:i');
        }
    }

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
    public function appointments()
    {
        $user = auth()->user();
        $tenantId = $this->currentTenantId();

        $query = Appointment::query()
            ->with(['client', 'service', 'staff'])
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereDate('appointment_date', $this->selectedDate)
            ->orderBy('start_time');

        if ($user && $user->role === 'staff') {
            $query->where('staff_id', $user->id);
        }

        return $query->get();
    }

    #[Computed]
    public function stats(): array
    {
        $activeItems = $this->appointments->where('status', '!=', 'cancelled');

        return [
            'total' => $activeItems->count(),
            'pending' => $activeItems->where('status', 'pending')->count(),
            'revenue' => $activeItems->sum(fn ($apt) => (float) ($apt->service?->price ?? 0)),
        ];
    }

    #[Computed]
    public function activeServicesCount(): int
    {
        $tenantId = $this->currentTenantId();

        return Service::query()
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('is_active', true)
            ->count();
    }

    #[Computed]
    public function services()
    {
        $tenantId = $this->currentTenantId();

        return Service::query()
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function clients()
    {
        $tenantId = $this->currentTenantId();

        return Client::query()
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->orderBy('full_name')
            ->get();
    }

    #[Computed]
    public function staffMembers()
    {
        $tenantId = $this->currentTenantId();

        $query = User::query()
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereIn('role', ['owner', 'staff'])
            ->orderBy('name');

        if (auth()->user()?->role === 'staff') {
            $query->whereKey(auth()->id());
        }

        return $query->get();
    }

    #[Computed]
    public function activeNotesAppointment(): ?Appointment
    {
        if (! $this->editingNotesAppointmentId) {
            return null;
        }

        $tenantId = $this->currentTenantId();

        $query = Appointment::query()
            ->with(['client', 'service', 'staff'])
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereKey($this->editingNotesAppointmentId);

        if (auth()->user()?->role === 'staff') {
            $query->where('staff_id', auth()->id());
        }

        return $query->first();
    }

    #[Computed]
    public function previousClientVisit(): ?Appointment
    {
        $current = $this->activeNotesAppointment;
        if (! $current || ! $current->client_id) {
            return null;
        }

        $tenantId = $this->currentTenantId() ?? $current->tenant_id;

        return Appointment::query()
            ->with(['service', 'staff'])
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('client_id', $current->client_id)
            ->where('id', '!=', $current->id)
            ->whereNotNull('visit_notes')
            ->where('visit_notes', '!=', '')
            ->orderByDesc('appointment_date')
            ->orderByDesc('start_time')
            ->first();
    }

    public function openNotesPanel(int $appointmentId): void
    {
        $this->showCreateForm = false;
        $this->notesSavedNotice = null;
        $this->editingNotesAppointmentId = $appointmentId;

        unset($this->activeNotesAppointment, $this->previousClientVisit);

        $appointment = $this->activeNotesAppointment;
        if (! $appointment) {
            $this->editingNotesAppointmentId = null;
            return;
        }

        $this->visitNotesInput = (string) ($appointment->visit_notes ?? '');
    }

    public function closeNotesPanel(): void
    {
        $this->editingNotesAppointmentId = null;
        $this->visitNotesInput = '';
        unset($this->activeNotesAppointment, $this->previousClientVisit);
    }

    public function saveVisitNotes(bool $markCompleted = false): void
    {
        $this->validate([
            'visitNotesInput' => ['nullable', 'string', 'max:2000'],
        ], [
            'visitNotesInput.max' => 'El registro de atención no debe superar los 2000 caracteres.',
        ]);

        $appointment = $this->activeNotesAppointment;
        if (! $appointment) {
            return;
        }

        $payload = [
            'visit_notes' => trim($this->visitNotesInput) !== '' ? trim($this->visitNotesInput) : null,
        ];

        if ($markCompleted && $appointment->status !== 'cancelled') {
            $payload['status'] = 'completed';
        }

        $appointment->update($payload);

        $clientName = $appointment->client?->full_name ?? 'el registro';
        $this->notesSavedNotice = $markCompleted
            ? "Registro guardado y cita de {$clientName} marcada como completada."
            : "Registro de atención de {$clientName} guardado correctamente.";

        $this->closeNotesPanel();
        unset($this->appointments, $this->stats);
    }

    public function toggleCreateForm(): void
    {
        $this->resetValidation();
        $this->closeNotesPanel();
        $this->showCreateForm = ! $this->showCreateForm;

        if (auth()->user()?->role === 'staff') {
            $this->staffId = auth()->id();
        }
    }

    public function createAppointment(): void
    {
        $user = auth()->user();
        $tenantId = $this->currentTenantId();

        $validated = $this->validate([
            'clientId' => ['required', 'integer', 'exists:clients,id'],
            'serviceId' => ['required', 'integer', 'exists:services,id'],
            'staffId' => ['nullable', 'integer', 'exists:users,id'],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i', 'after:startTime'],
        ]);

        $staffId = $user?->role === 'staff'
            ? $user->id
            : $validated['staffId'];

        $startFormatted = $validated['startTime'].':00';
        $endFormatted = $validated['endTime'].':00';

        if ($staffId) {
            $hasOverlap = Appointment::query()
                ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
                ->where('staff_id', $staffId)
                ->whereDate('appointment_date', $this->selectedDate)
                ->whereIn('status', ['pending', 'confirmed'])
                ->where('start_time', '<', $endFormatted)
                ->where('end_time', '>', $startFormatted)
                ->exists();

            if ($hasOverlap) {
                $this->addError('startTime', 'Este especialista ya tiene una cita activa en ese horario.');
                return;
            }
        }

        $data = [
            'client_id' => $validated['clientId'],
            'service_id' => $validated['serviceId'],
            'staff_id' => $staffId,
            'appointment_date' => $this->selectedDate,
            'start_time' => $startFormatted,
            'end_time' => $endFormatted,
            'status' => 'pending',
        ];

        if ($tenantId) {
            $data['tenant_id'] = $tenantId;
        }

        Appointment::create($data);

        $this->reset(['clientId', 'serviceId', 'showCreateForm']);

        if ($user?->role === 'staff') {
            $this->staffId = $user->id;
        } else {
            $this->reset('staffId');
        }

        unset($this->appointments, $this->stats);
    }

    public function updateStatus(int $appointmentId, string $status): void
    {
        if (! in_array($status, ['pending', 'confirmed', 'completed', 'cancelled'], true)) {
            return;
        }

        $tenantId = $this->currentTenantId();
        $query = Appointment::query()
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereKey($appointmentId);

        if (auth()->user()?->role === 'staff') {
            $query->where('staff_id', auth()->id());
        }

        $appointment = $query->first();

        if ($appointment) {
            $appointment->update(['status' => $status]);
            unset($this->appointments, $this->stats);
        }
    }

    public function whatsappUrl($appointment): ?string
    {
        $rawPhone = preg_replace('/\D+/', '', (string) ($appointment->client?->phone ?? ''));

        if ($rawPhone === '') {
            return null;
        }

        $businessName = $this->tenant?->name ?? 'LuminaAgenda';
        $clientName = $appointment->client?->full_name ?? 'hola';
        $serviceName = $appointment->service?->name ?? 'tu cita';
        $dateFormatted = Carbon::parse($appointment->appointment_date)->format('d/m/Y');
        $timeFormatted = substr((string) $appointment->start_time, 0, 5);

        $message = "Hola {$clientName}, te escribimos de {$businessName} para confirmar tu cita de {$serviceName} el {$dateFormatted} a las {$timeFormatted}.";

        return 'https://wa.me/' . $rawPhone . '?text=' . urlencode($message);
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

<div @if (! $showCreateForm && ! $editingNotesAppointmentId) wire:poll.15s @endif class="max-w-6xl mx-auto p-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">
                {{ $this->tenant?->name ?? 'LuminaAgenda' }}
            </h1>
            <p class="text-sm text-slate-600 dark:text-slate-300">
                Agenda del día · Servicios activos: <strong>{{ $this->activeServicesCount }}</strong>
            </p>
        </div>

        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label for="selectedDate" class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">
                    Fecha
                </label>
                <input
                    id="selectedDate"
                    type="date"
                    wire:model.live="selectedDate"
                    class="rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm shadow-sm"
                >
            </div>

            <button
                type="button"
                wire:click="toggleCreateForm"
                class="px-4 py-2 rounded-lg bg-slate-900 dark:bg-slate-700 text-white text-sm font-medium hover:bg-slate-800 dark:hover:bg-slate-600 cursor-pointer"
            >
                {{ $showCreateForm ? 'Cerrar formulario' : '+ Nueva cita' }}
            </button>
        </div>
    </div>

    @if ($notesSavedNotice)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-900 flex items-center justify-between">
            <span>{{ $notesSavedNotice }}</span>
            <button type="button" wire:click="$set('notesSavedNotice', null)" class="text-xs font-semibold underline cursor-pointer">
                Cerrar
            </button>
        </div>
    @endif

    {{-- Tarjetas resumen del día (KPIs) --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 p-4">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Citas programadas</p>
            <p class="text-2xl font-bold text-slate-900 dark:text-white mt-1">{{ $this->stats['total'] }}</p>
        </div>

        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 p-4">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Pendientes por confirmar</p>
            <p class="text-2xl font-bold text-amber-500 mt-1">{{ $this->stats['pending'] }}</p>
        </div>

        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 p-4">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Ingreso estimado del día</p>
            <p class="text-2xl font-bold text-emerald-500 mt-1">${{ number_format($this->stats['revenue'], 2) }}</p>
        </div>
    </div>

    {{-- Panel de historial previo + registro de atención de la cita --}}
    @if ($this->activeNotesAppointment)
        @php
            $currentAppt = $this->activeNotesAppointment;
            $prevVisit = $this->previousClientVisit;
        @endphp
        <div class="bg-white dark:bg-slate-900 rounded-xl border border-indigo-200 dark:border-indigo-800 p-5 space-y-4 text-slate-900 dark:text-slate-100 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-200 dark:border-slate-800 pb-3">
                <div>
                    <h2 class="text-base font-semibold text-slate-900 dark:text-white">
                        Registro de atención · {{ $currentAppt->client?->full_name }}
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Cita actual: {{ $currentAppt->service?->name }} · {{ substr($currentAppt->start_time, 0, 5) }} - {{ substr($currentAppt->end_time, 0, 5) }}
                    </p>
                </div>

                <button
                    type="button"
                    wire:click="closeNotesPanel"
                    class="text-xs font-medium text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 cursor-pointer self-start sm:self-auto"
                >
                    Cerrar panel
                </button>
            </div>

            {{-- Bloque: Qué se hizo en la última cita anterior --}}
            <div class="rounded-lg bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 p-3.5 space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                    Última atención registrada
                </p>

                @if ($prevVisit)
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ \Illuminate\Support\Carbon::parse($prevVisit->appointment_date)->format('d/m/Y') }}
                        · {{ $prevVisit->service?->name ?? 'Servicio' }}
                        @if ($prevVisit->staff)
                            · Atendido por {{ $prevVisit->staff->name }}
                        @endif
                    </p>
                    <p class="text-sm text-slate-800 dark:text-slate-200 whitespace-pre-line pt-1">
                        {{ $prevVisit->visit_notes }}
                    </p>
                @else
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Aún no hay registros de visitas anteriores para este {{ strtolower($this->tenant?->client_label ?? 'cliente') }}.
                    </p>
                @endif
            </div>

            {{-- Bloque: Nota inicial del cliente (si dejó comentario al reservar) --}}
            @if (filled($currentAppt->client?->notes))
                <div class="rounded-lg bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/60 px-3.5 py-2.5 text-xs text-amber-900 dark:text-amber-200">
                    <strong>Notas del {{ strtolower($this->tenant?->client_label ?? 'cliente') }}:</strong> {{ $currentAppt->client->notes }}
                </div>
            @endif

            {{-- Formulario para guardar qué se hizo hoy --}}
            <form wire:submit="saveVisitNotes(false)" class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        ¿Qué se realizó / observaciones de esta cita?
                    </label>
                    <textarea
                        rows="3"
                        wire:model="visitNotesInput"
                        placeholder="Ej. Control general, peso/medidas, tono aplicado, tratamiento recomendado o próxima revisión..."
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    ></textarea>
                    @error('visitNotesInput') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <button
                        type="button"
                        wire:click="closeNotesPanel"
                        class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 hover:bg-slate-50 text-xs font-medium cursor-pointer"
                    >
                        Cancelar
                    </button>

                    <button
                        type="submit"
                        class="px-3.5 py-2 rounded-lg bg-indigo-600 text-white text-xs font-medium hover:bg-indigo-700 cursor-pointer"
                    >
                        Guardar registro
                    </button>

                    @if ($currentAppt->status !== 'completed' && $currentAppt->status !== 'cancelled')
                        <button
                            type="button"
                            wire:click="saveVisitNotes(true)"
                            class="px-3.5 py-2 rounded-lg bg-emerald-600 text-white text-xs font-medium hover:bg-emerald-700 cursor-pointer"
                        >
                            Guardar y completar cita
                        </button>
                    @endif
                </div>
            </form>
        </div>
    @endif

    @if ($showCreateForm)
        <form wire:submit="createAppointment" class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 p-5 space-y-4 text-slate-900 dark:text-slate-100">
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">
                Registrar cita para {{ $selectedDate }}
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        {{ $this->tenant?->client_label ?? 'Cliente' }}
                    </label>
                    <select wire:model="clientId" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                        <option value="" class="text-slate-900 bg-white">Selecciona...</option>
                        @foreach ($this->clients as $client)
                            <option value="{{ $client->id }}" class="text-slate-900 bg-white">{{ $client->full_name }}</option>
                        @endforeach
                    </select>
                    @error('clientId') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Servicio</label>
                    <select wire:model.live="serviceId" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                        <option value="" class="text-slate-900 bg-white">Selecciona...</option>
                        @foreach ($this->services as $service)
                            <option value="{{ $service->id }}" class="text-slate-900 bg-white">
                                {{ $service->name }} ({{ $service->duration_minutes }} min)
                            </option>
                        @endforeach
                    </select>
                    @error('serviceId') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        {{ $this->tenant?->staff_label ?? 'Especialista' }}
                    </label>
                    <select
                        wire:model="staffId"
                        @disabled(auth()->user()?->role === 'staff')
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm disabled:opacity-70"
                    >
                        @if (auth()->user()?->role !== 'staff')
                            <option value="" class="text-slate-900 bg-white">Por asignar</option>
                        @endif
                        @foreach ($this->staffMembers as $member)
                            <option value="{{ $member->id }}" class="text-slate-900 bg-white">{{ $member->name }}</option>
                        @endforeach
                    </select>
                    @error('staffId') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Inicio</label>
                    <input type="time" wire:model.live="startTime" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                    @error('startTime') <span class="text-xs text-rose-500 block mt-1">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Fin</label>
                    <input type="time" wire:model="endTime" class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm">
                    @error('endTime') <span class="text-xs text-rose-500 block mt-1">{{ $message }}</span> @enderror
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
                    Guardar cita
                </button>
            </div>
        </form>
    @else
        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 overflow-x-auto text-slate-900 dark:text-slate-100">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300">
                    <tr>
                        <th class="py-3 px-4 font-semibold">Hora</th>
                        <th class="py-3 px-4 font-semibold">{{ $this->tenant?->client_label ?? 'Cliente' }}</th>
                        <th class="py-3 px-4 font-semibold">Servicio</th>
                        <th class="py-3 px-4 font-semibold">{{ $this->tenant?->staff_label ?? 'Especialista' }}</th>
                        <th class="py-3 px-4 font-semibold">Estado</th>
                        <th class="py-3 px-4 font-semibold">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-900 dark:text-slate-100">
                    @forelse ($this->appointments as $appointment)
                        @php $waLink = $this->whatsappUrl($appointment); @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50">
                            <td class="py-3 px-4 font-medium text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                {{ substr($appointment->start_time, 0, 5) }} - {{ substr($appointment->end_time, 0, 5) }}
                            </td>
                            <td class="py-3 px-4 text-slate-800 dark:text-slate-200 whitespace-nowrap">
                                {{ $appointment->client?->full_name }}
                            </td>
                            <td class="py-3 px-4 text-slate-800 dark:text-slate-200 whitespace-nowrap">
                                {{ $appointment->service?->name }}
                            </td>
                            <td class="py-3 px-4 text-slate-800 dark:text-slate-200 whitespace-nowrap">
                                {{ $appointment->staff?->name ?? 'Por asignar' }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-xs font-medium {{ $this->statusBadgeClasses($appointment->status) }}">
                                    {{ $this->statusLabel($appointment->status) }}
                                </span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        wire:click="openNotesPanel({{ $appointment->id }})"
                                        class="px-2 py-1 text-xs font-medium rounded {{ filled($appointment->visit_notes) ? 'bg-indigo-600 text-white hover:bg-indigo-700' : 'bg-indigo-100 text-indigo-900 hover:bg-indigo-200' }} cursor-pointer"
                                    >
                                        {{ filled($appointment->visit_notes) ? 'Registro ✓' : 'Registro' }}
                                    </button>

                                    @if ($appointment->status === 'cancelled')
                                        <button
                                            type="button"
                                            wire:click="updateStatus({{ $appointment->id }}, 'pending')"
                                            class="px-2 py-1 text-xs font-medium rounded bg-amber-100 text-amber-900 hover:bg-amber-200 cursor-pointer"
                                        >
                                            Reactivar
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="updateStatus({{ $appointment->id }}, 'confirmed')"
                                            class="px-2 py-1 text-xs font-medium rounded bg-blue-100 text-blue-900 hover:bg-blue-200 cursor-pointer"
                                        >
                                            Confirmar
                                        </button>
                                    @elseif ($appointment->status !== 'completed')
                                        @if ($appointment->status !== 'confirmed')
                                            <button
                                                type="button"
                                                wire:click="updateStatus({{ $appointment->id }}, 'confirmed')"
                                                class="px-2 py-1 text-xs font-medium rounded bg-blue-100 text-blue-900 hover:bg-blue-200 cursor-pointer"
                                            >
                                                Confirmar
                                            </button>
                                        @endif

                                        <button
                                            type="button"
                                            wire:click="updateStatus({{ $appointment->id }}, 'completed')"
                                            class="px-2 py-1 text-xs font-medium rounded bg-emerald-100 text-emerald-900 hover:bg-emerald-200 cursor-pointer"
                                        >
                                            Completar
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="updateStatus({{ $appointment->id }}, 'cancelled')"
                                            class="px-2 py-1 text-xs font-medium rounded bg-rose-100 text-rose-900 hover:bg-rose-200 cursor-pointer"
                                        >
                                            Cancelar
                                        </button>
                                    @endif

                                    @if ($waLink)
                                        <a
                                            href="{{ $waLink }}"
                                            target="_blank"
                                            rel="noopener"
                                            class="px-2 py-1 text-xs font-medium rounded bg-teal-100 text-teal-900 hover:bg-teal-200"
                                        >
                                            WhatsApp
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 px-4 text-center text-slate-600 dark:text-slate-400">
                                No hay citas registradas para esta fecha.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>