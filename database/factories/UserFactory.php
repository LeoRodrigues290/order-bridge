<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => 'Olivia Reed',
            'email' => $this->faker->unique()->safeEmail(),
            'password' => 'correct-password',
            'role' => Role::Operator,
        ];
    }
}
