<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('location');
            $table->unsignedInteger('capacity')->nullable();
            $table->timestamps();
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->enum('status', ['draft', 'on_sale', 'sold_out', 'completed'])->default('on_sale')->index();
            $table->timestamps();
        });

        Schema::create('ticket_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('purchase_limit')->default(10);
            $table->timestamps();
            $table->unique(['event_id', 'name']);
        });

        Schema::table('items', function (Blueprint $table) {
            $table->foreignId('ticket_category_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::create('security_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('threat_assessment_id')->nullable()->constrained()->nullOnDelete();
            $table->char('session_hash', 64)->index();
            $table->string('ip_address', 45);
            $table->string('purpose')->default('checkout')->index();
            $table->string('challenge_type')->default('drag_target');
            $table->unsignedSmallInteger('target_x');
            $table->unsignedSmallInteger('target_y');
            $table->char('nonce_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->json('telemetry')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'purpose', 'expires_at']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('verification_hash', 64)->unique();
            $table->enum('status', ['valid', 'redeemed', 'cancelled'])->default('valid')->index();
            $table->timestamp('issued_at');
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('security_challenges');
        Schema::table('items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ticket_category_id');
        });
        Schema::dropIfExists('ticket_categories');
        Schema::dropIfExists('events');
        Schema::dropIfExists('venues');
    }
};
