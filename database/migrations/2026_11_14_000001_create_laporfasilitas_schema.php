<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The source DDL contains PostgreSQL functions and triggers. Run it as one
     * PostgreSQL migration and keep it in a transaction for all-or-nothing DDL.
     */
    public function up(): void
    {
        $path = database_path('sql/laporfasilitas_schema.sql');
        $sql = file_get_contents($path);

        if ($sql === false) {
            throw new RuntimeException("Cannot read schema SQL: {$path}");
        }

        DB::transaction(function () use ($sql): void {
            DB::unprepared($sql);
        });
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS laporfasilitas CASCADE');
    }
};
