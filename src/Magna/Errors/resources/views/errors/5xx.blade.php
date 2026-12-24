@extends('magna-errors::_page', ['code' => (string) (isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : '5xx'), 'title' => 'Something went wrong', 'action' => 'retry'])

@section('message')
    The server couldn&rsquo;t complete this request. Please try again in a little while.
@endsection
