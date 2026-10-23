@extends('layouts.app')

@section('title', 'New user')

@section('content')
    <h1>New user</h1>

    <form method="POST" action="{{ route('admin.users.store') }}">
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

        <button type="submit">Save</button>
        <a href="{{ route('admin.users.index') }}">Cancel</a>
    </form>
@endsection
