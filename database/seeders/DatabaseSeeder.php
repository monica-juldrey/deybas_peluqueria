<?php

namespace Database\Seeders;

use App\Models\Additive;
use App\Models\Discount;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@deybas.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
        ]);

        PaymentMethod::insert([
            ['name' => 'Efectivo', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Nequi', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Daviplata', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Tarjeta', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Additive::insert([
            ['name' => 'Piedrería', 'default_price' => 8000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => ' Francesa', 'default_price' => 5000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Decoración especial', 'default_price' => 10000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Uña rota', 'default_price' => 3000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Discount::insert([
            ['name' => 'Descuento clienta frecuente', 'type' => 'percentage', 'value' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Promoción del día', 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}
