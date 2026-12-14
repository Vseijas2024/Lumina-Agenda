<?php

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $slug = '';

    public string $tagline = '';

    public string $address = '';

    public string $clientLabel = 'Cliente';

    public string $staffLabel = 'Especialista';

    public string $whatsappNumber = '';

    public string $primaryColor = '#0f172a';

    public string $openTime = '08:00';

    public string $closeTime = '18:00';

    public string $promoVideoUrl = '';

    /** @var \Livewire\Features\TemporaryUploadedFile|null */
    public $coverImage = null;

    /** @var array<int, \Livewire\Features\TemporaryUploadedFile> */
    public array $newPhotos = [];

    /** @var \Livewire\Features\TemporaryUploadedFile|null */
    public $newVideo = null;

    public ?string $existingCoverPath = null;

    /** @var array<int, string> */
    public array $existingGallery = [];

    public ?string $existingVideoPath = null;

    public bool $savedNotice = false;

    #[Computed]
    public function tenant(): ?Tenant
    {
        return TenantContext::get() ?? auth()->user()?->tenant;
    }

    public function mount(): void
    {
        $tenant = $this->tenant;
        if (! $tenant) {
            return;
        }

        $this->hydrateFromTenant($tenant);
    }

    protected function hydrateFromTenant(Tenant $tenant): void
    {
        $this->name = (string) $tenant->name;
        $this->slug = (string) $tenant->slug;
        $this->tagline = (string) ($tenant->tagline ?? '');
        $this->address = (string) ($tenant->address ?? '');
        $this->clientLabel = (string) ($tenant->client_label ?? 'Cliente');
        $this->staffLabel = (string) ($tenant->staff_label ?? 'Especialista');
        $this->whatsappNumber = (string) ($tenant->whatsapp_number ?? '');
        $this->primaryColor = (string) ($tenant->primary_color ?? '#0f172a');
        $this->openTime = (string) ($tenant->open_time ?? '08:00');
        $this->closeTime = (string) ($tenant->close_time ?? '18:00');
        $this->promoVideoUrl = (string) ($tenant->promo_video_url ?? '');
        $this->existingCoverPath = $tenant->cover_image_path;
        $this->existingGallery = is_array($tenant->gallery_images) ? array_values($tenant->gallery_images) : [];
        $this->existingVideoPath = $tenant->promo_video_path;
    }

    protected function optimizeAndStoreImage($uploadedFile, int $tenantId, string $folder, int $maxWidth = 1200): string
    {
        return $uploadedFile->store("tenants/{$tenantId}/{$folder}", 'public');
    }

    protected function deletePublicFile(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function removeCover(): void
    {
        $tenant = $this->tenant;
        if (! $tenant) {
            return;
        }

        $this->deletePublicFile($tenant->cover_image_path);
        $tenant->update(['cover_image_path' => null]);

        $fresh = $tenant->fresh();
        TenantContext::set($fresh);
        unset($this->tenant);
        $this->hydrateFromTenant($fresh);
        $this->savedNotice = true;
    }

    public function removeGalleryPhoto(int $index): void
    {
        $tenant = $this->tenant;
        if (! $tenant || ! is_array($tenant->gallery_images)) {
            return;
        }

        $gallery = $tenant->gallery_images;
        if (! array_key_exists($index, $gallery)) {
            return;
        }

        $this->deletePublicFile($gallery[$index]);
        unset($gallery[$index]);

        $tenant->update(['gallery_images' => array_values($gallery)]);

        $fresh = $tenant->fresh();
        TenantContext::set($fresh);
        unset($this->tenant);
        $this->hydrateFromTenant($fresh);
        $this->savedNotice = true;
    }

    public function removeUploadedVideo(): void
    {
        $tenant = $this->tenant;
        if (! $tenant) {
            return;
        }

        $this->deletePublicFile($tenant->promo_video_path);
        $tenant->update(['promo_video_path' => null]);

        $fresh = $tenant->fresh();
        TenantContext::set($fresh);
        unset($this->tenant);
        $this->hydrateFromTenant($fresh);
        $this->savedNotice = true;
    }

    public function saveSettings(): void
    {
        $tenant = $this->tenant;
        if (! $tenant) {
            return;
        }

        $cleanSlug = Str::slug($this->slug !== '' ? $this->slug : $this->name);
        $this->slug = $cleanSlug;

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:150', 'unique:tenants,slug,' . $tenant->id],
            'tagline' => ['nullable', 'string', 'max:220'],
            'address' => ['nullable', 'string', 'max:255'],
            'clientLabel' => ['required', 'string', 'max:50'],
            'staffLabel' => ['required', 'string', 'max:50'],
            'whatsappNumber' => ['nullable', 'string', 'max:40'],
            'primaryColor' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'openTime' => ['required', 'date_format:H:i'],
            'closeTime' => ['required', 'date_format:H:i', 'after:openTime'],
            'promoVideoUrl' => ['nullable', 'url', 'max:255'],
            'coverImage' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'newPhotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'newVideo' => ['nullable', 'mimetypes:video/mp4,video/webm', 'max:15360'],
        ], [
            'closeTime.after' => 'La hora de cierre debe ser posterior a la hora de apertura.',
            'primaryColor.regex' => 'Usa un color hexadecimal válido, por ejemplo #0f172a.',
            'promoVideoUrl.url' => 'Ingresa una URL válida (por ejemplo de YouTube o Vimeo).',
            'coverImage.max' => 'La portada no debe superar los 5 MB.',
            'newPhotos.*.max' => 'Cada foto de galería no debe superar los 5 MB.',
            'newVideo.mimetypes' => 'El video debe ser MP4 o WebM.',
            'newVideo.max' => 'Para mantener la carga rápida, el clip local no debe superar los 15 MB.',
        ]);

        $coverPath = $tenant->cover_image_path;
        if ($this->coverImage) {
            $this->deletePublicFile($coverPath);
            $coverPath = $this->optimizeAndStoreImage($this->coverImage, $tenant->id, 'cover', 1400);
        }

        $gallery = is_array($tenant->gallery_images) ? $tenant->gallery_images : [];
        foreach ($this->newPhotos as $photo) {
            $gallery[] = $this->optimizeAndStoreImage($photo, $tenant->id, 'gallery', 1200);
        }

        $videoPath = $tenant->promo_video_path;
        if ($this->newVideo) {
            $this->deletePublicFile($videoPath);
            $videoPath = $this->newVideo->store("tenants/{$tenant->id}/videos", 'public');
        }

        $tenant->update([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'tagline' => $validated['tagline'] !== '' ? $validated['tagline'] : null,
            'address' => $validated['address'] !== '' ? $validated['address'] : null,
            'client_label' => $validated['clientLabel'],
            'staff_label' => $validated['staffLabel'],
            'whatsapp_number' => $validated['whatsappNumber'] !== '' ? $validated['whatsappNumber'] : null,
            'primary_color' => $validated['primaryColor'],
            'open_time' => $validated['openTime'],
            'close_time' => $validated['closeTime'],
            'promo_video_url' => $validated['promoVideoUrl'] !== '' ? $validated['promoVideoUrl'] : null,
            'cover_image_path' => $coverPath,
            'gallery_images' => array_values($gallery),
            'promo_video_path' => $videoPath,
        ]);

        $this->reset(['coverImage', 'newPhotos', 'newVideo']);

        $fresh = $tenant->fresh();
        TenantContext::set($fresh);
        unset($this->tenant);
        $this->hydrateFromTenant($fresh);
        $this->savedNotice = true;
    }
};
?>

<div class="max-w-4xl mx-auto p-6 space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900 dark:text-white">
            Configuración del negocio · {{ $this->tenant?->name ?? 'LuminaAgenda' }}
        </h1>
        <p class="text-sm text-slate-600 dark:text-slate-300">
            Personaliza el enlace público, ubicación, horarios de atención, WhatsApp, vocabulario y multimedia del local.
        </p>
    </div>

    @if ($savedNotice)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-900 flex items-center justify-between">
            <span>Cambios guardados correctamente.</span>
            <button type="button" wire:click="$set('savedNotice', false)" class="text-xs font-semibold underline cursor-pointer">
                Cerrar
            </button>
        </div>
    @endif

    <form wire:submit="saveSettings" class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-700 p-6 space-y-6 text-slate-900 dark:text-slate-100">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Nombre del negocio
                </label>
                <input
                    type="text"
                    wire:model="name"
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                >
                @error('name') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Identificador en URL (slug)
                </label>
                <input
                    type="text"
                    wire:model="slug"
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                >
                <p class="text-[11px] text-slate-500 mt-1">
                    Enlace público: <span class="font-mono">/reservar/{{ \Illuminate\Support\Str::slug($slug ?: $name) }}</span>
                </p>
                @error('slug') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Descripción corta (aparece en tu página de reservas)
                </label>
                <input
                    type="text"
                    wire:model="tagline"
                    placeholder="Ej. Cortes clásicos, barba y atención puntual en el centro."
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                >
                @error('tagline') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Dirección / referencia del local
                </label>
                <input
                    type="text"
                    wire:model="address"
                    placeholder="Ej. Av. Principal, C.C. Las Palmas, Piso 2"
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                >
                @error('address') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Etiqueta de clientes
                </label>
                <input
                    type="text"
                    wire:model="clientLabel"
                    placeholder="Cliente, Paciente..."
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                >
                @error('clientLabel') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Etiqueta de equipo
                </label>
                <input
                    type="text"
                    wire:model="staffLabel"
                    placeholder="Especialista, Doctor, Barbero..."
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                >
                @error('staffLabel') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    WhatsApp de contacto
                </label>
                <input
                    type="text"
                    wire:model="whatsappNumber"
                    placeholder="Ej. 584120000000"
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                >
                @error('whatsappNumber') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Hora de apertura
                </label>
                <input
                    type="time"
                    wire:model="openTime"
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                >
                @error('openTime') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Hora de cierre
                </label>
                <input
                    type="time"
                    wire:model="closeTime"
                    class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                >
                @error('closeTime') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                    Color principal (portal público)
                </label>
                <div class="flex items-center gap-2">
                    <input
                        type="color"
                        wire:model="primaryColor"
                        class="h-10 w-14 rounded border border-slate-300 bg-white cursor-pointer"
                    >
                    <input
                        type="text"
                        wire:model="primaryColor"
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm font-mono"
                    >
                </div>
                @error('primaryColor') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
            </div>
        </div>

        {{-- Portada y galería optimizadas a WebP --}}
        <div class="border-t border-slate-200 dark:border-slate-800 pt-5 space-y-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">
                    Fotos del local (se optimizan automáticamente para cargar rápido)
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Las imágenes se redimensionan y comprimen automáticamente al guardar.
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        Foto de portada
                    </label>
                    <input
                        type="file"
                        wire:model="coverImage"
                        accept="image/jpeg,image/png,image/webp"
                        class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-800 hover:file:bg-slate-200"
                    >
                    @error('coverImage') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror

                    @if ($existingCoverPath)
                        <div class="mt-3 relative inline-block">
                            <img
                                src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($existingCoverPath) }}"
                                alt="Portada actual"
                                class="h-28 w-44 object-cover rounded-lg border border-slate-200 dark:border-slate-700"
                            >
                            <button
                                type="button"
                                wire:click="removeCover"
                                class="mt-1.5 text-xs text-rose-600 hover:underline cursor-pointer block"
                            >
                                Quitar portada
                            </button>
                        </div>
                    @endif
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        Agregar fotos a la galería
                    </label>
                    <input
                        type="file"
                        wire:model="newPhotos"
                        multiple
                        accept="image/jpeg,image/png,image/webp"
                        class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-800 hover:file:bg-slate-200"
                    >
                    @error('newPhotos.*') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>
            </div>

            @if (! empty($existingGallery))
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-2">
                    @foreach ($existingGallery as $idx => $photoPath)
                        <div class="group relative rounded-lg overflow-hidden border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-800">
                            <img
                                src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photoPath) }}"
                                alt="Foto {{ $idx + 1 }}"
                                loading="lazy"
                                class="w-full h-24 object-cover"
                            >
                            <button
                                type="button"
                                wire:click="removeGalleryPhoto({{ $idx }})"
                                class="w-full py-1 text-[11px] font-medium bg-rose-600/90 text-white hover:bg-rose-700 cursor-pointer"
                            >
                                Eliminar
                            </button>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Video promocional (enlace externo recomendado + clip corto opcional) --}}
        <div class="border-t border-slate-200 dark:border-slate-800 pt-5 space-y-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">
                    Video de presentación
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Recomendado: pega un enlace de YouTube o Vimeo para no consumir ancho de banda del servidor. Opcionalmente puedes subir un clip corto (máx. 15 MB).
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        Enlace de video (YouTube o Vimeo)
                    </label>
                    <input
                        type="url"
                        wire:model="promoVideoUrl"
                        placeholder="https://www.youtube.com/watch?v=..."
                        class="w-full rounded-lg border-slate-300 bg-white text-slate-900 dark:bg-slate-800 dark:text-white dark:border-slate-600 text-sm"
                    >
                    @error('promoVideoUrl') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                        O subir clip local (MP4 / WebM, máx. 15 MB)
                    </label>
                    <input
                        type="file"
                        wire:model="newVideo"
                        accept="video/mp4,video/webm"
                        class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-800 hover:file:bg-slate-200"
                    >
                    @error('newVideo') <span class="text-xs text-rose-500">{{ $message }}</span> @enderror
                </div>
            </div>

            @if ($existingVideoPath)
                <div class="flex items-center justify-between rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 px-4 py-2.5 text-xs">
                    <span class="truncate text-slate-700 dark:text-slate-200">
                        Video local activo: <span class="font-mono">{{ basename($existingVideoPath) }}</span>
                    </span>
                    <button
                        type="button"
                        wire:click="removeUploadedVideo"
                        class="text-rose-600 font-semibold hover:underline cursor-pointer ml-3 shrink-0"
                    >
                        Eliminar video
                    </button>
                </div>
            @endif
        </div>

        <div class="flex justify-end pt-2">
            <button
                type="submit"
                wire:loading.attr="disabled"
                class="px-5 py-2.5 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700 disabled:opacity-60 cursor-pointer"
            >
                <span wire:loading.remove wire:target="saveSettings,coverImage,newPhotos,newVideo">
                    Guardar configuración
                </span>
                <span wire:loading wire:target="saveSettings,coverImage,newPhotos,newVideo">
                    Procesando y guardando...
                </span>
            </button>
        </div>
    </form>
</div>