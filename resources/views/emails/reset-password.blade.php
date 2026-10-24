@extends('emails.layout')

@section('content')
    <h1>Hello, {{ $user->name }}</h1>
    <p>We received a request to reset your password.</p>
    <p><a href="{{ $url }}">Reset password</a></p>
    <p>This link expires in {{ $minutes }} minutes. If you did not request it, ignore this email.</p>
@endsection
