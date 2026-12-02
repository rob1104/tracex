<?php

namespace Database\Factories;

use App\Models\FacebookFriendActivity;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacebookFriendActivity>
 */
class FacebookFriendActivityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $profileId = Profile::query()->value('id');

        if ($profileId === null) {
            throw new \RuntimeException('Crea un perfil antes de generar actividades de amistad.');
        }

        return [
            'user_id' => User::factory(),
            'profile_id' => $profileId,
            'evidence_text_import_id' => null,
            'friend_name' => fake()->name(),
            'activity_type' => fake()->randomElement(['friend_added', 'friend_request_accepted']),
            'occurred_at' => fake()->dateTimeBetween('-1 year'),
            'source_fingerprint' => fake()->unique()->sha256(),
            'source_line' => fake()->numberBetween(1, 1000),
            'activity_text' => fake()->sentence(),
        ];
    }
}
