<?php

use App\Models\Ticket;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_confirmations', function (Blueprint $table): void {
            $table->string('status', 20)->default('confirmation');
            $table->text('note_html')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('ticket_deadline_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('previous_due_at')->nullable();
            $table->dateTime('due_at');
            $table->string('reason', 1000)->nullable();
            $table->timestamps();
        });

        if (Schema::hasTable('workflow_instance_histories')) {
            DB::table('workflow_instance_histories as history')
                ->join('workflow_instances as instance', 'instance.id', '=', 'history.workflow_instance_id')
                ->join('tickets', 'tickets.id', '=', 'instance.subject_id')
                ->where('instance.subject_type', Ticket::class)
                ->where('history.event', 'status_changed')
                ->whereIn('history.to_status', ['revision', 'revs'])
                ->select(['history.id', 'history.user_id', 'history.created_at', 'tickets.id as ticket_id'])
                ->chunkById(250, function ($rows): void {
                    DB::table('ticket_confirmations')->insert($rows->map(fn ($row) => [
                        'ticket_id' => $row->ticket_id,
                        'user_id' => $row->user_id,
                        'status' => 'revision',
                        'note' => '',
                        'created_at' => $row->created_at,
                        'updated_at' => $row->created_at,
                    ])->all());
                }, 'history.id', 'id');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_deadline_changes');
        DB::table('ticket_confirmations')->where('status', 'revision')->delete();
        Schema::table('ticket_confirmations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['status', 'note_html']);
        });
    }
};
