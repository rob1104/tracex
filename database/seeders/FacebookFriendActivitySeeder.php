<?php

namespace Database\Seeders;

use App\Models\FacebookFriendActivity;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class FacebookFriendActivitySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Las actividades de amistad de ejemplo solo se pueden generar en desarrollo o pruebas.');
        }

        $profile = Profile::query()->first();
        $user = User::query()->first();

        if ($profile === null || $user === null) {
            return;
        }

        FacebookFriendActivity::factory()
            ->count(5)
            ->create([
                'profile_id' => $profile->id,
                'user_id' => $user->id,
            ]);
    }
}
