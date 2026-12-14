<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class LuminaAgendaSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::firstOrCreate(
            ['slug' => 'estudio-lumina'],
            [
                'name' => 'Estudio Lumina',
                'client_label' => 'Cliente',
                'staff_label' => 'Especialista',
                'is_active' => true,
            ]
        );

        $owner = User::firstOrCreate(
            ['email' => 'owner@lumina.test'],
            [
                'name' => 'Carlos Dueño',
                'password' => Hash::make('password'),
                'tenant_id' => $tenant->id,
                'role' => 'owner',
            ]
        );

        $staff = User::firstOrCreate(
            ['email' => 'staff@lumina.test'],
            [
                'name' => 'Ana Especialista',
                'password' => Hash::make('password'),
                'tenant_id' => $tenant->id,
                'role' => 'staff',
            ]
        );

        $serviceCorte = Service::firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Corte y Estilo'],
            [
                'duration_minutes' => 45,
                'price' => 25.00,
                'is_active' => true,
            ]
        );

        $serviceColor = Service::firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Coloración Completa'],
            [
                'duration_minutes' => 90,
                'price' => 60.00,
                'is_active' => true,
            ]
        );

        $client1 = Client::firstOrCreate(
            ['tenant_id' => $tenant->id, 'full_name' => 'maria@cliente.test'],
            [
                'full_name' => 'María Gómez',
                'phone' => '555-0101',
            ]
        );

        $client2 = Client::firstOrCreate(
            ['tenant_id' => $tenant->id, 'full_name' => 'pedro@cliente.test'],
            [
                'full_name' => 'Pedro Ruiz',
                'phone' => '555-0102',
            ]
        );

        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        Appointment::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'client_id' => $client1->id,
                'appointment_date' => $today,
                'start_time' => '09:00:00',
            ],
            [
                'service_id' => $serviceCorte->id,
                'staff_id' => $staff->id,
                'end_time' => '09:45:00',
                'status' => 'confirmed',
            ]
        );

        Appointment::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'client_id' => $client2->id,
                'appointment_date' => $today,
                'start_time' => '11:00:00',
            ],
            [
                'service_id' => $serviceColor->id,
                'staff_id' => $owner->id,
                'end_time' => '12:30:00',
                'status' => 'pending',
            ]
        );

        Appointment::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'client_id' => $client1->id,
                'appointment_date' => $tomorrow,
                'start_time' => '10:00:00',
            ],
            [
                'service_id' => $serviceCorte->id,
                'staff_id' => $staff->id,
                'end_time' => '10:45:00',
                'status' => 'pending',
            ]
        );
    }
}