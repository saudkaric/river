@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <h1>Users</h1>

    @if (session('success'))
        <p style="color:green">{{ session('success') }}</p>
    @endif

    <a href="/demo/users/create">New user</a>

    <table>
        @foreach ($users as $user)
            <tr>
                <td>{{ $user->name }}</td>
                <td>{{ $user->email }}</td>
                <td>
                    <a href="/demo/users/{{ $user->id }}/edit">Edit</a>
                    <form method="POST" action="/demo/users/{{ $user->id }}" style="display:inline">
                        @csrf
                        @method('DELETE')
                        <button type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        @endforeach
    </table>
@endsection
