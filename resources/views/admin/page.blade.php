<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · ASDIG POS</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
@php
    $adminUser = auth()->user();
    $canOpen = fn (string $route) => \App\Auth\RolePermissions::adminRoute($adminUser, $route);
    $adminHome = $adminUser->is_admin ? url('/admin').'/' : route($adminUser->firstBackOfficeModule() ?? 'register.index');
    $appearance = App\Operations\StoreSettings::get('store-config');
@endphp
<body class="admin" data-pos-theme="{{ $appearance['admin_theme'] }}" data-pos-appearance="{{ $appearance['admin_appearance'] }}">
    <a class="admin-skip" href="#admin-content">Skip to content</a>
    <div class="admin-sidebar-backdrop" data-admin-sidebar-dismiss aria-hidden="true"></div>
    <aside class="admin-sidebar" id="admin-sidebar">
        <a class="admin-brand" href="{{ $adminHome }}">
            <span class="admin-brand-mark" aria-hidden="true">A</span>
            <span>ASDIG POS</span>
        </a>

        <button class="admin-sidebar-close" type="button" data-admin-sidebar-dismiss aria-label="Close admin sidebar">×</button>

        <nav class="admin-nav" aria-label="Administration">
            @foreach (config('pos.admin_sidebar') as $slug => $entry)
                @if (is_array($entry))
                    @php
                        $pages = $entry['pages'] ?? collect(config("pos.admin_menu.$slug.children"))
                            ->mapWithKeys(fn ($label, $page) => ["$slug.$page" => $label])->all();
                        $pages = array_filter($pages, $canOpen, ARRAY_FILTER_USE_KEY);
                        $activePage = collect(array_keys($pages))->sortByDesc(fn ($page) => strlen($page))
                            ->first(fn ($page) => Route::is("admin.$page", "admin.$page.*"));
                        $groupActive = $activePage !== null;
                    @endphp
                    @continue($pages === [])
                    <details data-admin-section="{{ $slug }}" @if ($groupActive) open @endif>
                        <summary @class(['admin-nav-link', 'is-expanded-section' => $groupActive])>
                            <x-admin-icon :name="$entry['icon']" />
                            <span>{{ $entry['label'] }}</span>
                        </summary>
                        <ul class="admin-submenu">
                            @foreach ($pages as $page => $label)
                                <li>
                                    <a class="admin-nav-link" href="{{ route("admin.$page") }}"
                                        @if ($page === 'reports.directory') data-full-page @endif
                                        @if ($page === $activePage) aria-current="page" @endif>
                                        <x-admin-icon :name="Str::afterLast($page, '.')" />
                                        <span>{{ $label }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @else
                    @continue(! $canOpen($entry))
                    <a class="admin-nav-link" href="{{ $entry === 'dashboard' ? url('/admin').'/' : route("admin.$entry") }}"
                        @if (Route::is("admin.$entry", "admin.$entry.*")) aria-current="page" @endif>
                        <x-admin-icon :name="$entry" />
                        <span>{{ config("pos.admin_menu.$entry") }}</span>
                    </a>
                @endif
            @endforeach
        </nav>

    </aside>

    <div class="admin-workspace">
        <header class="admin-topbar">
            <button class="admin-menu-toggle" type="button" aria-controls="admin-sidebar" aria-expanded="false"
                data-admin-menu-toggle aria-label="Toggle admin sidebar" hidden>
                <x-admin-icon name="menu" />
            </button>

            <nav class="admin-breadcrumb" aria-label="Breadcrumb">
                <a href="{{ $adminHome }}" aria-label="Admin home">
                    <x-admin-icon name="home" />
                </a>
                <span class="admin-breadcrumb-separator" aria-hidden="true">/</span>
                <span>Administration</span>
                @isset($sectionTitle)
                    <span class="admin-breadcrumb-separator" aria-hidden="true">/</span>
                    <span>{{ $sectionTitle }}</span>
                @endisset
                <span class="admin-breadcrumb-separator" aria-hidden="true">/</span>
                <span aria-current="page">{{ $title }}</span>
            </nav>

            @include('admin.header-actions')
        </header>

        <p class="admin-navigation-error" data-admin-navigation-error data-feedback-tone="error" role="alert" hidden></p>

        <main class="admin-content" id="admin-content" tabindex="-1">
            <h1>{{ $title }}</h1>
            <p class="admin-page-description">{{ $description }}</p>
            @yield('workspace')
        </main>
    </div>
    <div class="admin-loader" data-admin-loader role="status" hidden>
        <span class="admin-loader-spinner" aria-hidden="true"></span>
        <span>Loading content</span>
    </div>
</body>
</html>
