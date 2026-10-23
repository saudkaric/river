<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $status }} {{ $message }}</title>
    <style>
        body { font-family: system-ui, sans-serif; display: grid; place-items: center; height: 100vh; margin: 0; color: #374151; }
        h1 { font-size: 4rem; margin: 0; }
    </style>
</head>
<body>
    <div style="text-align:center">
        <h1>{{ $status }}</h1>
        <p>{{ $message }}</p>
        <a href="/">Home</a>
    </div>
</body>
</html>
