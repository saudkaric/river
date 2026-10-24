@extends('emails.layout')

@section('content')
    <h1>Welcome, {{ $user->name }}!</h1>
    <p>Your account on {{ config('app.name') }} has been created.</p>
    <p><a href="{{ config('app.url') }}/login">Log in</a></p>
@endsection
