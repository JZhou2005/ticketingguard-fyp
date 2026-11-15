<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_recovery_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blacklisted_ip_id')->constrained('blacklisted_ips')->cascadeOnDelete();
            $table->string('ip_address', 45)->index();
            $table->string('contact_email');
            $table->string('message', 500)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['blacklisted_ip_id', 'resolved_at', 'reviewed_at'], 'recovery_review_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_recovery_requests');
    }
};
