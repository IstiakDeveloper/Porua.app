@extends('errors.layout')

@section('code', '500')
@section('tone', 'danger')
@section('title', 'Something Went Wrong')
@section('message', 'An unexpected server error occurred while processing your request. Please try again or contact your system administrator.')
@section('show_reload', '1')

@section('icon')
<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
    <circle cx="12" cy="12" r="10"></circle>
    <line x1="12" y1="8" x2="12" y2="12"></line>
    <line x1="12" y1="16" x2="12.01" y2="16"></line>
</svg>
@endsection
