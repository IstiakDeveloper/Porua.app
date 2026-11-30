@extends('errors.layout')

@section('code', '401')
@section('tone', 'warning')
@section('title', 'Authentication Required')
@section('message', 'Your session is not authenticated. Please sign in to continue accessing this page.')

@section('icon')
<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
</svg>
@endsection
