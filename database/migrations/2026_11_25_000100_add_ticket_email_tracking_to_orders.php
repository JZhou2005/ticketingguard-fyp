<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('ticket_email_status')->default('pending')->index();
            $table->unsignedSmallInteger('ticket_email_attempts')->default(0);
            $table->timestamp('ticket_email_queued_at')->nullable();
            $table->timestamp('ticket_email_sending_at')->nullable();
            $table->timestamp('ticket_email_sent_at')->nullable();
            $table->text('ticket_email_last_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'ticket_email_status',
                'ticket_email_attempts',
                'ticket_email_queued_at',
                'ticket_email_sending_at',
                'ticket_email_sent_at',
                'ticket_email_last_error',
            ]);
        });
    }
};
