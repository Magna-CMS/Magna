@extends('magna-errors::_page', ['code' => (string) (isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : '4xx'), 'title' => 'That request didn\'t work', 'action' => 'home'])

@section('message')
    The request couldn&rsquo;t be completed. Check the address, or head back to the home page.
@endsection
