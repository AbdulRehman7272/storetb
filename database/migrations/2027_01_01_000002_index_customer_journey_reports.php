<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_journey_events', function (Blueprint $table) {
            $table->index(['occurred_at', 'session_hash'], 'journey_period_sessions');
            $table->index(['session_hash', 'occurred_at', 'id'], 'journey_session_timeline');
            $table->index(['session_hash', 'event'], 'journey_session_events');
        });
    }

    public function down(): void
    {
        Schema::table('customer_journey_events', function (Blueprint $table) {
            $table->dropIndex('journey_period_sessions');
            $table->dropIndex('journey_session_timeline');
            $table->dropIndex('journey_session_events');
        });
    }
};
