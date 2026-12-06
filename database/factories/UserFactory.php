<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function principalAdmin(): static
    {
        return $this->state(['role' => 'admin', 'email' => config('admin.principal_admin.email')]);
    }

    public function delegatedAdmin(string ...$privileges): static
    {
        return $this->state(['role' => 'admin', 'admin_privileges' => $privileges]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that all common profile fields required for identity verification are filled.
     */
    public function completeForVerification(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone' => '+33612345678',
            'avatar' => 'avatars/test-profile.jpg',
            'bio' => 'Profil complet utilisé pour les tests de vérification.',
            'country' => 'France',
            'city' => 'Paris',
            'address' => '10 rue de la Paix',
            'postal_code' => '75002',
            'email_verified_at' => now(),
        ]);
    }
}
