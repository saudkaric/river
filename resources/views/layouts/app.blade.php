<!DOCTYPE html>
<html lang="bs">
<head>
    <meta charset="UTF-8">
    <title>@yield('title', config('app.name'))</title>
    <!-- Poco CSS Fluid viewport -->
    <link
      rel="stylesheet"
      href="https://cdn.jsdelivr.net/npm/@picocss/pico@2/css/pico.classless.min.css"
    >
</head>
<body>
    <main class="container">
        @include('partials.nav')


        @yield('content')

    </main>
</body>
</html>
