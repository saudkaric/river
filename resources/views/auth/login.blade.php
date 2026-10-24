@extends('layouts.app')

@section('title', 'Login')

@section('content')
    <h1>Login</h1>

    @if (session('success'))
        <p style="color:green">{{ session('success') }}</p>
    @endif

    <form method="POST" action="/login">
        @csrf

        <p>
            <input name="email" value="{{ old('email') }}" placeholder="Email">
            @if (error('email'))
                <br><small style="color:red">{{ error('email') }}</small>
            @endif
        </p>

        <p>
            <input type="password" name="password" placeholder="Password">
            @if (error('password'))
                <br><small style="color:red">{{ error('password') }}</small>
            @endif
        </p>

        <button type="submit">Login</button>

        <p><a href="{{ route('password.request') }}">Forgot your password?</a></p>
    </form>
@endsection
