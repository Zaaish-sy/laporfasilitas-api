@extends('admin.layout')

@section('title', $heading)

@section('content')
    <h1>{{ $heading }}</h1>

    @if ($reports->isEmpty())
        <div class="card muted">{{ $empty }}</div>
    @else
        <div class="card table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Foto</th>
                        <th>Laporan</th>
                        <th>Dibuat</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reports as $report)
                        @php($image = $report->images->first())
                        <tr>
                            <td>
                                @if ($image)
                                    <img class="thumb" loading="lazy" alt="" src="{{ route('admin.media.show', $image->media_file_id) }}">
                                @else
                                    <span class="thumb"></span>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('admin.reports.show', $report) }}">{{ $report->title }}</a>
                                <div class="muted">{{ $report->category?->name }}</div>
                            </td>
                            <td>{{ $report->created_at->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</td>
                            <td>
                                <span class="badge">{{ \App\Support\ReportStatusLabels::moderation($report->moderation_status) }}</span>
                                <span class="badge">{{ \App\Support\ReportStatusLabels::publication($report->publication_status) }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="pager">
            @if ($reports->previousPageUrl())
                <a href="{{ $reports->previousPageUrl() }}">&larr; Sebelumnya</a>
            @else
                <span></span>
            @endif
            @if ($reports->nextPageUrl())
                <a href="{{ $reports->nextPageUrl() }}">Berikutnya &rarr;</a>
            @endif
        </div>
    @endif
@endsection
