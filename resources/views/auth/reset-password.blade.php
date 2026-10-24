@extends('layouts.app')

@section('title', 'Reset password')

@section('content')
    <h1>Reset password</h1>

    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <p>
            <input name="email" value="{{ old('email', $email) }}" placeholder="Email">
            @if (error('email'))
                <br><small style="color:red">{{ error('email') }}</small>
            @endif
        </p>

        <p>
            <input type="password" name="password" placeholder="New password (min 8)">
            @if (error('password'))
                <br><small style="color:red">{{ error('password') }}</small>
            @endif
        </p>

        <p>
            <input type="password" name="password_confirmation" placeholder="Repeat new password">
        </p>

        <button type="submit">Reset password</button>
    </form>
@endsection
