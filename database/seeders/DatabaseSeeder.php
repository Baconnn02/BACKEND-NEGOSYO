<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BusinessCategorySeeder::class,
            SystemSettingSeeder::class,
            AiReferenceDocumentSeeder::class,
        ]);

        // Only load demo accounts and sample records in non-production environments
        if (! app()->environment('production')) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
