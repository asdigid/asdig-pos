<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Stock transfers · ASDIG POS</title>
    @vite(['resources/css/app.css'])
</head>
<body class="register-page">
    <main class="register-shell stock-count-workspace">
        <header class="register-card-heading">
            <h1>Stock transfers</h1>
            <a class="register-secondary" href="{{ route('register.index') }}">Back to register</a>
        </header>

        @include('register.stock-transfers-content')
    </main>
</body>
</html>
