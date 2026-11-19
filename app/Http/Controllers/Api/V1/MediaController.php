<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\StoreMediaRequest;
use App\Http\Resources\MediaFileResource;
use App\Models\MediaFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaController extends Controller
{
    public function store(StoreMediaRequest $request): MediaFileResource
    {
        $file = $request->file('file');
        $diskName = config('laporfasilitas.media_disk', 'local');
        $disk = Storage::disk($diskName);
        $key = $disk->putFile('report-uploads', $file);
        if (!is_string($key) || $key === '') {
            abort(500, 'File gagal disimpan.');
        }

        try {
            $media = MediaFile::create([
                'uploaded_by' => $request->user()->id,
                'storage_key' => $key,
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'file_size' => $file->getSize(),
                'checksum_sha256' => hash_file('sha256', $file->getRealPath()),
            ]);
        } catch (Throwable $exception) {
            $disk->delete($key);
            throw $exception;
        }

        return new MediaFileResource($media);
    }

    public function show(Request $request, MediaFile $media)
    {
        $user = $request->user();
        $isOwner = $user && $media->uploaded_by === $user->id;
        $isModerator = $user && ($user->hasRole('admin') || $user->hasRole('volunteer'));
        $isAttachedToReport = $media->reportImages()->exists();
        $isPublicReportImage = $media->reportImages()
            ->whereHas('report', fn ($query) => $query
                ->where('publication_status', 'published')
                ->whereNull('deleted_at'))
            ->exists();

        abort_unless($isOwner || ($isModerator && $isAttachedToReport) || $isPublicReportImage, 404);

        return Storage::disk(config('laporfasilitas.media_disk', 'local'))
            ->response($media->storage_key, null, [
                'Content-Type' => $media->mime_type,
                'Content-Disposition' => 'inline',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=300',
            ]);
    }
}
