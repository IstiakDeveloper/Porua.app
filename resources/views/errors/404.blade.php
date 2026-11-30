@extends('errors.layout')

@section('code', '404')
@section('tone', '')
@section('title', 'Page Not Found')
@section('message', 'The page or record you are looking for could not be found. It may have been moved or deleted.')

@section('icon')
<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
    <circle cx="11" cy="11" r="8"></circle>
    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
</svg>
@endsection
