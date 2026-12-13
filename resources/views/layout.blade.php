<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · ASDIG POS</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body>
    <main class="panel">
        <p class="brand">ASDIG POS</p>
        @yield('content')
    </main>
</body>
</html>
