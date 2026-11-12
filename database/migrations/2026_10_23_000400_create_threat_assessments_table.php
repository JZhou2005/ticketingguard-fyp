<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('threat_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->char('session_hash', 64)->nullable()->index();
            $table->string('ip_address', 45)->index();
            $table->string('endpoint');
            $table->string('method', 10);
            $table->unsignedSmallInteger('score');
            $table->enum('risk_level', ['low', 'medium', 'high', 'critical'])->index();
            $table->enum('recommended_action', ['allow', 'monitor', 'throttle', 'challenge', 'block'])->index();
            $table->json('signals')->nullable();
            $table->timestamps();

            $table->index(['ip_address', 'created_at']);
            $table->index(['risk_level', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('threat_assessments');
    }
};
