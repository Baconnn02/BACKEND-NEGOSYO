<?php

namespace Database\Seeders;

use App\Models\AiReferenceDocument;
use Illuminate\Database\Seeder;

class AiReferenceDocumentSeeder extends Seeder
{
    public function run(): void
    {
        $references = [
            [
                'title' => 'General Philippine MSME Startup Planning Checklist',
                'category' => 'planning',
                'content' => 'Small businesses in the Philippines generally verify business name registration (DTI for sole proprietorships or SEC for partnerships/corporations), barangay clearance, local business permit requirements, and BIR registration directly with the appropriate agencies. Actual fees and requirements must be confirmed with local offices.',
                'source_reference' => 'General Philippine MSME Planning Guidance (Verify locally)',
                'is_active' => true,
            ],
            [
                'title' => 'Food Safety & Sanitation Reminder for Small Food Ventures',
                'category' => 'food',
                'content' => 'Food-related micro and small businesses should plan for sanitary food handling practices, clean storage, supplier reliability, perishable inventory control, and verifying applicable health or sanitary permit requirements with local health offices.',
                'source_reference' => 'General Micro-Enterprise Food Operations Guidance',
                'is_active' => true,
            ],
            [
                'title' => 'Cash Flow & Recordkeeping Basics for Micro-Entrepreneurs',
                'category' => 'finance',
                'content' => 'Separating personal and business funds, tracking daily sales and expenses, maintaining an emergency buffer for working capital, and validating unit pricing against actual local supplier quotes help reduce early cash-flow pressure.',
                'source_reference' => 'General MSME Financial Literacy Guidance',
                'is_active' => true,
            ],
        ];

        foreach ($references as $reference) {
            AiReferenceDocument::updateOrCreate(
                ['title' => $reference['title']],
                $reference,
            );
        }
    }
}
