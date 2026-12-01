<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_feedback', function (Blueprint $table) {
            $table->boolean('hide_name')->default(false);
            $table->json('quick_tags')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ticket_feedback', function (Blueprint $table) {
            $table->dropColumn(['hide_name', 'quick_tags']);
        });
    }
};
