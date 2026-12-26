@extends('magna-errors::_page', ['code' => '429', 'title' => 'Too many requests', 'action' => 'retry'])

@section('message')
    You&rsquo;ve made a lot of requests in a short time. Wait a moment, then try again.
@endsection
