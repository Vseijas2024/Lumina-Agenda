<?php

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('components.layouts.public')] class extends Component
{
    public string $slug;

    public ?Tenant $tenant = null;

    public string $selectedDate = '';

    public ?int $serviceId = null;

    public ?int $staffId = null; // null = "Cualquier especialista disponible"

    public ?string $selectedSlot = null; // Ej. "09:30"

    public string $clientName = '';

    public string $clientPhone = '';

    public string $clientNotes = '';

    public ?array $confirmedBooking = null;

    public string $openHour = '08:00';

    public string $closeHour = '18:00';

    public int $slotStepMinutes = 30;

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->tenant = Tenant::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $this->openHour = $this->tenant->open_time ?: '08:00';
        $this->closeHour = $this->tenant->close_time ?: '18:00';

        TenantContext::set($this->tenant);

        $this->selectedDate = Carbon::today()->toDateString();

        $firstService = $this->services->first();
        if ($firstService) {
            $this->serviceId = $firstService->id;
        }
    }

    public function updatedServiceId(): void
    {
        $this->selectedSlot = null;
    }

    public function updatedStaffId(): void
    {
        $this->selectedSlot = null;
    }

    public function updatedSelectedDate(): void
    {
        $this->selectedSlot = null;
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
    public function coverUrl(): ?string
    {
        $path = $this->tenant?->cover_image_path;

        return $path ? Storage::disk('public')->url($path) : null;
    }

    /** @return array<int, string> */
    #[Computed]
    public function galleryUrls(): array
    {
        $gallery = $this->tenant?->gallery_images;
        if (! is_array($gallery)) {
            return [];
        }

        return array_values(array_map(
            fn (string $path) => Storage::disk('public')->url($path),
            array_filter($gallery, fn ($item) => is_string($item) && $item !== '')
        ));
    }

    #[Computed]
    public function localVideoUrl(): ?string
    {
        $path = $this->tenant?->promo_video_path;

        return $path ? Storage::disk('public')->url($path) : null;
    }

    #[Computed]
    public function videoEmbedUrl(): ?string
    {
        $url = trim((string) ($this->tenant?->promo_video_url ?? ''));
        if ($url === '') {
            return null;
        }

        if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/shorts\/)([A-Za-z0-9_-]{6,})/', $url, $matches)) {
            return 'https://www.youtube.com/embed/' . $matches[1];
        }

        if (preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $url, $matches)) {
            return 'https://player.vimeo.com/video/' . $matches[1];
        }

        return null;
    }

    #[Computed]
    public function services()
    {
        if (! $this->tenant) {
            return collect();
        }

        return Service::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function selectedService(): ?Service
    {
        if (! $this->serviceId) {
            return null;
        }

        return $this->services->firstWhere('id', $this->serviceId);
    }

    #[Computed]
    public function staffMembers()
    {
        if (! $this->tenant) {
            return collect();
        }

        return User::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant->id)
            ->whereIn('role', ['owner', 'staff'])
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function timeSlots(): array
    {
        $service = $this->selectedService;
        if (! $service || ! $this->tenant || ! $this->selectedDate) {
            return [];
        }

        $duration = (int) $service->duration_minutes;
        $date = Carbon::parse($this->selectedDate);
        $startOfDay = Carbon::createFromFormat('Y-m-d H:i', $date->toDateString().' '.$this->openHour);
        $endOfDay = Carbon::createFromFormat('Y-m-d H:i', $date->toDateString().' '.$this->closeHour);

        $activeAppointments = Appointment::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant->id)
            ->whereDate('appointment_date', $date->toDateString())
            ->whereIn('status', ['pending', 'confirmed'])
            ->get()
            ->map(function ($appt) {
                $appt->normalized_start = Carbon::parse($appt->start_time)->format('H:i:s');
                $appt->normalized_end = Carbon::parse($appt->end_time)->format('H:i:s');

                return $appt;
            });

        $staffList = $this->staffMembers;
        $slots = [];
        $cursor = $startOfDay->copy();

        while ($cursor->copy()->addMinutes($duration)->lte($endOfDay)) {
            $slotStartStr = $cursor->format('H:i');
            $slotEndStr = $cursor->copy()->addMinutes($duration)->format('H:i');

            $slotStartTime = $slotStartStr.':00';
            $slotEndTime = $slotEndStr.':00';

            if ($this->staffId) {
                $isBusy = $activeAppointments
                    ->where('staff_id', $this->staffId)
                    ->contains(fn ($appt) => $appt->normalized_start < $slotEndTime && $appt->normalized_end > $slotStartTime);

                $available = ! $isBusy;
            } else {
                // Si el cliente elige "Cualquier especialista", el bloque está libre si al menos 1 especialista no está ocupado
                if ($staffList->isEmpty()) {
                    $available = ! $activeAppointments->contains(
                        fn ($appt) => $appt->normalized_start < $slotEndTime && $appt->normalized_end > $slotStartTime
                    );
                } else {
                    $freeStaffCount = $staffList->filter(function ($member) use ($activeAppointments, $slotStartTime, $slotEndTime) {
                        return ! $activeAppointments
                            ->where('staff_id', $member->id)
                            ->contains(fn ($appt) => $appt->normalized_start < $slotEndTime && $appt->normalized_end > $slotStartTime);
                    })->count();

                    $available = $freeStaffCount > 0;
                }
            }

            // Si es hoy, ocultar horas que ya pasaron
            if ($date->isToday() && $cursor->lte(Carbon::now())) {
                $available = false;
            }

            $slots[] = [
                'time' => $slotStartStr,
                'end_time' => $slotEndStr,
                'available' => $available,
            ];

            $cursor->addMinutes($this->slotStepMinutes);
        }

        return $slots;
    }

    public function selectSlot(string $slot): void
    {
        $found = collect($this->timeSlots)->firstWhere('time', $slot);
        if ($found && $found['available']) {
            $this->selectedSlot = $slot;
        }
    }

    public function submitBooking(): void
    {
        $this->validate([
            'serviceId' => ['required', 'integer'],
            'selectedDate' => ['required', 'date'],
            'selectedSlot' => ['required', 'string'],
            'clientName' => ['required', 'string', 'max:150'],
            'clientPhone' => ['required', 'string', 'max:40'],
            'clientNotes' => ['nullable', 'string', 'max:500'],
        ], [
            'selectedSlot.required' => 'Selecciona un horario disponible.',
            'clientName.required' => 'Ingresa tu nombre.',
            'clientPhone.required' => 'Ingresa tu teléfono o WhatsApp.',
        ]);

        $service = $this->selectedService;
        if (! $service || ! $this->tenant) {
            return;
        }

        $startCarbon = Carbon::createFromFormat('Y-m-d H:i', $this->selectedDate.' '.$this->selectedSlot);
        $endCarbon = $startCarbon->copy()->addMinutes((int) $service->duration_minutes);

        $startFormatted = $startCarbon->format('H:i:s');
        $endFormatted = $endCarbon->format('H:i:s');

        // Revalidar disponibilidad justo antes de guardar para evitar choques simultáneos
        $assignedStaffId = $this->staffId;

        $activeAppointments = Appointment::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant->id)
            ->whereDate('appointment_date', $this->selectedDate)
            ->whereIn('status', ['pending', 'confirmed'])
            ->get();

        if ($assignedStaffId) {
            $hasOverlap = $activeAppointments
                ->where('staff_id', $assignedStaffId)
                ->contains(fn ($appt) => $appt->start_time < $endFormatted && $appt->end_time > $startFormatted);

            if ($hasOverlap) {
                $this->selectedSlot = null;
                $this->addError('selectedSlot', 'Ese horario acaba de ocuparse. Elige otro.');
                return;
            }
        } elseif ($this->staffMembers->isNotEmpty()) {
            $freeMember = $this->staffMembers->first(function ($member) use ($activeAppointments, $startFormatted, $endFormatted) {
                return ! $activeAppointments
                    ->where('staff_id', $member->id)
                    ->contains(fn ($appt) => $appt->start_time < $endFormatted && $appt->end_time > $startFormatted);
            });

            if (! $freeMember) {
                $this->selectedSlot = null;
                $this->addError('selectedSlot', 'No quedan especialistas libres en ese horario.');
                return;
            }

            $assignedStaffId = $freeMember->id;
        }

        // Buscar o crear cliente dentro del tenant
        $client = Client::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant->id)
            ->where('full_name', $this->clientName)
            ->when($this->clientPhone !== '', fn ($q) => $q->orWhere('phone', $this->clientPhone))
            ->first();

        if (! $client) {
            $client = Client::withoutGlobalScopes()->create([
                'tenant_id' => $this->tenant->id,
                'full_name' => $this->clientName,
                'phone' => $this->clientPhone,
                'notes' => $this->clientNotes !== '' ? $this->clientNotes : null,
            ]);
        } elseif ($this->clientNotes !== '') {
            $existingNotes = $client->notes ? $client->notes.' | ' : '';
            $client->update(['notes' => $existingNotes.$this->clientNotes]);
        }

        $appointment = Appointment::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id,
            'client_id' => $client->id,
            'service_id' => $service->id,
            'staff_id' => $assignedStaffId,
            'appointment_date' => $this->selectedDate,
            'start_time' => $startFormatted,
            'end_time' => $endFormatted,
            'status' => 'pending',
        ]);

        $staffName = $assignedStaffId
            ? ($this->staffMembers->firstWhere('id', $assignedStaffId)?->name ?? 'Por asignar')
            : 'Por asignar';

        $this->confirmedBooking = [
            'business' => $this->tenant->name,
            'service' => $service->name,
            'staff' => $staffName,
            'date' => $this->selectedDate,
            'start' => $startCarbon->format('H:i'),
            'end' => $endCarbon->format('H:i'),
            'client' => $this->clientName,
            'phone' => $this->clientPhone,
        ];
    }

    public function resetBooking(): void
    {
        $this->confirmedBooking = null;
        $this->selectedSlot = null;
        $this->clientName = '';
        $this->clientPhone = '';
        $this->clientNotes = '';
    }
};
?>

<div class="min-h-screen bg-slate-50 py-8 px-4 sm:px-6">
    <div class="max-w-2xl mx-auto bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        {{-- Cabecera con portada opcional y color del negocio --}}
        <div
            class="relative px-6 py-6 text-white"
            style="background-color: {{ $tenant?->primary_color ?? '#0f172a' }};"
        >
            @if ($this->coverUrl)
                <img
                    src="{{ $this->coverUrl }}"
                    alt="Portada de {{ $tenant?->name }}"
                    loading="lazy"
                    decoding="async"
                    class="absolute inset-0 w-full h-full object-cover opacity-30"
                >
            @endif

            <div class="relative z-10">
                <p class="text-xs uppercase tracking-wider opacity-85">Reserva en línea</p>
                <h1 class="text-2xl font-bold mt-0.5">{{ $tenant?->name }}</h1>
                <p class="text-sm opacity-95 mt-1">
                    {{ $tenant?->tagline ?: 'Elige tu servicio, ' . strtolower($this->staffLabel) . ' y horario disponible.' }}
                </p>

                @if (filled($tenant?->address))
                    <p class="text-xs opacity-90 mt-2">
                        📍 {{ $tenant->address }}
                    </p>
                @endif
            </div>
        </div>

        <div class="p-6 space-y-6">
            {{-- Galería de fotos del negocio (carga diferida para no frenar el formulario) --}}
            @if (! empty($this->galleryUrls))
                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                        Galería del local
                    </p>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                        @foreach ($this->galleryUrls as $photoUrl)
                            <img
                                src="{{ $photoUrl }}"
                                alt="Foto de {{ $tenant?->name }}"
                                loading="lazy"
                                decoding="async"
                                class="w-full h-28 object-cover rounded-xl border border-slate-200"
                            >
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Video del negocio (archivo local ligero o enlace de YouTube/Vimeo) --}}
            @if ($this->localVideoUrl)
                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                        Video de presentación
                    </p>
                    <div class="rounded-xl overflow-hidden border border-slate-200 bg-slate-950 aspect-video">
                        <video controls preload="none" class="w-full h-full object-cover">
                            <source src="{{ $this->localVideoUrl }}" type="video/mp4">
                            Tu navegador no soporta la reproducción de video.
                        </video>
                    </div>
                </div>
            @elseif ($this->videoEmbedUrl)
                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                        Video de presentación
                    </p>
                    <div class="rounded-xl overflow-hidden border border-slate-200 bg-slate-950 aspect-video">
                        <iframe
                            src="{{ $this->videoEmbedUrl }}"
                            title="Video de {{ $tenant?->name }}"
                            loading="lazy"
                            class="w-full h-full"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                            allowfullscreen
                        ></iframe>
                    </div>
                </div>
            @endif

            @if ($confirmedBooking)
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-5 space-y-3 text-slate-800">
                    <h2 class="text-lg font-bold text-emerald-900">¡Solicitud de cita registrada!</h2>
                    <p class="text-sm text-emerald-800">
                        Quedó agendada como <strong>Pendiente</strong> en <strong>{{ $confirmedBooking['business'] }}</strong>.
                    </p>

                    <div class="bg-white rounded-lg border border-emerald-100 p-4 text-sm space-y-1.5">
                        <p><strong>{{ $this->clientLabel }}:</strong> {{ $confirmedBooking['client'] }} ({{ $confirmedBooking['phone'] }})</p>
                        <p><strong>Servicio:</strong> {{ $confirmedBooking['service'] }}</p>
                        <p><strong>{{ $this->staffLabel }}:</strong> {{ $confirmedBooking['staff'] }}</p>
                        <p><strong>Fecha y hora:</strong> {{ $confirmedBooking['date'] }} · {{ $confirmedBooking['start'] }} - {{ $confirmedBooking['end'] }}</p>
                    </div>

                    <div class="flex flex-wrap gap-3 pt-2">
                        @if ($tenant?->whatsapp_number)
                            @php
                                $cleanPhone = preg_replace('/\D+/', '', $tenant->whatsapp_number);
                                $msg = urlencode("Hola {$tenant->name}, acabo de solicitar una cita para {$confirmedBooking['service']} el {$confirmedBooking['date']} a las {$confirmedBooking['start']} a nombre de {$confirmedBooking['client']}.");
                            @endphp
                            <a
                                href="https://wa.me/{{ $cleanPhone }}?text={{ $msg }}"
                                target="_blank"
                                rel="noopener"
                                class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700"
                            >
                                Avisar por WhatsApp
                            </a>
                        @endif

                        <button
                            type="button"
                            wire:click="resetBooking"
                            class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 text-sm font-medium hover:bg-slate-50"
                        >
                            Agendar otra cita
                        </button>
                    </div>
                </div>
            @else
                <form wire:submit="submitBooking" class="space-y-6">
                    {{-- Paso 1: Servicio y Especialista --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1.5">
1. Servicio
                            </label>
                            <select
                                wire:model.live="serviceId"
                                class="w-full rounded-lg border-slate-300 bg-white text-slate-900 text-sm"
                            >
                                @forelse ($this->services as $service)
                                    <option value="{{ $service->id }}">
                                        {{ $service->name }} ({{ $service->duration_minutes }} min · ${{ number_format((float) $service->price, 2) }})
                                    </option>
                                @empty
                                    <option value="">Sin servicios disponibles</option>
                                @endforelse
                            </select>
                            @error('serviceId') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1.5">
2. {{ $this->staffLabel }}
                            </label>
                            <select
                                wire:model.live="staffId"
                                class="w-full rounded-lg border-slate-300 bg-white text-slate-900 text-sm"
                            >
                                <option value="">Cualquier {{ strtolower($this->staffLabel) }} disponible</option>
                                @foreach ($this->staffMembers as $member)
                                    <option value="{{ $member->id }}">{{ $member->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Paso 2: Fecha y Horarios disponibles --}}
                    <div wire:poll.20s class="space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <label class="text-xs font-semibold text-slate-700">
3. Fecha y horario disponible
                            </label>
                            <input
                                type="date"
                                wire:model.live="selectedDate"
                                min="{{ \Illuminate\Support\Carbon::today()->toDateString() }}"
                                class="rounded-lg border-slate-300 bg-white text-slate-900 text-sm"
                            >
                        </div>

                        <div class="grid grid-cols-3 sm:grid-cols-4 gap-2 pt-1">
                            @forelse ($this->timeSlots as $slot)
                                @if ($slot['available'])
                                    @php $isSelected = $selectedSlot === $slot['time']; @endphp
                                    <button
                                        type="button"
                                        wire:click="selectSlot('{{ $slot['time'] }}')"
                                        class="py-2 px-3 rounded-lg text-xs font-semibold border transition {{ $isSelected ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-800 border-slate-300 hover:border-slate-500' }}"
                                    >
                                        {{ $slot['time'] }}
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        disabled
                                        title="Ocupado"
                                        class="py-2 px-3 rounded-lg text-xs font-medium border border-slate-200 bg-slate-100 text-slate-400 line-through cursor-not-allowed"
                                    >
                                        {{ $slot['time'] }}
                                    </button>
                                @endif
                            @empty
                                <p class="col-span-full text-xs text-slate-500">
                                    Selecciona un servicio para ver los horarios disponibles.
                                </p>
                            @endforelse
                        </div>
                        @error('selectedSlot') <span class="text-xs text-rose-600 block">{{ $message }}</span> @enderror
                    </div>

                    {{-- Paso 3: Datos del cliente --}}
                    <div class="border-t border-slate-200 pt-5 space-y-4">
                        <p class="text-xs font-semibold text-slate-700">
4. Tus datos de contacto
                        </p>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">
                                    Nombre completo
                                </label>
                                <input
                                    type="text"
                                    wire:model="clientName"
                                    placeholder="Tu nombre"
                                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 text-sm"
                                >
                                @error('clientName') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-slate-700 mb-1">
                                    Teléfono / WhatsApp
                                </label>
                                <input
                                    type="text"
                                    wire:model="clientPhone"
                                    placeholder="Ej. 0412-0000000"
                                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 text-sm"
                                >
                                @error('clientPhone') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">
                                Comentario o nota (opcional)
                            </label>
                            <input
                                type="text"
                                wire:model="clientNotes"
                                placeholder="Ej. Prefiero corte con tijera, molestia en muela..."
                                class="w-full rounded-lg border-slate-300 bg-white text-slate-900 text-sm"
                            >
                        </div>
                    </div>

                    <div class="pt-2">
                        <button
                            type="submit"
                            class="w-full py-3 px-4 rounded-xl text-white font-semibold text-sm shadow-sm hover:opacity-95"
                            style="background-color: {{ $tenant?->primary_color ?? '#0f172a' }};"
                        >
                            Confirmar solicitud de cita
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>