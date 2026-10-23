@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <h1>Hello, {{ auth()->user()->name }}!</h1>
    <p>{{ auth()->user()->email }}</p>
@endsection
