<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>LuminaAgenda · Agenda y reservas en línea para tu negocio</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-950 text-slate-100 antialiased selection:bg-emerald-500 selection:text-white">
    @php
        $demoTenant = \App\Models\Tenant::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        $bookingDemoUrl = $demoTenant
            ? route('public.booking', ['slug' => $demoTenant->slug])
            : route('login');
    @endphp

    {{-- Barra de navegación --}}
    <header class="sticky top-0 z-40 border-b border-slate-800/80 bg-slate-950/90 backdrop-blur">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-500 text-slate-950 font-extrabold text-sm">
                    LA
                </span>
                <span class="font-bold text-lg tracking-tight text-white">LuminaAgenda</span>
            </a>

            <nav class="hidden md:flex items-center gap-6 text-sm text-slate-300">
                <a href="#beneficios" class="hover:text-white transition">Beneficios</a>
                <a href="#galeria" class="hover:text-white transition">Fotos</a>
                <a href="#video" class="hover:text-white transition">Video demo</a>
            </nav>

            <div class="flex items-center gap-3">
                @auth
                    <a
                        href="{{ route('dashboard') }}"
                        class="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-sm font-medium text-white transition"
                    >
                        Ir al panel
                    </a>
                @else
                    <a
                        href="{{ route('login') }}"
                        class="px-3 py-2 text-sm font-medium text-slate-300 hover:text-white transition"
                    >
                        Iniciar sesión
                    </a>
                    <a
                        href="{{ $bookingDemoUrl }}"
                        class="px-4 py-2 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-sm font-bold shadow-sm transition"
                    >
                        Reservar ahora
                    </a>
                @endauth
            </div>
        </div>
    </header>

    {{-- Hero principal con botón destacado --}}
    <section class="relative overflow-hidden py-16 sm:py-24 px-4 sm:px-6">
        <div class="max-w-6xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
            <div class="lg:col-span-7 space-y-6">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                    Reservas 24/7 sin choques de horario
                </span>

                <h1 class="text-4xl sm:text-5xl font-extrabold tracking-tight text-white leading-tight">
                    Tu agenda llena y organizada, sin responder mensajes todo el día.
                </h1>

                <p class="text-base sm:text-lg text-slate-300 max-w-2xl leading-relaxed">
                    LuminaAgenda le da a tu negocio su propio enlace público de reservas en línea, control de equipo y confirmación rápida por WhatsApp desde cualquier dispositivo.
                </p>

                <div class="flex flex-wrap items-center gap-4 pt-2">
                    <a
                        href="{{ $bookingDemoUrl }}"
                        class="px-6 py-3.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold text-base shadow-lg shadow-emerald-500/20 transition"
                    >
                        {{ $demoTenant ? 'Probar reserva en vivo ↗' : 'Comenzar ahora ↗' }}
                    </a>

                    <a
                        href="#video"
                        class="px-5 py-3.5 rounded-xl border border-slate-700 bg-slate-900/70 hover:bg-slate-800 text-slate-200 font-semibold text-sm transition"
                    >
                        Ver cómo funciona en video
                    </a>
                </div>

                @if ($demoTenant)
                    <p class="text-xs text-slate-400">
                        Demo activa disponible para: <span class="text-slate-200 font-medium">{{ $demoTenant->name }}</span>
                    </p>
                @endif
            </div>

            {{-- Imagen principal destacada --}}
            <div class="lg:col-span-5">
                <div class="rounded-2xl overflow-hidden border border-slate-800 bg-slate-900 shadow-2xl">
                    <img
                        src="https://images.unsplash.com/photo-1521590832167-7bcbfaa6381f?auto=format&fit=crop&w=1000&q=80"
                        alt="Atención al cliente y gestión de citas en negocio moderno"
                        class="w-full h-80 sm:h-96 object-cover"
                    >
                    <div class="p-4 bg-slate-900 border-t border-slate-800 flex items-center justify-between">
                        <div>
                            <p class="text-xs text-slate-400">Portal listo para compartir</p>
                            <p class="text-sm font-semibold text-white">Tus clientes eligen servicio, especialista y hora</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-500/15 text-emerald-400">
                            En línea
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Beneficios clave --}}
    <section id="beneficios" class="py-16 px-4 sm:px-6 border-t border-slate-900 bg-slate-900/40">
        <div class="max-w-6xl mx-auto space-y-10">
            <div class="max-w-2xl">
                <h2 class="text-2xl sm:text-3xl font-bold text-white">Pensado para cualquier negocio que trabaje por citas</h2>
                <p class="text-sm sm:text-base text-slate-400 mt-2">
                    Clínicas, barberías, estudios de estética, consultorios y asesorías con términos adaptados a tu rubro.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-2">
                    <h3 class="text-base font-bold text-white">Bloqueo automático de horarios</h3>
                    <p class="text-sm text-slate-400">
                        Calcula la duración exacta de cada servicio y evita que dos clientes reserven al mismo especialista a la misma hora.
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-2">
                    <h3 class="text-base font-bold text-white">Agenda por especialista y dueño</h3>
                    <p class="text-sm text-slate-400">
                        El dueño supervisa todas las citas e ingresos del día, mientras cada miembro del equipo ve únicamente su propia agenda.
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-2">
                    <h3 class="text-base font-bold text-white">Confirmación en 1 clic por WhatsApp</h3>
                    <p class="text-sm text-slate-400">
                        Tanto el cliente al reservar como tu equipo desde el panel pueden abrir WhatsApp con el mensaje prellenado al instante.
                    </p>
                </div>
            </div>
        </div>
    </section>

    {{-- Galería de fotos --}}
    <section id="galeria" class="py-16 px-4 sm:px-6 border-t border-slate-900">
        <div class="max-w-6xl mx-auto space-y-8">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
                <div>
                    <h2 class="text-2xl sm:text-3xl font-bold text-white">Adaptable a tu estilo y rubro</h2>
                    <p class="text-sm text-slate-400 mt-1">
                        Reemplaza estas fotos de muestra por imágenes reales de tu local, equipo o capturas de tu sistema.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                <figure class="rounded-2xl overflow-hidden border border-slate-800 bg-slate-900">
                    <img
                        src="https://images.unsplash.com/photo-1585747860715-2ba37e788b70?auto=format&fit=crop&w=800&q=80"
                        alt="Barbería y estilismo"
                        class="w-full h-56 object-cover"
                    >
                    <figcaption class="p-4 text-sm text-slate-300">
                        <strong class="text-white block">Barberías y salones</strong>
                        Reserva rápida por barbero o estilista desde el celular.
                    </figcaption>
                </figure>

                <figure class="rounded-2xl overflow-hidden border border-slate-800 bg-slate-900">
                    <img
                        src="https://images.unsplash.com/photo-1629909613654-28e377c37b09?auto=format&fit=crop&w=800&q=80"
                        alt="Consultorio médico y odontológico"
                        class="w-full h-56 object-cover"
                    >
                    <figcaption class="p-4 text-sm text-slate-300">
                        <strong class="text-white block">Clínicas y consultorios</strong>
                        Etiquetas personalizadas para pacientes y especialistas.
                    </figcaption>
                </figure>

                <figure class="rounded-2xl overflow-hidden border border-slate-800 bg-slate-900">
                    <img
                        src="https://images.unsplash.com/photo-1560066984-138dadb4c035?auto=format&fit=crop&w=800&q=80"
                        alt="Centro de estética y bienestar"
                        class="w-full h-56 object-cover"
                    >
                    <figcaption class="p-4 text-sm text-slate-300">
                        <strong class="text-white block">Estética y bienestar</strong>
                        Servicios con precios, duración y disponibilidad en tiempo real.
                    </figcaption>
                </figure>
            </div>
        </div>
    </section>

    {{-- Sección de video demostrativo --}}
    <section id="video" class="py-16 px-4 sm:px-6 border-t border-slate-900 bg-slate-900/40">
        <div class="max-w-4xl mx-auto space-y-6 text-center">
            <h2 class="text-2xl sm:text-3xl font-bold text-white">Mira cómo se agenda una cita en menos de 30 segundos</h2>
            <p class="text-sm sm:text-base text-slate-400">
                Aquí puedes colocar tu video demostrativo grabado desde el celular o la computadora (en YouTube o en <code class="text-slate-200">public/videos/demo.mp4</code>).
            </p>

            <div class="rounded-2xl overflow-hidden border border-slate-800 bg-slate-950 shadow-xl aspect-video flex items-center justify-center">
                @if (file_exists(public_path('videos/demo.mp4')))
                    <video controls class="w-full h-full object-cover">
                        <source src="{{ asset('videos/demo.mp4') }}" type="video/mp4">
                        Tu navegador no soporta la reproducción de video.
                    </video>
                @else
                    {{-- Reemplaza el src del iframe por el enlace embed de tu video de YouTube cuando lo subas --}}
                    <div class="p-8 space-y-4 text-center">
                        <p class="text-sm text-slate-300 font-medium">
                            Espacio listo para tu video demostrativo
                        </p>
                        <p class="text-xs text-slate-400 max-w-md mx-auto">
                            Guarda tu grabación en <code class="text-emerald-400">public/videos/demo.mp4</code> y aparecerá aquí automáticamente, o pega el enlace de YouTube.
                        </p>
                        <a
                            href="{{ $bookingDemoUrl }}"
                            class="inline-block px-5 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-sm font-bold transition"
                        >
                            Probar el portal ahora
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- Llamado a la acción final --}}
    <section class="py-16 px-4 sm:px-6 border-t border-slate-900">
        <div class="max-w-5xl mx-auto rounded-3xl bg-gradient-to-r from-emerald-500 to-teal-500 p-8 sm:p-12 text-slate-950 flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
            <div class="space-y-2">
                <h2 class="text-2xl sm:text-3xl font-extrabold">¿Listo para activar tu agenda en línea?</h2>
                <p class="text-sm sm:text-base font-medium text-slate-900/90">
                    Prueba cómo reservan tus clientes o inicia sesión para administrar tus citas de hoy.
                </p>
            </div>

            <div class="flex flex-wrap gap-3 shrink-0">
                <a
                    href="{{ $bookingDemoUrl }}"
                    class="px-6 py-3.5 rounded-xl bg-slate-950 hover:bg-slate-900 text-white font-bold text-sm transition"
                >
                    Reservar cita demo
                </a>
                <a
                    href="{{ route('login') }}"
                    class="px-5 py-3.5 rounded-xl bg-white/90 hover:bg-white text-slate-950 font-bold text-sm transition"
                >
                    Acceso negocios
                </a>
            </div>
        </div>
    </section>

    <footer class="border-t border-slate-900 py-8 px-4 sm:px-6 text-center text-xs text-slate-500">
        © {{ date('Y') }} LuminaAgenda · Sistema multi-negocio de reservas y gestión de citas.
    </footer>
</body>
</html>