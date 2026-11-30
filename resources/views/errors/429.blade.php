@extends('errors.layout')

@section('code', '429')
@section('tone', 'warning')
@section('title', 'Too Many Requests')
@section('message', 'You have sent too many requests in a short period. Please wait a moment and try again.')
@section('show_reload', '1')

@section('icon')
<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
</svg>
@endsection
