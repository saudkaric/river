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
                    <a href="{{ route('admin.users.edit', ['user' => $user]) }}">Edit</a>
                    <form method="POST" action="{{ route('admin.users.destroy', ['user' => $user]) }}" style="display:inline">
                        @csrf
                        @method('DELETE')
                        <button type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        @endforeach
    </table>
    {!! $users->links() !!}
    <p><small>Showing {{ $users->from() }}-{{ $users->to() }} of {{ $users->total() }}</small></p>
@endsection
