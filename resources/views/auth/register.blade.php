@extends('layouts.app')

@section('title', 'Register')

@section('content')
    <h1>Register</h1>

    <form method="POST" action="/register">
        @csrf

        <p>
            <input name="name" value="{{ old('name') }}" placeholder="Name">
            @if (error('name'))
                <br><small style="color:red">{{ error('name') }}</small>
            @endif
        </p>

        <p>
            <input name="email" value="{{ old('email') }}" placeholder="Email">
            @if (error('email'))
                <br><small style="color:red">{{ error('email') }}</small>
            @endif
        </p>

        <p>
            <input type="password" name="password" placeholder="Password (min 8)">
            @if (error('password'))
                <br><small style="color:red">{{ error('password') }}</small>
            @endif
        </p>

        <p>
            <input type="password" name="password_confirmation" placeholder="Repeat password">
        </p>

        <button type="submit">Create account</button>
    </form>
@endsection
