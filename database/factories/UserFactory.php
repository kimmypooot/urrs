<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'imis_user_id' => fake()->unique()->numberBetween(1, 1_000_000),
            'username' => fake()->unique()->userName(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role' => UserRole::CollectingOfficer,
            'office_id' => fn () => self::homeOffice(),
        ];
    }

    /** The office people and receipts belong to when a test does not say which: the first one, made when there is none. */
    public static function homeOffice(): int
    {
        return DB::table('offices')->min('id')
            ?? DB::table('offices')->insertGetId(['office_name' => 'Home Office', 'imis_code' => 'HOME', 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    public function administrator(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::Administrator]);
    }
}
