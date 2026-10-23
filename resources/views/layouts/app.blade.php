<!DOCTYPE html>
<html lang="bs">
<head>
    <meta charset="UTF-8">
    <title>@yield('title', config('app.name'))</title>
</head>
<body>
    @include('partials.nav')

    <main>
        @yield('content')
    </main>
</body>
</html>
