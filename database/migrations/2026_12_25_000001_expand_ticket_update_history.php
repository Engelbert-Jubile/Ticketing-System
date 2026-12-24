<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_confirmations', function (Blueprint $table) {
            $table->string('previous_status', 20)->nullable();
        });

        Schema::create('ticket_priority_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('previous_priority', 32)->nullable();
            $table->string('priority', 32);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_priority_changes');
        Schema::table('ticket_confirmations', function (Blueprint $table) {
            $table->dropColumn('previous_status');
        });
    }
};
