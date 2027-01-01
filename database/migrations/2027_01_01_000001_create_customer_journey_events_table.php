<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_journey_events', function (Blueprint $table) {
            $table->id();
            $table->string('event', 32);
            $table->char('session_hash', 64);
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('utm_source', 80)->nullable();
            $table->string('utm_medium', 80)->nullable();
            $table->string('utm_campaign', 80)->nullable();
            $table->string('device', 12);
            $table->string('browser', 12);
            $table->timestamp('occurred_at');
            $table->char('event_key', 64)->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_journey_events');
    }
};
