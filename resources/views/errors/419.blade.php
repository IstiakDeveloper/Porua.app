@extends('errors.layout')

@section('code', '419')
@section('tone', 'warning')
@section('title', 'Session Expired')
@section('message', 'Your security token expired due to inactivity. Please refresh the page and submit again.')
@section('show_reload', '1')

@section('icon')
<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
    <circle cx="12" cy="12" r="10"></circle>
    <polyline points="12 6 12 12 16 14"></polyline>
</svg>
@endsection
