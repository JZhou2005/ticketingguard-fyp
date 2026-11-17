<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_devices', function (Blueprint $table): void {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->string('first_ip_address', 45)->nullable();
            $table->string('last_ip_address', 45)->nullable()->index();
            $table->string('browser_family', 40)->nullable();
            $table->string('os_family', 40)->nullable();
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at')->index();
            $table->timestamps();
        });

        Schema::create('device_user_logins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('security_device_id')->constrained('security_devices')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('first_success_at');
            $table->dateTime('last_success_at');
            $table->dateTime('trusted_at')->nullable();
            $table->timestamps();
            $table->unique(['security_device_id', 'user_id']);
        });

        Schema::create('security_blocks', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 20)->index();
            $table->foreignId('security_device_id')->nullable()->constrained('security_devices')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rule_code', 80);
            $table->string('reason');
            $table->dateTime('starts_at');
            $table->dateTime('blocked_until');
            $table->dateTime('released_at')->nullable();
            $table->unsignedInteger('escalation_level')->default(0);
            $table->unsignedBigInteger('event_reset_id')->nullable();
            $table->unsignedBigInteger('request_reset_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('admin_note')->nullable();
            $table->timestamps();
            $table->index(['security_device_id', 'blocked_until']);
            $table->index(['user_id', 'blocked_until']);
        });

        Schema::create('security_allowlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 20)->index();
            $table->foreignId('security_device_id')->nullable()->constrained('security_devices')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('expires_at');
            $table->foreignId('created_by')->constrained('users');
            $table->text('admin_note');
            $table->timestamps();
            $table->index(['scope', 'ip_address', 'expires_at']);
        });

        Schema::table('request_logs', function (Blueprint $table): void {
            $table->foreignId('security_device_id')->nullable()->constrained('security_devices')->nullOnDelete();
            $table->string('browser_family', 40)->nullable();
            $table->string('os_family', 40)->nullable();
            $table->index(['security_device_id', 'endpoint', 'created_at'], 'request_device_endpoint_time');
        });

        Schema::table('security_events', function (Blueprint $table): void {
            $table->foreignId('security_device_id')->nullable()->constrained('security_devices')->nullOnDelete();
        });

        Schema::table('threat_assessments', function (Blueprint $table): void {
            $table->foreignId('security_device_id')->nullable()->constrained('security_devices')->nullOnDelete();
        });

        Schema::table('blacklisted_ips', function (Blueprint $table): void {
            $table->string('rule_code', 80)->nullable();
            $table->unsignedInteger('escalation_level')->default(0);
        });

        Schema::table('admin_alerts', function (Blueprint $table): void {
            $table->foreignId('security_block_id')->nullable()->constrained('security_blocks')->nullOnDelete();
            $table->foreignId('blacklisted_ip_id')->nullable()->change();
        });

        Schema::table('access_recovery_requests', function (Blueprint $table): void {
            $table->foreignId('security_block_id')->nullable()->constrained('security_blocks')->nullOnDelete();
            $table->foreignId('security_device_id')->nullable()->constrained('security_devices')->nullOnDelete();
            $table->foreignId('blacklisted_ip_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('access_recovery_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('security_block_id');
            $table->dropConstrainedForeignId('security_device_id');
            $table->foreignId('blacklisted_ip_id')->nullable(false)->change();
        });
        Schema::table('admin_alerts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('security_block_id');
            $table->foreignId('blacklisted_ip_id')->nullable(false)->change();
        });
        Schema::table('blacklisted_ips', fn (Blueprint $table) => $table->dropColumn(['rule_code', 'escalation_level']));
        Schema::table('threat_assessments', fn (Blueprint $table) => $table->dropConstrainedForeignId('security_device_id'));
        Schema::table('security_events', fn (Blueprint $table) => $table->dropConstrainedForeignId('security_device_id'));
        Schema::table('request_logs', function (Blueprint $table): void {
            $table->dropIndex('request_device_endpoint_time');
            $table->dropConstrainedForeignId('security_device_id');
            $table->dropColumn(['browser_family', 'os_family']);
        });
        Schema::dropIfExists('security_allowlist_entries');
        Schema::dropIfExists('security_blocks');
        Schema::dropIfExists('device_user_logins');
        Schema::dropIfExists('security_devices');
    }
};
