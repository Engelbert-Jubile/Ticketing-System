<?php

use App\Services\SettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $legacy = 'TIC-{YYYY}-{####}';
        $current = 'TCK-{YYYY}{MM}{DD}-{####}';

        $updated = DB::table('app_settings')
            ->where('group', 'defaults')
            ->where('key', 'ticket_numbering_format')
            ->whereNull('updated_by')
            ->where('is_secret', false)
            ->whereIn('value', [$legacy, json_encode($legacy)])
            ->whereNotExists(function (Builder $audit) {
                $audit->selectRaw('1')
                    ->from('audit_logs')
                    ->where('group', 'defaults')
                    ->where('key', 'ticket_numbering_format')
                    ->where('action', 'update');
            })
            ->update([
                'value' => json_encode($current),
                'updated_at' => now(),
            ]);

        if ($updated > 0) {
            app(SettingsService::class)->clearCache('defaults');
        }
    }

    public function down(): void
    {
        // Keep the corrected default because new tickets may already use it.
    }
};
