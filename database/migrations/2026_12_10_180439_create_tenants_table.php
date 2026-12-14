<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Nombre del negocio: ej. "Uñas María" o "Clínica Dental"
            $table->string('slug')->unique(); // Identificador en URL: ej. "unas-maria"
            $table->string('client_label')->default('Cliente'); // "Cliente", "Paciente", etc.
            $table->string('staff_label')->default('Especialista'); // "Especialista", "Doctor", etc.
            $table->string('whatsapp_number')->nullable(); // Número para confirmar por WhatsApp
            $table->string('primary_color')->default('#0f172a'); // Color base del negocio
            $table->boolean('is_active')->default(true); // Si el negocio está activo
            $table->timestamps(); // Crea created_at y updated_at
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};