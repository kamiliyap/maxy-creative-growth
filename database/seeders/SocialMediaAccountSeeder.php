<?php

namespace Database\Seeders;

use App\Models\SocialMediaAccount;
use Illuminate\Database\Seeder;

class SocialMediaAccountSeeder extends Seeder
{
    public function run(): void
    {
        SocialMediaAccount::firstOrCreate(
            [
                'platform' => 'TikTok',
                'username' => 'maxy.academy',
            ],
            [
                'account_name' => 'MAXY Academy',
                'profile_url' => 'https://www.tiktok.com/@maxy.academy',
                'description' => 'Akun resmi TikTok MAXY Academy',
                'is_active' => true,
            ],
        );
    }
}
