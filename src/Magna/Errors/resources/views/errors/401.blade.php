@extends('magna-errors::_page', ['code' => '401', 'title' => 'Sign in required', 'action' => 'home'])

@section('message')
    You need to be signed in to view this page.
@endsection
