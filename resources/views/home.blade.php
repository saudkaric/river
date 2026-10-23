@extends('layouts.app')

@section('title', 'Home')

@section('content')
    <h1>Hello, {{ $name }}!</h1>

    @if (count($items))
        <ul>
            @foreach ($items as $item)
                <li>{{ $item->name }}</li>
            @endforeach
        </ul>
    @else
        <p>No items.</p>
    @endif
@endsection
