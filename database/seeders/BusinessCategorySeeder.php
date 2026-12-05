<?php

namespace Database\Seeders;

use App\Models\BusinessCategory;
use Illuminate\Database\Seeder;

class BusinessCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Food & Beverage',
                'slug' => 'food-beverage',
                'description' => 'Eateries, carinderias, bakeries, snack stalls, catering, and processed food products.',
                'sort_order' => 1,
            ],
            [
                'name' => 'Retail & Sari-Sari Store',
                'slug' => 'retail-sari-sari',
                'description' => 'Neighborhood convenience stores, dry goods, school supplies, apparel, and local trading.',
                'sort_order' => 2,
            ],
            [
                'name' => 'Agriculture & Agri-Processing',
                'slug' => 'agriculture-agri-processing',
                'description' => 'Crop farming, poultry, livestock, fisheries, farm inputs, and value-added agricultural goods.',
                'sort_order' => 3,
            ],
            [
                'name' => 'Local Services',
                'slug' => 'local-services',
                'description' => 'Repair shops, salons, laundry services, logistics, printing, tutoring, and skilled trades.',
                'sort_order' => 4,
            ],
            [
                'name' => 'Online Business & E-Commerce',
                'slug' => 'online-business',
                'description' => 'Social commerce, online reselling, digital freelance services, and home-based online stores.',
                'sort_order' => 5,
            ],
            [
                'name' => 'Crafts & Small Manufacturing',
                'slug' => 'crafts-manufacturing',
                'description' => 'Handicrafts, furniture making, tailoring, packaging, and light local production.',
                'sort_order' => 6,
            ],
        ];

        foreach ($categories as $category) {
            BusinessCategory::updateOrCreate(
                ['slug' => $category['slug']],
                array_merge($category, ['is_active' => true]),
            );
        }
    }
}
