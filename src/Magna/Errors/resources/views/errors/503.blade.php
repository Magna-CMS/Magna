@extends('magna-errors::_page', ['code' => '503', 'title' => 'Back in a moment', 'action' => 'retry'])

@section('message')
    The site is briefly unavailable, usually for maintenance or an update. Please try again in a few minutes.
@endsection
