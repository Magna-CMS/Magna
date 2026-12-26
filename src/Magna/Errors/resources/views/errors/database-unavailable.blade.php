{{--
    Shown with a 503 while the database cannot be reached (see
    Magna\Errors\DatabaseUnavailableResponse). Every visitor sees it, so it
    names no host, user, driver or query, and it receives no variables at all.
--}}
@extends('magna-errors::_page', ['code' => '503', 'title' => 'Can\'t reach the database', 'action' => 'retry'])

@section('message')
    The site is running, but it can&rsquo;t connect to its database right now, so pages can&rsquo;t be loaded.
@endsection

@section('details')
    <p><strong>Visiting this site?</strong> This is usually temporary. Please try again in a minute or two.</p>
    <p><strong>Running this site?</strong> The most common causes are:</p>
    <ul>
        <li>the database service has stopped or is still starting up after a restart;</li>
        <li>the database password or user was changed and the site&rsquo;s settings weren&rsquo;t updated;</li>
        <li>the database server is overloaded or out of disk space.</li>
    </ul>
    <p>Check that the database service is running, then reload this page. The full error has been written to the site&rsquo;s log.</p>
@endsection
