<?php

namespace Tests\Concerns;

use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Report;
use App\Models\ReportImage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Shared builders for feature tests. Requires the seeded roles and categories. */
trait CreatesReports
{
    /** @return array<string, string|null> */
    private function unpublishedState(): array
    {
        return [
            'moderation_status' => 'pending_review',
            'publication_status' => 'unpublished',
            'resolution_status' => 'not_started',
            'published_at' => null,
        ];
    }

    private function createUserWithRole(string $role): User
    {
        $user = User::create([
            'name' => 'Test ' . $role,
            'email' => Str::uuid() . '@example.test',
            'password_hash' => Hash::make('StrongPass123!'),
            'account_status' => 'active',
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('test-device', ['mobile'])->plainTextToken;
    }

    /**
     * Creates a report with one photo. Published by default; pass status overrides
     * (for example unpublishedState()) to create reports in other lifecycle states.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{Report, ReportImage, User}
     */
    private function createReportWithOwner(string $title, float $lat, float $lng, array $overrides = []): array
    {
        $owner = $this->createUserWithRole('user');
        $category = Category::query()->where('slug', 'jalan-berlubang')->firstOrFail();
        $media = MediaFile::create([
            'uploaded_by' => $owner->id,
            'storage_key' => 'test/' . Str::uuid() . '.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
        ]);

        [$report, $image] = DB::transaction(function () use ($owner, $category, $media, $title, $lat, $lng, $overrides) {
            $report = Report::create(array_merge([
                'user_id' => $owner->id,
                'category_id' => $category->id,
                'title' => $title,
                'description' => 'Deskripsi laporan untuk pengujian.',
                'latitude' => $lat,
                'longitude' => $lng,
                'moderation_status' => 'approved',
                'publication_status' => 'published',
                'resolution_status' => 'awaiting_action',
                'published_at' => now(),
            ], $overrides));

            $image = ReportImage::create([
                'report_id' => $report->id,
                'media_file_id' => $media->id,
                'display_order' => 0,
                'is_primary' => true,
            ]);

            return [$report, $image];
        });

        return [$report, $image, $owner];
    }
}
