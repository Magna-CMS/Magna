@extends('magna-errors::_page', ['code' => '404', 'title' => 'Page not found', 'action' => 'home'])

@section('message')
    The page you&rsquo;re looking for doesn&rsquo;t exist, or it has moved. Check the address, or head back to the home page.
@endsection
