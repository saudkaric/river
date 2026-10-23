@extends('layouts.app')

@section('title', 'Edit user')

@section('content')
    <h1>Edit user</h1>

    <form method="POST" action="{{ route('admin.users.update', ['id' => $user->id]) }}">
        @csrf
        @method('PUT')

        <p>
            <input name="name" value="{{ old('name', $user->name) }}">
            @if (error('name'))
                <br><small style="color:red">{{ error('name') }}</small>
            @endif
        </p>

        <p>
            <input name="email" value="{{ old('email', $user->email) }}">
            @if (error('email'))
                <br><small style="color:red">{{ error('email') }}</small>
            @endif
        </p>

        <button type="submit">Update</button>
        <a href="{{ route('admin.users.index') }}">Cancel</a>
    </form>
@endsection
