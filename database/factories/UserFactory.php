<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $passwordHash;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password_hash' => static::$passwordHash ??= Hash::make('password123'),
            'role' => User::ROLE_STUDENT,
            'phone' => fake()->optional()->numerify('08##########'),
            'bio' => fake()->optional()->sentence(),
        ];
    }

    public function recruiter(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_RECRUITER,
        ]);
    }
}
