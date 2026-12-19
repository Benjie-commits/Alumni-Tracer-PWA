{{-- Phone menu for the public pages. <details> opens and closes without JavaScript; the script only adds
     closing on Escape or a tap elsewhere. Pages choose the width it appears at (.site-menu is hidden by default). --}}
<style>
    .site-menu { display: none; position: relative; }
    .site-menu summary { display: grid; place-items: center; width: 44px; height: 44px; border-radius: 12px; cursor: pointer; list-style: none; }
    .site-menu summary::-webkit-details-marker { display: none; }
    .site-menu summary:focus-visible { outline: 3px solid var(--gold); outline-offset: 2px; }
    .site-menu svg { width: 24px; height: 24px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; }
    .site-menu .x, .site-menu[open] .lines { display: none; }
    .site-menu[open] .x { display: block; }
    .site-menu .sheet { position: absolute; right: 0; top: calc(100% + 10px); z-index: 30; width: min(280px, calc(100vw - 32px)); padding: 8px;
        background: var(--panel); color: var(--ink); border: 1px solid var(--line); border-radius: 16px; box-shadow: 0 12px 32px rgba(6, 24, 14, .24); }
    .site-menu .sheet a { display: flex; align-items: center; min-height: 48px; padding: 0 14px; border-radius: 10px; color: inherit; font-size: 16px; font-weight: 500; text-decoration: none; opacity: 1; }
    .site-menu .sheet a:hover, .site-menu .sheet a[aria-current] { background: color-mix(in srgb, var(--brand, var(--accent)) 12%, transparent); }
    .site-menu .tools { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 8px; padding: 12px 14px 6px; border-top: 1px solid var(--line); }
</style>
<details class="site-menu" data-site-menu>
    <summary aria-label="Menu">
        <svg class="lines" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        <svg class="x" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </summary>
    <div class="sheet">
        <a href="{{ route('alumni.public') }}" @if (request()->routeIs('alumni.public')) aria-current="page" @endif>Graduates</a>
        <a href="{{ route('verify.show') }}" @if (request()->routeIs('verify.*')) aria-current="page" @endif>Verify a graduate</a>
        <a href="/app/register">Create an account</a>
        @if ($tools ?? false)
            <div class="tools">
                <button type="button" class="pill-btn" data-theme-toggle onclick="sunatesToggleTheme()">Light / dark</button>
                @include('partials.palette-switch')
            </div>
        @endif
    </div>
</details>
<script>
    (function () {
        var menu = document.currentScript.previousElementSibling;
        document.addEventListener('click', function (e) { if (menu.open && !menu.contains(e.target)) menu.open = false; });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); }
        });
    })();
</script>
