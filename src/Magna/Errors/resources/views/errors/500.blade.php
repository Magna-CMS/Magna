@extends('magna-errors::_page', ['code' => '500', 'title' => 'Something went wrong', 'action' => 'retry'])

@section('message')
    An unexpected error stopped this page from loading. It has been logged &mdash; please try again in a little while.
@endsection
