<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->string('image_url')->nullable()->after('description');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('payment_method', 30)->nullable()->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('payment_method');
        });

        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn('image_url');
        });
    }
};
