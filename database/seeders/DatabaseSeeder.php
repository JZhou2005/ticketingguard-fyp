<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\Event;
use App\Models\SecuritySetting;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $adminPassword = config('demo.admin_password');
        $userPassword = config('demo.user_password');

        if (app()->environment('production') && (blank($adminPassword) || blank($userPassword))) {
            throw new \RuntimeException('DEMO_ADMIN_PASSWORD and DEMO_USER_PASSWORD must be configured before production seeding.');
        }

        $adminPassword = $adminPassword ?: 'Admin123!';
        $userPassword = $userPassword ?: 'User123!';

        User::updateOrCreate(['email' => 'admin@fyp.test'], [
            'name' => 'FYP Administrator', 'password' => Hash::make($adminPassword), 'role' => 'admin', 'is_active' => true,
        ]);
        User::updateOrCreate(['email' => 'user@fyp.test'], [
            'name' => 'Demo User', 'password' => Hash::make($userPassword), 'role' => 'user', 'is_active' => true,
        ]);

        $venues = [
            'TM Stadium Nasional' => Venue::updateOrCreate(['name' => 'TM Stadium Nasional'], [
                'location' => 'Bukit Jalil, Kuala Lumpur, Malaysia',
                'capacity' => 87411,
            ]),
            'Unifi Arena' => Venue::updateOrCreate(['name' => 'Unifi Arena'], [
                'location' => 'Kuala Lumpur, Malaysia',
                'capacity' => 16000,
            ]),
        ];

        $eventDefinitions = [
            [
                'title' => 'Coldplay: Music of the Spheres Tour',
                'short' => 'Coldplay Spheres',
                'venue' => 'Unifi Arena',
                'description' => 'A four-tier arena allocation protected by behavioural telemetry and account-level anti-scalping limits.',
                'image_url' => 'https://images.unsplash.com/photo-1470225620780-dba8ba36b745?auto=format&fit=crop&w=1200&q=82',
                'starts_at' => '2026-11-20 20:00:00',
                'status' => 'on_sale',
                'categories' => [
                    ['name' => 'Ultimate Spheres VIP Experience', 'price' => 1288.00, 'stock' => 150, 'limit' => 4],
                    ['name' => 'VIP Standing Experience', 'price' => 799.00, 'stock' => 800, 'limit' => 4],
                    ['name' => 'Category 1 Reserved Seating', 'price' => 499.00, 'stock' => 1500, 'limit' => 8],
                    ['name' => 'Category 2 General Admission', 'price' => 298.00, 'stock' => 2500, 'limit' => 8],
                ],
            ],
            [
                'title' => 'BTS World Tour: Kuala Lumpur',
                'short' => 'BTS World Tour',
                'venue' => 'TM Stadium Nasional',
                'description' => 'A high-demand stadium release with VIP and reserved seating allocations protected against automated bulk purchasing.',
                'image_url' => '/images/events/bts.png',
                'starts_at' => '2026-12-12 20:00:00',
                'ends_at' => '2026-12-13 20:00:00',
                'status' => 'on_sale',
                'categories' => [
                    ['name' => 'Soundcheck VIP Package', 'price' => 1288.00, 'stock' => 250, 'limit' => 4],
                    ['name' => 'CAT 1 Reserved Seating', 'price' => 988.00, 'stock' => 1200, 'limit' => 8],
                    ['name' => 'CAT 3 Reserved Seating', 'price' => 738.00, 'stock' => 2200, 'limit' => 8],
                    ['name' => 'CAT 5 Upper Tier', 'price' => 538.00, 'stock' => 3200, 'limit' => 8],
                ],
            ],
            [
                'title' => 'BigBang: World Tour 2027',
                'short' => 'BigBang World Tour',
                'venue' => 'TM Stadium Nasional',
                'description' => 'An upcoming stadium concert using the existing TicketingGuard demo venue, purchase limits, and protected inventory controls.',
                'image_url' => '/images/events/bigbang.png',
                'starts_at' => '2027-01-09 20:00:00',
                'ends_at' => '2027-01-10 20:00:00',
                'status' => 'on_sale',
                'categories' => [
                    ['name' => 'Soundcheck VIP Package', 'price' => 1288.00, 'stock' => 250, 'limit' => 4],
                    ['name' => 'CAT 1 Reserved Seating', 'price' => 988.00, 'stock' => 1200, 'limit' => 8],
                    ['name' => 'CAT 3 Reserved Seating', 'price' => 738.00, 'stock' => 2200, 'limit' => 8],
                    ['name' => 'CAT 5 Upper Tier', 'price' => 538.00, 'stock' => 3200, 'limit' => 8],
                ],
            ],
            [
                'title' => 'Jay Chou World Tour: Kuala Lumpur',
                'short' => 'Jay Chou World Tour',
                'venue' => 'TM Stadium Nasional',
                'description' => 'An upcoming stadium concert using the existing TicketingGuard demo venue, purchase limits, and protected inventory controls.',
                'image_url' => '/images/events/jay-chou.png',
                'starts_at' => '2027-01-23 19:30:00',
                'ends_at' => '2027-01-23 19:30:00',
                'status' => 'on_sale',
                'categories' => [
                    ['name' => 'Soundcheck VIP Package', 'price' => 1288.00, 'stock' => 250, 'limit' => 4],
                    ['name' => 'CAT 1 Reserved Seating', 'price' => 988.00, 'stock' => 1200, 'limit' => 8],
                    ['name' => 'CAT 3 Reserved Seating', 'price' => 738.00, 'stock' => 2200, 'limit' => 8],
                    ['name' => 'CAT 5 Upper Tier', 'price' => 538.00, 'stock' => 3200, 'limit' => 8],
                ],
            ],
            [
                'title' => 'Alan Tam Live in Kuala Lumpur',
                'short' => 'Alan Tam Live',
                'venue' => 'Unifi Arena',
                'description' => 'An upcoming arena concert using the existing TicketingGuard demo venue, purchase limits, and protected inventory controls.',
                'image_url' => '/images/events/alan-tam.png',
                'starts_at' => '2026-11-28 20:00:00',
                'ends_at' => '2026-11-29 20:00:00',
                'status' => 'on_sale',
                'categories' => [
                    ['name' => 'Alan Tam VIP Lounge', 'price' => 1088.00, 'stock' => 180, 'limit' => 4],
                    ['name' => 'Category 1 Reserved Seating', 'price' => 499.00, 'stock' => 1500, 'limit' => 8],
                    ['name' => 'Category 2 General Admission', 'price' => 298.00, 'stock' => 2500, 'limit' => 8],
                ],
            ],
            [
                'title' => 'Westlife Live in Kuala Lumpur',
                'short' => 'Westlife Live',
                'venue' => 'Unifi Arena',
                'description' => 'An upcoming arena concert using the existing TicketingGuard demo venue, purchase limits, and protected inventory controls.',
                'image_url' => '/images/events/westlife.png',
                'starts_at' => '2027-01-13 20:00:00',
                'ends_at' => '2027-01-14 20:00:00',
                'status' => 'on_sale',
                'categories' => [
                    ['name' => 'Westlife VIP Lounge', 'price' => 1088.00, 'stock' => 180, 'limit' => 4],
                    ['name' => 'Category 1 Reserved Seating', 'price' => 499.00, 'stock' => 1500, 'limit' => 8],
                    ['name' => 'CAT 1 Front Standing', 'price' => 688.00, 'stock' => 1400, 'limit' => 8],
                    ['name' => 'CAT 3 General Admission', 'price' => 298.00, 'stock' => 3000, 'limit' => 8],
                ],
            ],
            [
                'title' => 'Dua Lipa: Radical Optimism Asia Tour',
                'short' => 'Radical Optimism',
                'venue' => 'Unifi Arena',
                'description' => 'A live arena tour allocation with secure inventory locking, cumulative purchase limits, and signed e-tickets.',
                'image_url' => 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?auto=format&fit=crop&w=1200&q=82',
                'starts_at' => '2026-11-28 20:30:00',
                'status' => 'on_sale',
                'categories' => [
                    ['name' => 'Radical Optimism VIP Lounge', 'price' => 1088.00, 'stock' => 180, 'limit' => 4],
                    ['name' => 'Category 1 Reserved Seating', 'price' => 499.00, 'stock' => 1500, 'limit' => 8],
                    ['name' => 'CAT 1 Front Standing', 'price' => 688.00, 'stock' => 1400, 'limit' => 8],
                    ['name' => 'CAT 3 General Admission', 'price' => 298.00, 'stock' => 3000, 'limit' => 8],
                ],
            ],
            [
                'title' => 'Billie Eilish: Hit Me Hard and Soft Tour',
                'short' => 'Hit Me Hard and Soft',
                'venue' => 'TM Stadium Nasional',
                'description' => 'A 2027 presale preview. Categories are visible for demonstration, while purchasing remains locked until public release.',
                'image_url' => 'https://images.unsplash.com/photo-1516450360452-9312f5e86fc7?auto=format&fit=crop&w=1200&q=82',
                'starts_at' => '2027-01-16 20:00:00',
                'status' => 'draft',
                'categories' => [
                    ['name' => 'Hit Me Hard VIP Experience', 'price' => 1688.00, 'stock' => 200, 'limit' => 4],
                    ['name' => 'CAT 2 Reserved Seating', 'price' => 888.00, 'stock' => 1500, 'limit' => 8],
                    ['name' => 'CAT 7 General Admission', 'price' => 288.00, 'stock' => 3500, 'limit' => 8],
                ],
            ],
            [
                'title' => 'Olivia Rodrigo: GUTS World Tour 2027',
                'short' => 'GUTS World Tour',
                'venue' => 'TM Stadium Nasional',
                'description' => 'A 2027 presale catalogue entry used to demonstrate scheduled allocation controls before checkout is enabled.',
                'image_url' => 'https://images.unsplash.com/photo-1459749411175-04bf5292ceea?auto=format&fit=crop&w=1200&q=82',
                'starts_at' => '2027-03-05 19:30:00',
                'status' => 'draft',
                'categories' => [
                    ['name' => 'Spill Ur Guts VIP Pit', 'price' => 1288.00, 'stock' => 150, 'limit' => 4],
                    ['name' => 'CAT 2 Reserved Seating', 'price' => 828.00, 'stock' => 1600, 'limit' => 8],
                    ['name' => 'CAT 6 Upper Tier', 'price' => 428.00, 'stock' => 3400, 'limit' => 8],
                ],
            ],
        ];

        foreach ($eventDefinitions as $definition) {
            $event = Event::updateOrCreate(['title' => $definition['title']], [
                'venue_id' => $venues[$definition['venue']]->id,
                'description' => $definition['description'],
                'image_url' => $definition['image_url'],
                'starts_at' => $definition['starts_at'],
                'ends_at' => $definition['ends_at'] ?? null,
                'status' => $definition['status'],
            ]);

            foreach ($definition['categories'] as $allocation) {
                $category = TicketCategory::updateOrCreate(
                    ['event_id' => $event->id, 'name' => $allocation['name']],
                    [
                        'purchase_limit' => $allocation['limit'],
                        'allocation_zone' => str_contains(strtolower($allocation['name']), 'standing') || str_contains(strtolower($allocation['name']), 'pit')
                            ? 'Standing area'
                            : (str_contains(strtolower($allocation['name']), 'general admission') ? 'General admission area' : null),
                    ]
                );
                Item::updateOrCreate(['name' => $definition['short'].' — '.$allocation['name']], [
                    'ticket_category_id' => $category->id,
                    'description' => $allocation['name'].' allocation for '.$definition['title'].'.',
                    'details' => 'One cryptographically verifiable e-ticket is issued for each successful allocation. Inventory is locked and checked again during protected checkout.',
                    'purchase_notes' => 'This FYP uses simulated payment methods. No real charge is made. Organizer limits are enforced cumulatively for each customer account.',
                    'price' => $allocation['price'],
                    'stock' => $allocation['stock'],
                    'is_active' => $definition['status'] === 'on_sale',
                ]);
            }
        }

        // Keep the normal demo seed reproducible: reserved categories receive a
        // consistent FYP seat map, while standing/GA categories receive named zones.
        $this->call(DemoVenueSeatSeeder::class);

        Event::where('title', 'Sentinel Technology Showcase 2026')->update(['status' => 'completed']);
        Item::whereIn('name', ['Event Ticket A', 'Event Ticket B', 'Limited Product C'])->update(['is_active' => false]);

        foreach ([
            ['key' => 'failed_login_limit', 'label' => 'Failed login limit', 'value' => 5, 'unit' => 'attempts', 'description' => 'Failed attempts from one device before a temporary device block.'],
            ['key' => 'login_attempt_limit', 'label' => 'Login request limit', 'value' => 10, 'unit' => 'requests', 'description' => 'All login submissions allowed during the login window.'],
            ['key' => 'login_window_minutes', 'label' => 'Login monitoring window', 'value' => 5, 'unit' => 'minutes', 'description' => 'Rolling period used to count login activity.'],
            ['key' => 'general_request_limit', 'label' => 'General request limit', 'value' => 100, 'unit' => 'requests/min', 'description' => 'Maximum requests per account or device across normal pages each minute.'],
            ['key' => 'checkout_request_limit', 'label' => 'Checkout request limit', 'value' => 10, 'unit' => 'requests/min', 'description' => 'Maximum checkout submissions per account each minute.'],
            ['key' => 'blacklist_after_rate_limits', 'label' => 'Rate-limit escalation', 'value' => 3, 'unit' => 'violations', 'description' => 'Rate-limit events in ten minutes before a device or account block.'],
            ['key' => 'blacklist_duration_minutes', 'label' => 'Legacy IP block duration', 'value' => 60, 'unit' => 'minutes', 'description' => 'Legacy setting, retained for compatibility; identity-aware IP blocks use a 15-minute first duration.'],
            ['key' => 'risk_monitor_threshold', 'label' => 'Risk monitoring threshold', 'value' => 2, 'unit' => 'score', 'description' => 'Minimum adaptive risk score recorded as elevated activity.'],
            ['key' => 'risk_throttle_threshold', 'label' => 'Risk throttling threshold', 'value' => 4, 'unit' => 'score', 'description' => 'Risk score at which throttling is recommended.'],
            ['key' => 'risk_challenge_threshold', 'label' => 'CAPTCHA challenge threshold', 'value' => 6, 'unit' => 'score', 'description' => 'Risk score at which the frontend CAPTCHA module should challenge the request.'],
            ['key' => 'risk_block_threshold', 'label' => 'Adaptive blocking threshold', 'value' => 9, 'unit' => 'score', 'description' => 'Risk score that triggers a temporary device and, if signed in, account block.'],
        ] as $setting) {
            SecuritySetting::updateOrCreate(['key' => $setting['key']], [...$setting, 'is_editable' => true]);
        }
    }
}
