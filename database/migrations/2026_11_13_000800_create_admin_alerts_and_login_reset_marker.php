<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blacklisted_ips', function (Blueprint $table): void {
            $table->unsignedBigInteger('login_failure_reset_event_id')->nullable();
            $table->unsignedBigInteger('login_request_reset_id')->nullable();
        });

        Schema::create('admin_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blacklisted_ip_id')->constrained()->cascadeOnDelete();
            $table->string('type', 50)->index();
            $table->string('attempted_email')->nullable();
            $table->unsignedInteger('failed_attempts')->default(0);
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['type', 'acknowledged_at', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_alerts');
        Schema::table('blacklisted_ips', function (Blueprint $table): void {
            $table->dropColumn('login_failure_reset_event_id');
            $table->dropColumn('login_request_reset_id');
        });
    }
};
