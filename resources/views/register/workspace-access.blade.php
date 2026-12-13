<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>POS workspace</title>
    @vite(['resources/css/app.css'])
</head>
<body>
    <main class="panel">
        <h1>POS workspace</h1>
        <p>{{ auth()->user()->name }} · {{ auth()->user()->roleName() }}</p>
        @if ($module = auth()->user()->firstBackOfficeModule())
            <p><a href="{{ route($module) }}">Open back office</a></p>
        @endif
        @if (auth()->user()->hasModulePermission('stock-counts', 'view'))
            <p><a href="{{ route('register.stock-counts') }}">Stock counts</a></p>
        @endif
        @if (auth()->user()->hasModulePermission('stock-transfers', 'view'))
            <p><a href="{{ route('register.stock-transfers') }}">Stock transfers</a></p>
        @endif
        <form action="{{ route('logout') }}" method="post">@csrf<button>Sign out</button></form>
    </main>
</body>
</html>
