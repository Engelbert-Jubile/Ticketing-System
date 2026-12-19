<?php

use App\Services\SettingsService;
use App\Services\WorkItemDefaults;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tickets', 'legacy_ticket_no')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->string('legacy_ticket_no', 40)->nullable()->unique();
            });
        }

        DB::transaction(function () {
            $format = WorkItemDefaults::DEFAULT_TICKET_NUMBER_FORMAT;
            $legacyNumber = 'TIC-2026-0001';
            $ticket = DB::table('tickets')
                ->where('ticket_no', $legacyNumber)
                ->where('title', 'Testing TICKME #4')
                ->lockForUpdate()
                ->first(['id', 'created_at']);

            if (! $ticket) {
                return;
            }

            if (! $ticket->created_at) {
                throw new RuntimeException('Testing TICKME #4 has no creation date.');
            }

            $date = Carbon::parse($ticket->created_at, config('app.timezone'));
            $number = app(WorkItemDefaults::class)->allocateNumber('ticket', 'tickets', $format, $date);
            if ($number === null) {
                throw new RuntimeException('Could not allocate a number for Testing TICKME #4.');
            }

            DB::table('tickets')->where('id', $ticket->id)->update([
                'ticket_no' => $number,
                'legacy_ticket_no' => $legacyNumber,
            ]);

            DB::table('app_settings')
                ->where('group', 'defaults')
                ->where('key', 'ticket_numbering_format')
                ->where('is_secret', false)
                ->update(['value' => json_encode($format), 'updated_at' => now()]);
        }, 3);

        app(SettingsService::class)->clearCache('defaults');
    }

    public function down(): void
    {
        // Keep both references available once the new number has been issued.
    }
};
