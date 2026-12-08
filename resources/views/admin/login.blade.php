@extends('admin.layout')

@section('title', 'Masuk')

@section('content')
    <div class="card login">
        <h1>Masuk ke dashboard</h1>
        <p class="muted">Khusus admin dan volunteer LaporFasilitas.</p>

        <form method="post" action="{{ route('admin.login.store') }}">
            @csrf

            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            @error('email')
                <p class="field-error">{{ $message }}</p>
            @enderror

            <label for="password">Password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password">
            @error('password')
                <p class="field-error">{{ $message }}</p>
            @enderror

            <div class="actions">
                <button type="submit" class="btn">Masuk</button>
            </div>
        </form>
    </div>
@endsection
