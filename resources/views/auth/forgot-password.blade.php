@extends('layouts.app')

@section('title', 'Forgot password')

@section('content')
    <h1>Forgot password</h1>

    @if (session('success'))
        <p style="color:green">{{ session('success') }}</p>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <p>
            <input name="email" value="{{ old('email') }}" placeholder="Email">
            @if (error('email'))
                <br><small style="color:red">{{ error('email') }}</small>
            @endif
        </p>

        <button type="submit">Send reset link</button>
    </form>
@endsection
