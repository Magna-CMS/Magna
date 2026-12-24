@extends('magna-errors::_page', ['code' => '419', 'title' => 'Page expired', 'action' => 'retry'])

@section('message')
    Your session timed out before the form was sent. Go back, refresh the page and try again.
@endsection
