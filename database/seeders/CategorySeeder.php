<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Jalan berlubang',
                'slug' => 'jalan-berlubang',
                'description' => 'Kerusakan permukaan jalan berupa lubang.',
            ],
            [
                'name' => 'Drainase tersumbat',
                'slug' => 'drainase-tersumbat',
                'description' => 'Saluran drainase yang tersumbat atau tidak berfungsi.',
            ],
            [
                'name' => 'Fasilitas umum rusak',
                'slug' => 'fasilitas-umum-rusak',
                'description' => 'Kerusakan fasilitas publik seperti bangku taman atau tempat sampah.',
            ],
        ];

        foreach ($categories as $category) {
            DB::table('categories')->updateOrInsert(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'description' => $category['description'],
                    'ai_class_code' => null,
                    'ai_supported' => false,
                    'is_active' => true,
                ],
            );
        }
    }
}
