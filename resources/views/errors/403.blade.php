@extends('errors.layout')

@section('code', '403')
@section('tone', 'warning')
@section('title', 'Access Denied')
@section('message', 'You do not have the required role or permission to view or perform this action.')

@section('icon')
<svg width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
    <line x1="9" y1="9" x2="15" y2="15"></line>
    <line x1="15" y1="9" x2="9" y2="15"></line>
</svg>
@endsection
