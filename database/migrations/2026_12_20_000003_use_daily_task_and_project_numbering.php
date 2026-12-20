<?php

use App\Services\SettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            foreach (['task' => 'TSK', 'project' => 'PRJ'] as $type => $prefix) {
                $old = [$prefix.'{YYYY}{####}', $prefix.'-{YYYY}-{####}'];
                DB::table('app_settings')
                    ->where('group', 'defaults')
                    ->where('key', $type.'_numbering_format')
                    ->where('is_secret', false)
                    ->whereIn('value', [...$old, ...array_map(json_encode(...), $old)])
                    ->update([
                        'value' => json_encode($prefix.'-{YYYY}{MM}{DD}-{####}'),
                        'updated_at' => now(),
                    ]);
            }
        });

        app(SettingsService::class)->clearCache('defaults');
    }

    public function down(): void
    {
        // Keep the daily format for numbering records created after this migration.
    }
};
