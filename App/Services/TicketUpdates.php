<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use App\Support\UnitVisibility;
use Generator;
use Illuminate\Http\StreamedEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

final class TicketUpdates
{
    private const SIGNAL_KEY = 'tickets:updates:signal';

    public static function afterCommit(Ticket $ticket): void
    {
        $ticket->getConnection()->afterCommit(static function (): void {
            $publish = static function (): void {
                try {
                    Cache::store(config('cache.ticket_updates_store', 'file'))->forever(self::SIGNAL_KEY, (string) Str::uuid());
                } catch (\Throwable $exception) {
                    report($exception);
                }
            };

            if (app()->bound('request') && request()->route() !== null) {
                // In-app notifications are written before the response is sent.
                defer($publish, name: self::SIGNAL_KEY, always: true);
            } else {
                $publish();
            }
        });
    }

    public function version(User $viewer): string
    {
        $visible = UnitVisibility::scopeTickets(Ticket::withTrashed(), $viewer);
        $tickets = (clone $visible)->toBase()
            ->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at, MAX(deleted_at) as deleted_at')
            ->first();
        $history = DB::table('ticket_confirmations')
            ->whereIn('ticket_id', $visible->select('tickets.id')->toBase())
            ->selectRaw('COUNT(*) as total, MAX(id) as latest_id')
            ->first();

        return hash('xxh128', serialize([$tickets, $history]));
    }

    /** @return Generator<int, StreamedEvent> */
    public function events(User $viewer): Generator
    {
        $cache = Cache::store(config('cache.ticket_updates_store', 'file'));
        $signal = $cache->get(self::SIGNAL_KEY);
        $version = $this->version($viewer);
        $started = hrtime(true);
        $nextHeartbeat = $started + 5_000_000_000;

        yield new StreamedEvent('update', $version);

        // Bound each connection so the next request checks session and workspace access again.
        while (! connection_aborted() && ($now = hrtime(true)) - $started < 20_000_000_000) {
            $currentSignal = $cache->get(self::SIGNAL_KEY);
            if ($currentSignal !== $signal) {
                $signal = $currentSignal;
                $currentVersion = $this->version($viewer);
                if ($currentVersion !== $version) {
                    $version = $currentVersion;
                    yield new StreamedEvent('update', $version);
                }
            }

            if ($now >= $nextHeartbeat) {
                $nextHeartbeat = $now + 5_000_000_000;
                yield new StreamedEvent('heartbeat', 'ok');
            }

            usleep(200_000);
        }
    }
}
