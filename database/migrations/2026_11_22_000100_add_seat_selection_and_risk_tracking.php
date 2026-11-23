<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_categories', function (Blueprint $table): void {
            $table->decimal('seat_selection_fee', 8, 2)->default(25)->after('purchase_limit');
            $table->unsignedTinyInteger('seat_rows')->default(8)->after('seat_selection_fee');
            $table->unsignedTinyInteger('seats_per_row')->default(20)->after('seat_rows');
        });

        Schema::table('security_devices', function (Blueprint $table): void {
            $table->char('fingerprint_hash', 64)->nullable()->after('token_hash')->index();
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->json('selected_seats')->nullable()->after('quantity');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('threat_assessment_id')->nullable()->after('payment_method')->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('risk_score')->default(0)->after('threat_assessment_id');
            $table->string('risk_level', 20)->default('low')->after('risk_score');
            $table->string('risk_action', 20)->default('allow')->after('risk_level');
            $table->json('risk_signals')->nullable()->after('risk_action');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->json('selected_seats')->nullable()->after('quantity');
            $table->decimal('seat_fee_total', 10, 2)->default(0)->after('selected_seats');
        });

        Schema::table('tickets', function (Blueprint $table): void {
            $table->string('seat_label', 20)->nullable()->after('user_id');
            $table->decimal('seat_fee', 8, 2)->default(0)->after('seat_label');
            $table->unsignedTinyInteger('risk_score')->default(0)->after('seat_fee');
            $table->string('risk_level', 20)->default('low')->after('risk_score');
            $table->index(['order_item_id', 'seat_label']);
        });

        Schema::create('event_seats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('seat_label', 20);
            $table->string('status', 20)->default('available')->index();
            $table->string('hold_token', 80)->nullable()->index();
            $table->timestamp('hold_expires_at')->nullable()->index();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('ticket_id')->nullable();
            $table->foreign('ticket_id')->references('id')->on('tickets')->nullOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'seat_label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_seats');

        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex(['order_item_id', 'seat_label']);
            $table->dropColumn(['seat_label', 'seat_fee', 'risk_score', 'risk_level']);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['selected_seats', 'seat_fee_total']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('threat_assessment_id');
            $table->dropColumn(['risk_score', 'risk_level', 'risk_action', 'risk_signals']);
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->dropColumn('selected_seats');
        });

        Schema::table('ticket_categories', function (Blueprint $table): void {
            $table->dropColumn(['seat_selection_fee', 'seat_rows', 'seats_per_row']);
        });

        Schema::table('security_devices', function (Blueprint $table): void {
            $table->dropColumn('fingerprint_hash');
        });
    }
};
