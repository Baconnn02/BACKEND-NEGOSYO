<?php

namespace Database\Seeders;

use App\Enums\AssistanceStatus;
use App\Enums\IdeaStatus;
use App\Enums\PlanStatus;
use App\Enums\RegistrationStatus;
use App\Enums\ReviewStatus;
use App\Enums\TrainingStatus;
use App\Enums\UserRole;
use App\Models\AiEvaluation;
use App\Models\AppNotification;
use App\Models\AssistanceRequest;
use App\Models\BusinessCategory;
use App\Models\BusinessIdea;
use App\Models\BusinessPlan;
use App\Models\BusinessPlanVersion;
use App\Models\EntrepreneurProfile;
use App\Models\MunicipalReview;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Development Demo Seeder — clearly labeled sample accounts and realistic Tagoloan MSME examples.
 * Do NOT run with default credentials in production environments.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@negosyoconnect.local'],
            [
                'name' => 'Demo System Administrator',
                'password' => Hash::make('Password@123'),
                'role' => UserRole::Admin,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $municipal = User::updateOrCreate(
            ['email' => 'municipal@negosyoconnect.local'],
            [
                'name' => 'Maria Clara Santos (Demo Officer)',
                'password' => Hash::make('Password@123'),
                'role' => UserRole::MunicipalPersonnel,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $entrepreneur = User::updateOrCreate(
            ['email' => 'entrepreneur@negosyoconnect.local'],
            [
                'name' => 'Juan Dela Cruz (Demo Entrepreneur)',
                'password' => Hash::make('Password@123'),
                'role' => UserRole::Entrepreneur,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        EntrepreneurProfile::updateOrCreate(
            ['user_id' => $entrepreneur->id],
            [
                'phone' => '0917-555-0101',
                'barangay' => 'Poblacion',
                'address_details' => 'Purok 2, Poblacion, Tagoloan',
                'skills' => ['Food Preparation', 'Customer Service', 'Basic Bookkeeping'],
                'interests' => ['Food & Beverage', 'Local Agri-Products'],
                'business_experience' => 'Assisted family sari-sari store for 2 years and sells weekend homemade kakanin via neighborhood orders.',
                'available_capital' => 35000.00,
                'education_level' => 'College Graduate',
            ],
        );

        $foodCategory = BusinessCategory::where('slug', 'food-beverage')->first();
        $servicesCategory = BusinessCategory::where('slug', 'local-services')->first();

        if ($foodCategory) {
            $idea = BusinessIdea::updateOrCreate(
                [
                    'user_id' => $entrepreneur->id,
                    'business_name' => 'Tagoloan Native Kakanin & Merienda Hub (Demo)',
                ],
                [
                    'category_id' => $foodCategory->id,
                    'description' => 'A small neighborhood merienda stall and pre-order kitchen offering freshly steamed kakanin, banana cue, and brewed coffee for commuters, students, and office workers near Poblacion.',
                    'products_services' => 'Puto cheese, kutsinta, bibingka, suman, afternoon merienda snacks, and bilao party trays on pre-order.',
                    'proposed_location' => 'Near Poblacion Public Market & Barangay Hall, Tagoloan',
                    'estimated_capital' => 35000.00,
                    'target_customers' => 'Morning commuters, nearby school students, market shoppers, and local households ordering weekend bilao trays.',
                    'business_goals' => 'Establish consistent daily merienda sales within 3 months and build repeat pre-order clients for family events.',
                    'status' => IdeaStatus::PlanGenerated,
                ],
            );

            AiEvaluation::updateOrCreate(
                [
                    'business_idea_id' => $idea->id,
                    'prompt_version' => 'demo-seed-v1',
                ],
                [
                    'requested_by' => $entrepreneur->id,
                    'overall_summary' => 'Sample Demo Evaluation: The native kakanin and merienda concept aligns with modest starting capital and leverages the founder\'s existing food preparation experience, provided daily spoilage and ingredient cost fluctuations are managed carefully.',
                    'strengths' => [
                        'Familiar, culturally popular product offerings suitable for repeat daily purchases.',
                        'Pre-order bilao trays can reduce waste and improve cash predictability.',
                        'Proposed capital of PHP 35,000 is practical for a home-kitchen and small stall start.',
                    ],
                    'weaknesses' => [
                        'Perishable food items risk daily spoilage if production volume is not matched to demand.',
                        'No detailed recipe costing or supplier quotes provided yet.',
                    ],
                    'opportunities' => [
                        'Bulk pre-orders for barangay meetings, school events, and family gatherings.',
                        'Local social media messaging groups for advance orders and pickup scheduling.',
                    ],
                    'risks' => [
                        'Rising costs of glutinous rice, coconut milk, sugar, and cooking gas.',
                        'Direct competition from existing carinderias and ambulant merienda vendors.',
                    ],
                    'target_market_suggestions' => [
                        'Test demand with morning commuter combo packs before expanding menu variety.',
                        'Offer scheduled afternoon delivery or pickup bundles for nearby offices.',
                    ],
                    'missing_information' => [
                        'Estimated daily stall rent and utility expenses.',
                        'Actual ingredient unit prices from local Tagoloan market suppliers.',
                        'Planned operating hours and manpower requirements.',
                    ],
                    'improvement_recommendations' => [
                        'Calculate exact cost per serving before finalizing selling prices.',
                        'Start with 3 to 4 best-selling items to minimize waste and prep complexity.',
                        'Confirm sanitary and local permit requirements with the appropriate municipal offices.',
                    ],
                    'potential_challenges' => [
                        'Maintaining consistent taste and freshness during humid weather.',
                        'Balancing early-morning production time with afternoon stall operations.',
                    ],
                    'advisory_disclaimer' => config('negosyo.advisory_disclaimer'),
                    'model_name' => 'demo-seeded-example',
                    'status' => 'completed',
                ],
            );

            $plan = BusinessPlan::updateOrCreate(
                [
                    'business_idea_id' => $idea->id,
                    'user_id' => $entrepreneur->id,
                    'title' => 'Initial Business Plan — Tagoloan Native Kakanin & Merienda Hub (Demo)',
                ],
                [
                    'executive_summary' => 'This initial draft outlines a micro-scale kakanin and afternoon merienda business in Poblacion, Tagoloan, starting with PHP 35,000 in owner capital. Operations focus on freshly prepared traditional snacks and pre-order bilao trays. All financial figures in this draft are illustrative estimates requiring local supplier verification.',
                    'business_description' => 'Tagoloan Native Kakanin & Merienda Hub operates as a sole proprietorship preparing fresh daily snacks from a clean home kitchen with a small pickup/counter display near Poblacion.',
                    'products_services' => 'Core items: Puto cheese, kutsinta with yema dip, cassava cake, suman, and pre-ordered assorted kakanin bilao trays (small, medium, large).',
                    'target_market' => 'Local commuters, students, market-goers, and households in Poblacion and adjacent Tagoloan barangays looking for affordable, freshly made merienda.',
                    'marketing_plan' => 'Neighborhood word-of-mouth, clean signage at the stall, free sample bites during launch week, and local Facebook/Messenger pre-order announcements for weekend bilao trays.',
                    'operational_plan' => 'Ingredient sourcing at the local public market every other day; morning preparation from 5:00 AM to 8:00 AM; counter sales and pre-order pickups from 8:30 AM to 5:00 PM; daily sales and expense logbook.',
                    'startup_cost_estimates' => [
                        ['item' => 'Steamers, baking trays, and kitchen utensils (Estimate)', 'amount' => 9500, 'notes' => 'Verify local hardware/market prices'],
                        ['item' => 'Initial raw ingredients & packaging stock (Estimate)', 'amount' => 8000, 'notes' => 'First 1-2 weeks of ingredients and food-grade containers'],
                        ['item' => 'Display table, food cover, and signage (Estimate)', 'amount' => 6500, 'notes' => 'Compact sanitary counter setup'],
                        ['item' => 'Permits, registration & documentation allowance (Estimate)', 'amount' => 4000, 'notes' => 'Confirm actual fees with DTI, Barangay, and Municipality'],
                        ['item' => 'Working capital & contingency reserve (Estimate)', 'amount' => 7000, 'notes' => 'Buffer for utilities and restocking'],
                    ],
                    'financial_projections' => [
                        'disclaimer' => 'Illustrative estimates only — not guaranteed revenue or profit. Update with verified local pricing.',
                        'assumptions' => [
                            'Estimated 25 operating days per month',
                            'Illustrative average daily sales target subject to actual foot traffic',
                            'Estimated raw ingredient cost ratio of 50%–55% of sales',
                        ],
                        'monthly_estimates' => [
                            ['period' => 'Month 1 (Launch Estimate)', 'estimated_revenue' => 30000, 'estimated_expenses' => 23500, 'estimated_net' => 6500],
                            ['period' => 'Month 2 (Estimate)', 'estimated_revenue' => 36000, 'estimated_expenses' => 26500, 'estimated_net' => 9500],
                            ['period' => 'Month 3 (Estimate)', 'estimated_revenue' => 42000, 'estimated_expenses' => 29500, 'estimated_net' => 12500],
                        ],
                    ],
                    'risk_analysis' => 'Key risks include ingredient price spikes, unsold perishable stock, and rainy-day foot traffic drops. Mitigation includes batch cooking in smaller cycles, promoting advance bilao orders, and tracking daily waste.',
                    'assumptions_notes' => 'Demo draft plan: All cost and monthly figures are illustrative estimates and must be verified with local Tagoloan suppliers and offices before making financial commitments.',
                    'status' => PlanStatus::SubmittedForGuidance,
                    'current_version' => 1,
                    'model_name' => 'demo-seeded-example',
                    'submitted_at' => now()->subDays(2),
                ],
            );

            BusinessPlanVersion::updateOrCreate(
                [
                    'business_plan_id' => $plan->id,
                    'version_number' => 1,
                ],
                [
                    'snapshot' => $plan->toSnapshot(),
                    'change_summary' => 'Initial demo draft generated',
                    'created_by' => $entrepreneur->id,
                    'created_at' => now()->subDays(2),
                ],
            );

            MunicipalReview::updateOrCreate(
                [
                    'business_plan_id' => $plan->id,
                    'status' => ReviewStatus::Submitted,
                ],
                [
                    'reviewer_id' => $municipal->id,
                    'comments' => 'Received for optional advisory review. Initial structure is clear; waiting for detailed review session.',
                    'recommendations' => null,
                    'disclaimer_acknowledged' => true,
                    'reviewed_at' => null,
                ],
            );

            AssistanceRequest::updateOrCreate(
                [
                    'user_id' => $entrepreneur->id,
                    'subject' => 'Guidance on Food Costing & Local Training Schedule (Demo)',
                ],
                [
                    'business_plan_id' => $plan->id,
                    'assigned_to' => $municipal->id,
                    'request_type' => 'business_guidance',
                    'details' => 'Would like advice on setting up a simple daily costing sheet and joining any upcoming bookkeeping seminar for small food entrepreneurs.',
                    'status' => AssistanceStatus::InProgress,
                    'response_notes' => 'Thank you for reaching out. You may join our upcoming Basic Bookkeeping & Pricing Workshop listed under Training Programs.',
                ],
            );
        }

        if ($servicesCategory) {
            BusinessIdea::updateOrCreate(
                [
                    'user_id' => $entrepreneur->id,
                    'business_name' => 'Poblacion Express Laundry Pickup (Demo Draft)',
                ],
                [
                    'category_id' => $servicesCategory->id,
                    'description' => 'Wash-dry-fold laundry service with scheduled barangay pickup and delivery for busy households and boarding house residents.',
                    'products_services' => 'Per-kilo wash-dry-fold, comforter washing, and doorstep pickup/delivery.',
                    'proposed_location' => 'Barangay Casinglot / Poblacion corridor, Tagoloan',
                    'estimated_capital' => 85000.00,
                    'target_customers' => 'Working families, industrial zone employees, and students renting rooms.',
                    'business_goals' => 'Acquire 40 recurring weekly laundry households within 6 months.',
                    'status' => IdeaStatus::Draft,
                ],
            );
        }

        $training = TrainingProgram::updateOrCreate(
            ['title' => 'Basic Bookkeeping & Product Costing for Micro-Entrepreneurs (Demo)'],
            [
                'created_by' => $municipal->id,
                'description' => 'A practical half-day workshop covering daily cashbook tracking, separating household and business finances, and computing product selling prices accurately.',
                'trainer_name' => 'MSME Advisory Facilitator (Demo)',
                'location' => 'Tagoloan Livelihood & Training Center (Sample Venue)',
                'schedule_start' => now()->addDays(10)->setTime(9, 0),
                'schedule_end' => now()->addDays(10)->setTime(12, 0),
                'capacity' => 40,
                'status' => TrainingStatus::Published,
            ],
        );

        TrainingProgram::updateOrCreate(
            ['title' => 'Digital Marketing & Social Commerce Basics for Local Shops (Demo)'],
            [
                'created_by' => $municipal->id,
                'description' => 'Learn how to present products clearly online, manage customer inquiries, and take local pre-orders responsibly using low-cost mobile tools.',
                'trainer_name' => 'Local Digital Skills Mentor (Demo)',
                'location' => 'Poblacion Multi-Purpose Hall, Tagoloan (Sample Venue)',
                'schedule_start' => now()->addDays(21)->setTime(13, 30),
                'schedule_end' => now()->addDays(21)->setTime(16, 30),
                'capacity' => 35,
                'status' => TrainingStatus::Published,
            ],
        );

        TrainingRegistration::updateOrCreate(
            [
                'training_program_id' => $training->id,
                'user_id' => $entrepreneur->id,
            ],
            [
                'status' => RegistrationStatus::Registered,
                'registered_at' => now()->subDay(),
            ],
        );

        AppNotification::firstOrCreate(
            [
                'user_id' => $entrepreneur->id,
                'title' => 'Welcome to NegosyoConnect AI',
            ],
            [
                'type' => 'system',
                'message' => 'Your demo entrepreneur account is ready. Submit a business idea, run an AI evaluation, or review your sample business plan.',
                'action_url' => '/entrepreneur/dashboard',
                'data' => ['seeded' => true],
            ],
        );

        AppNotification::firstOrCreate(
            [
                'user_id' => $municipal->id,
                'title' => 'New Plan Submitted for Advisory Review',
            ],
            [
                'type' => 'plan_submitted',
                'message' => 'A demo business plan (Tagoloan Native Kakanin & Merienda Hub) is awaiting optional municipal guidance.',
                'action_url' => '/municipal/reviews',
                'data' => ['seeded' => true],
            ],
        );
    }
}
