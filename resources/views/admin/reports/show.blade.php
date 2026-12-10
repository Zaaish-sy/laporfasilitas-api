@extends('admin.layout')

@section('title', $report->title)

@section('content')
    <p><a href="{{ $report->moderation_status === 'pending_review' ? route('admin.queue') : ($report->publication_status === 'hidden' ? route('admin.hidden') : route('admin.published')) }}">&larr; Kembali ke daftar</a></p>

    <h1>{{ $report->title }}</h1>

    <div>
        <span class="badge">Moderasi: {{ \App\Support\ReportStatusLabels::moderation($report->moderation_status) }}</span>
        <span class="badge">Publikasi: {{ \App\Support\ReportStatusLabels::publication($report->publication_status) }}</span>
        <span class="badge">Penyelesaian: {{ \App\Support\ReportStatusLabels::resolution($report->resolution_status) }}</span>
        <span class="badge">Versi {{ $report->version }}</span>
    </div>

    <div class="card">
        <h2>Foto</h2>
        @if ($report->images->isEmpty())
            <p class="muted">Tidak ada foto.</p>
        @else
            <div class="photos">
                @foreach ($report->images as $image)
                    <a href="{{ route('admin.media.show', $image->media_file_id) }}" target="_blank" rel="noopener">
                        <img loading="lazy" alt="Foto laporan {{ $loop->iteration }}" src="{{ route('admin.media.show', $image->media_file_id) }}">
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card">
        <h2>Isi laporan</h2>
        <p>{!! nl2br(e($report->description)) !!}</p>
        <dl>
            <dt>Kategori</dt>
            <dd>{{ $report->category?->name }}</dd>
            <dt>Pelapor</dt>
            <dd>{{ $report->owner?->name }}</dd>
            <dt>Dibuat</dt>
            <dd>{{ $report->created_at->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</dd>
            <dt>Alamat</dt>
            <dd>{{ $report->address ?: '-' }}</dd>
            <dt>Koordinat</dt>
            <dd>
                {{ $report->latitude }}, {{ $report->longitude }}
                (<a href="https://www.openstreetmap.org/?mlat={{ $report->latitude }}&amp;mlon={{ $report->longitude }}#map=17/{{ $report->latitude }}/{{ $report->longitude }}" target="_blank" rel="noopener noreferrer">lihat di OpenStreetMap</a>)
            </dd>
        </dl>
    </div>

    @if ($report->moderationReviews->isNotEmpty())
        <div class="card">
            <h2>Riwayat keputusan</h2>
            <ul class="history">
                @foreach ($report->moderationReviews as $review)
                    <li>
                        <strong>{{ \App\Support\ReportStatusLabels::decision($review->decision) }}</strong>
                        oleh {{ $review->reviewer?->name }}
                        <span class="muted">· {{ \Illuminate\Support\Carbon::parse($review->created_at)->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</span>
                        @if ($review->notes)
                            <div>{!! nl2br(e($review->notes)) !!}</div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <h2>Keputusan</h2>
        @if (count($decisions) === 0)
            <p class="muted">Tidak ada keputusan yang bisa diambil untuk laporan dengan status ini.</p>
        @else
            <form method="post" action="{{ route('admin.reports.moderation', $report) }}">
                @csrf
                <input type="hidden" name="expected_version" value="{{ $report->version }}">

                <label for="notes">Catatan</label>
                <textarea id="notes" name="notes" rows="4" maxlength="2000">{{ old('notes') }}</textarea>
                <p class="muted">Wajib untuk Tolak dan Minta revisi. Untuk dua keputusan itu, catatan inilah yang dibaca pelapor sebagai alasan.</p>
                @error('notes')
                    <p class="field-error">{{ $message }}</p>
                @enderror
                @error('decision')
                    <p class="field-error">{{ $message }}</p>
                @enderror
                @error('expected_version')
                    <p class="field-error">{{ $message }}</p>
                @enderror

                <div class="actions">
                    @foreach ($decisions as $decision)
                        <button
                            type="submit"
                            name="decision"
                            value="{{ $decision['value'] }}"
                            @class(['btn', 'secondary' => ! in_array($decision['value'], ['approve', 'recommend_approve'], true), 'danger' => in_array($decision['value'], ['reject', 'hide'], true)])
                            @if (in_array($decision['value'], ['reject', 'hide', 'unhide'], true))
                                onclick="return confirm('Lanjutkan keputusan ini?')"
                            @endif
                        >{{ $decision['label'] }}</button>
                    @endforeach
                </div>
            </form>
        @endif
    </div>
@endsection
