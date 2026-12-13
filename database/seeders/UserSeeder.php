<?php

namespace Database\Seeders;

use App\Enums\TeamRole;
use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $twTeam = Team::query()->firstOrCreate(
            ['slug' => 'tw'],
            [
                'name' => 'TW',
                'is_personal' => false,
            ],
        );

        $admin = User::query()->firstOrNew(['email' => 'admin@example.com']);
        $admin->forceFill([
            'name' => 'Admin User',
            'password' => $admin->exists ? $admin->password : Hash::make('password'),
            'email_verified_at' => $admin->email_verified_at ?? now(),
            'role' => UserRole::Admin,
        ])->save();

        $supervisor = User::query()->firstOrNew(['email' => 'supervisor@example.com']);
        $supervisor->forceFill([
            'name' => 'Supervisor User',
            'password' => $supervisor->exists ? $supervisor->password : Hash::make('password'),
            'email_verified_at' => $supervisor->email_verified_at ?? now(),
            'role' => UserRole::Supervisor,
        ])->save();

        $operator = User::query()->firstOrNew(['email' => 'operator@example.com']);
        $operator->forceFill([
            'name' => 'Operator User',
            'password' => $operator->exists ? $operator->password : Hash::make('password'),
            'email_verified_at' => $operator->email_verified_at ?? now(),
            'role' => UserRole::Operator,
        ])->save();

        $twTeam->members()->syncWithoutDetaching([
            $supervisor->id => ['role' => TeamRole::Member->value],
        ]);
        $supervisor->switchTeam($twTeam);

        $twTeam->members()->syncWithoutDetaching([
            $operator->id => ['role' => TeamRole::Member->value],
        ]);
        $operator->switchTeam($twTeam);
    }
}
