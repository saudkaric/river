<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
</head>
<body style="font-family:Arial,sans-serif;background:#f3f4f6;margin:0;padding:24px">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;padding:24px">
        @yield('content')
    </div>
    <p style="text-align:center;color:#9ca3af;font-size:12px">{{ config('app.name') }}</p>
</body>
</html>
