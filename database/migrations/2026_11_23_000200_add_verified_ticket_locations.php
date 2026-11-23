<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ticket_categories', 'layout_verified')) {
            Schema::table('ticket_categories', function (Blueprint $table): void {
                $table->boolean('layout_verified')->default(false)->after('seats_per_row');
            });
        }
        if (! Schema::hasColumn('ticket_categories', 'seat_sections')) {
            Schema::table('ticket_categories', function (Blueprint $table): void {
                $table->json('seat_sections')->nullable()->after('layout_verified');
            });
        }
        if (! Schema::hasColumn('ticket_categories', 'allocation_zone')) {
            Schema::table('ticket_categories', function (Blueprint $table): void {
                $table->string('allocation_zone', 100)->nullable()->after('seat_sections');
            });
        }

        if (! Schema::hasColumn('cart_items', 'selected_locations')) {
            Schema::table('cart_items', function (Blueprint $table): void {
                $table->json('selected_locations')->nullable()->after('selected_seats');
            });
        }

        if (! Schema::hasColumn('order_items', 'selected_locations')) {
            Schema::table('order_items', function (Blueprint $table): void {
                $table->json('selected_locations')->nullable()->after('selected_seats');
            });
        }

        if (! Schema::hasColumn('tickets', 'allocation_type')) {
            Schema::table('tickets', function (Blueprint $table): void {
                $table->string('allocation_type', 20)->default('general')->after('seat_label');
            });
        }
        if (! Schema::hasColumn('tickets', 'section_label')) {
            Schema::table('tickets', function (Blueprint $table): void {
                $table->string('section_label', 40)->nullable()->after('allocation_type');
            });
        }
        if (! Schema::hasColumn('tickets', 'row_label')) {
            Schema::table('tickets', function (Blueprint $table): void {
                $table->string('row_label', 20)->nullable()->after('section_label');
            });
        }
        if (! Schema::hasColumn('tickets', 'zone_label')) {
            Schema::table('tickets', function (Blueprint $table): void {
                $table->string('zone_label', 100)->nullable()->after('row_label');
            });
        }

        if (! Schema::hasColumn('event_seats', 'ticket_category_id')) {
            Schema::table('event_seats', function (Blueprint $table): void {
                $table->foreignId('ticket_category_id')->nullable()->after('event_id')->constrained()->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('event_seats', 'section_label')) {
            Schema::table('event_seats', function (Blueprint $table): void {
                $table->string('section_label', 40)->nullable()->after('ticket_category_id');
            });
        }
        if (! Schema::hasColumn('event_seats', 'row_label')) {
            Schema::table('event_seats', function (Blueprint $table): void {
                $table->string('row_label', 20)->nullable()->after('section_label');
            });
        }
        if (! Schema::hasColumn('event_seats', 'zone_label')) {
            Schema::table('event_seats', function (Blueprint $table): void {
                $table->string('zone_label', 100)->nullable()->after('row_label');
            });
        }

        $indexes = collect(Schema::getIndexes('event_seats'))->keyBy('name');
        if (! $indexes->has('event_seats_event_id_index')) {
            Schema::table('event_seats', fn (Blueprint $table) => $table->index('event_id', 'event_seats_event_id_index'));
        }
        $indexes = collect(Schema::getIndexes('event_seats'))->keyBy('name');
        if ($indexes->has('event_seats_event_id_seat_label_unique')) {
            Schema::table('event_seats', fn (Blueprint $table) => $table->dropUnique('event_seats_event_id_seat_label_unique'));
        }
        $indexes = collect(Schema::getIndexes('event_seats'))->keyBy('name');
        if (! $indexes->has('event_seat_location_unique')) {
            Schema::table('event_seats', fn (Blueprint $table) => $table->unique(['event_id', 'ticket_category_id', 'section_label', 'row_label', 'seat_label'], 'event_seat_location_unique'));
        }
        $indexes = collect(Schema::getIndexes('event_seats'))->keyBy('name');
        if (! $indexes->has('event_seats_category_location_status_index')) {
            Schema::table('event_seats', fn (Blueprint $table) => $table->index(['ticket_category_id', 'section_label', 'row_label', 'status'], 'event_seats_category_location_status_index'));
        }
    }

    public function down(): void
    {
        Schema::table('event_seats', function (Blueprint $table): void {
            $table->dropIndex('event_seats_category_location_status_index');
            $table->dropUnique('event_seat_location_unique');
            $table->unique(['event_id', 'seat_label']);
            $table->dropIndex('event_seats_event_id_index');
            $table->dropConstrainedForeignId('ticket_category_id');
            $table->dropColumn(['section_label', 'row_label', 'zone_label']);
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropColumn(['allocation_type', 'section_label', 'row_label', 'zone_label']);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('selected_locations');
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->dropColumn('selected_locations');
        });

        Schema::table('ticket_categories', function (Blueprint $table): void {
            $table->dropColumn(['layout_verified', 'seat_sections', 'allocation_zone']);
        });
    }
};
