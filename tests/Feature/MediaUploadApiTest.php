<?php

namespace Tests\Feature;

use App\Models\MediaFile;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesReports;
use Tests\TestCase;

class MediaUploadApiTest extends TestCase
{
    use CreatesReports, DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        config(['laporfasilitas.media_disk' => 'local']);
    }

    public function test_valid_image_is_stored_and_recorded_without_exposing_the_storage_key(): void
    {
        $user = $this->createUserWithRole('user');

        $response = $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/media', ['file' => UploadedFile::fake()->image('foto.jpg')])
            ->assertCreated()
            ->assertJsonMissingPath('data.storage_key');

        $media = MediaFile::query()->findOrFail($response->json('data.media_file_id'));
        Storage::disk('local')->assertExists($media->storage_key);
    }

    public function test_stored_object_is_removed_when_the_metadata_insert_fails(): void
    {
        $user = $this->createUserWithRole('user');
        MediaFile::creating(fn () => throw new \RuntimeException('Simulated failure'));

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/media', ['file' => UploadedFile::fake()->image('foto.jpg')])
            ->assertStatus(500);

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('media_files', 0);
    }

    public function test_image_above_the_configured_limit_is_rejected_before_it_is_stored(): void
    {
        $user = $this->createUserWithRole('user');
        $tooLargeKb = config('laporfasilitas.media_max_kb') + 1;

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/media', ['file' => UploadedFile::fake()->image('besar.jpg')->size($tooLargeKb)])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
