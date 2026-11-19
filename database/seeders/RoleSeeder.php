<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['role_code' => 'user', 'description' => 'Masyarakat / pengguna aplikasi'],
            ['role_code' => 'volunteer', 'description' => 'Moderator atau kontributor komunitas'],
            ['role_code' => 'admin', 'description' => 'Administrator platform'],
        ];

        foreach ($rows as $row) {
            DB::table('roles')->updateOrInsert(
                ['role_code' => $row['role_code']],
                ['description' => $row['description']],
            );
        }
    }
}
