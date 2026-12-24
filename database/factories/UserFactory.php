<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->name(), 'username' => fake()->unique()->regexify('[a-z]{8}[0-9]{4}'), 'email' => fake()->unique()->safeEmail(), 'password' => 'KataSandi12345'];
    }
}
