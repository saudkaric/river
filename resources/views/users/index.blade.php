@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <h1>Users</h1>

    @if (session('success'))
        <p style="color:green">{{ session('success') }}</p>
    @endif

    <a href="{{ route('admin.users.create') }}">New user</a>

    <table>
        @foreach ($users as $user)
            <tr>
                <td>{{ $user->name }}</td>
                <td>{{ $user->email }}</td>
                <td>
                    <a href="{{ route('admin.users.edit', ['id' => $user->id]) }}">Edit</a>
                    <form method="POST" action="{{ route('admin.users.destroy', ['id' => $user->id]) }}" style="display:inline">
                        @csrf
                        @method('DELETE')
                        <button type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        @endforeach
    </table>
@endsection
