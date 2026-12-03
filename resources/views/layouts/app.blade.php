<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | MAXY Creative Growth</title>
    @vite('resources/js/workspace.js')
    @hasSection('page')
        @vite('resources/js/dashboard.js')
    @elseif (request()->routeIs('instagram.*'))
        @vite('resources/js/instagram.js')
    @endif
</head>
<body data-dashboard-page="@yield('page')">
    @include('partials.sidebar')
    <div class="workspace">
        @include('partials.navbar')
        <main class="workspace-content" id="main">
            @yield('content')
        </main>
        @include('partials.footer')
    </div>
</body>
</html>
