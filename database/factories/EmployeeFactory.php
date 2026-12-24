<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Employee> */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        return ['employee_number' => fake()->unique()->numerify('T-######'), 'nip' => fake()->unique()->numerify('9################'), 'name' => fake()->name(), 'joined_at' => '2020-01-01'];
    }

    /** Pegawai lengkap dengan akun dan perannya. */
    public function withUser(string $role = 'pegawai'): static
    {
        return $this->afterCreating(function (Employee $e) use ($role) {
            $user = User::factory()->create(['name' => $e->name]);
            $user->assignRole($role);
            $e->update(['user_id' => $user->id]);
            $e->setRelation('user', $user);
        });
    }
}
