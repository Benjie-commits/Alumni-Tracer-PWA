<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}SUN Alumni Admin</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('css/palette.css') }}">
    {{-- Country code picker for phone boxes. Not deferred: it must register with Alpine before Livewire starts it. --}}
    <script src="{{ asset('js/phone-input.js') }}" charset="utf-8"></script>
    @include('partials.theme')
    @livewireStyles
</head>
<body>
@php($user = auth()->user())
<header class="mobile-bar">
    <button type="button" id="menu-open" aria-label="Open menu" aria-controls="side" aria-expanded="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>
    <a class="brand" href="{{ route('admin.dashboard') }}">SUN Alumni</a>
</header>
<div class="shell">
    <div class="side-shade" id="side-shade"></div>
    <aside class="side" id="side">
        <button type="button" class="side-close" id="menu-close" aria-label="Close menu">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
        <a class="brand" href="{{ route('home') }}" title="Back to the landing page">SUN Alumni<small>Soroti University · Alumni system</small></a>
        <nav>
            <span class="group">Overview</span>
            <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>Dashboard</a>
            <a href="{{ route('admin.alumni.index') }}" @class(['active' => request()->routeIs('admin.alumni.*')])>Alumni directory</a>
            <a href="{{ route('admin.outcomes') }}" @class(['active' => request()->routeIs('admin.outcomes*')])>Graduate outcomes</a>
            <a href="{{ route('admin.surveys') }}" @class(['active' => request()->routeIs('admin.surveys*')])>Tracer surveys</a>
            @if ($user->canManageRecords())
                <span class="group">Records</span>
            <a href="{{ route('admin.verification') }}" @class(['active' => request()->routeIs('admin.verification')])>
                    Verification queue
                    <livewire:admin.nav-count kind="pending" />
                </a>
                <a href="{{ route('admin.verification-enquiries') }}" @class(['active' => request()->routeIs('admin.verification-enquiries')])>
                    Employer enquiries
                    <livewire:admin.nav-count kind="enquiries" />
                </a>
                <a href="{{ route('admin.notifications') }}" @class(['active' => request()->routeIs('admin.notifications')])>Messages</a>
                <a href="{{ route('admin.follow-up') }}" @class(['active' => request()->routeIs('admin.follow-up')])>Follow-up list</a>
                <span class="group">Engagement</span>
            <a href="{{ route('admin.jobs') }}" @class(['active' => request()->routeIs('admin.jobs')])>Jobs and internships</a>
                <a href="{{ route('admin.events') }}" @class(['active' => request()->routeIs('admin.events')])>Events</a>
                <a href="{{ route('admin.mentorship') }}" @class(['active' => request()->routeIs('admin.mentorship')])>Mentorship</a>
                <span class="group">Data</span>
            <a href="{{ route('admin.import') }}" @class(['active' => request()->routeIs('admin.import')])>Import from spreadsheet</a>
                <a href="{{ route('admin.erp') }}" @class(['active' => request()->routeIs('admin.erp')])>SorotiUniERP sync</a>
            @endif
            @if ($user->hasRole(\App\Enums\RoleSlug::IctAdmin))
                <span class="group">System</span>
            <a href="{{ route('admin.staff') }}" @class(['active' => request()->routeIs('admin.staff')])>Staff accounts</a>
                <a href="{{ route('admin.settings') }}" @class(['active' => request()->routeIs('admin.settings')])>Settings</a>
                <a href="{{ route('admin.activity') }}" @class(['active' => request()->routeIs('admin.activity')])>Activity log</a>
            @endif
        </nav>
        <div class="who">
            <span class="who-name">{{ $user->name }}</span>
            <span class="who-role">{{ $user->role?->name }}</span>
            <a href="{{ route('admin.password.edit') }}" class="who-link">Change my password</a>
            <button type="button" data-theme-toggle onclick="sunatesToggleTheme()">Light / dark</button>
            @include('partials.palette-switch')
            <form method="post" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit">Sign out</button>
            </form>
        </div>
    </aside>
    <main class="main" id="main">
        {{ $slot }}
    </main>
</div>
<script>
    // Small screens: the side menu slides in over the page. Closed, CSS hides it from the keyboard and
    // screen readers; open, the page behind it is inert so focus stays in the menu.
    (function () {
        var root = document.documentElement, main = document.getElementById('main');
        var open = document.getElementById('menu-open'), close = document.getElementById('menu-close');
        function set(on) {
            root.classList.toggle('menu-open', on);
            open.setAttribute('aria-expanded', on);
            main.inert = on;
            (on ? close : open).focus();
        }
        open.addEventListener('click', function () { set(true); });
        close.addEventListener('click', function () { set(false); });
        document.getElementById('side-shade').addEventListener('click', function () { set(false); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && root.classList.contains('menu-open')) set(false); });
        // Turning a tablet or widening the window brings the full layout back, so never leave the page inert.
        window.matchMedia('(min-width: 901px)').addEventListener('change', function (e) {
            if (e.matches && root.classList.contains('menu-open')) { root.classList.remove('menu-open'); open.setAttribute('aria-expanded', false); main.inert = false; }
        });
    })();
</script>
@livewireScripts
</body>
</html>
