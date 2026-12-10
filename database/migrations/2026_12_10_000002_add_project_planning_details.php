<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_risk_analyses', function (Blueprint $table) {
            $table->foreignId('mitigation_owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('mitigation_due_date')->nullable();
        });

        Schema::table('project_deliverables', function (Blueprint $table) {
            $table->date('due_date')->nullable();
            $table->text('acceptance_criteria')->nullable();
            $table->foreignId('verifier_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_deliverables', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verifier_user_id');
            $table->dropColumn(['due_date', 'acceptance_criteria']);
        });

        Schema::table('project_risk_analyses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mitigation_owner_id');
            $table->dropColumn('mitigation_due_date');
        });
    }
};
