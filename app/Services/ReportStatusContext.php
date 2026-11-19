<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ReportStatusContext
{
    /**
     * Set transaction-local context consumed by PostgreSQL status-history triggers.
     * Must be called INSIDE the same DB transaction as the report update.
     */
    public function set(?string $actorId, string $reason): void
    {
        DB::select("select set_config('laporfasilitas.actor_id', ?, true)", [$actorId ?? '']);
        DB::select("select set_config('laporfasilitas.change_reason', ?, true)", [$reason]);
    }
}
