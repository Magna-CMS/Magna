@extends('magna-errors::_page', ['code' => '402', 'title' => 'Payment required', 'action' => 'home'])

@section('message')
    Access to this page needs an active plan or payment.
@endsection
