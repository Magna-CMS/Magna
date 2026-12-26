@extends('magna-errors::_page', ['code' => '403', 'title' => 'Access denied', 'action' => 'home'])

@section('message')
    You don&rsquo;t have permission to view this page. If you think you should, ask the site administrator.
@endsection
