<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->uuid('request_id')->nullable()->index();
            $table->string('source', 20)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->json('context')->nullable();
            $table->index(['group', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['request_id']);
            $table->dropIndex(['group', 'created_at']);
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropColumn(['request_id', 'source', 'http_status', 'context']);
        });
    }
};
