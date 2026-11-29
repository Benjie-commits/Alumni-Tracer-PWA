{{-- Light / dark switch for the staff console. Include in <head>: applies the saved choice before the
     first paint. With nothing saved, the console follows the computer's own setting. --}}
<style>
    /* Let the script above drive the reveal: both snapshots sit still, the new one grows over the old. */
    ::view-transition-old(root), ::view-transition-new(root) { animation: none; mix-blend-mode: normal; }
    ::view-transition-new(root) { z-index: 1; }

    /* The palette switch: a pill whose knob slides between a leaf (forest) and a coffee bean. */
    .pswitch { all: unset; box-sizing: border-box; position: relative; display: inline-block; flex: none; width: 58px; height: 30px;
        border-radius: 15px; cursor: pointer; background: #1f6b45; color: #e8f3ec; box-shadow: inset 0 1px 3px rgba(0,0,0,.35);
        transition: background .5s ease; vertical-align: middle; }
    .pswitch:focus-visible { outline: 2px solid #e2a557; outline-offset: 2px; }
    .pswitch[aria-checked="true"] { background: #5a3a28; color: #f6ecdc; }
    .pswitch .pi { position: absolute; top: 7px; width: 16px; height: 16px; opacity: .75; transition: opacity .4s, transform .5s; }
    .pswitch .pi-leaf { right: 8px; }
    .pswitch .pi-bean { left: 8px; }
    .pswitch .pknob { position: absolute; top: 3px; left: 3px; width: 24px; height: 24px; border-radius: 50%; background: #fffaf1;
        box-shadow: 0 1px 3px rgba(0,0,0,.4); transition: transform .5s cubic-bezier(.65,-.4,.3,1.4); }
    /* the knob covers the icon on its own side, so each icon only shows on the side it is not on */
    .pswitch[aria-checked="true"] .pknob { transform: translateX(28px); }
    .pswitch[aria-checked="true"] .pi-leaf, .pswitch:not([aria-checked="true"]) .pi-bean { opacity: 0; transform: rotate(-90deg) scale(.4); }
    .pswitch:active .pknob { width: 28px; }
    .pswitch[aria-checked="true"]:active .pknob { transform: translateX(24px); }
    @media (prefers-reduced-motion: reduce) { .pswitch, .pswitch .pi, .pswitch .pknob { transition: none; } }
</style>
<script>
    (function () {
        var KEY = 'sunates.theme', PKEY = 'sunates.palette';
        var root = document.documentElement;
        try {
            var saved = localStorage.getItem(KEY);
            if (saved === 'light' || saved === 'dark') root.dataset.theme = saved;
            if (localStorage.getItem(PKEY) === 'coffee') root.dataset.palette = 'coffee';
        } catch (e) {}

        function current() {
            var t = root.dataset.theme;
            if (t === 'light' || t === 'dark') return t;
            return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }

        function label() {
            document.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
                b.textContent = current() === 'dark' ? '☀ Light mode' : '☾ Dark mode';
            });
            document.querySelectorAll('[data-palette-toggle]').forEach(function (b) {
                var coffee = root.dataset.palette === 'coffee';
                b.setAttribute('aria-checked', coffee);
                b.title = 'Palette: ' + (coffee ? 'Coffee' : 'Forest');
            });
        }

        // The new colours ripple out from the button that was pressed, as a growing circle.
        // Browsers without view transitions (or visitors who prefer less motion) just switch.
        function ripple(change) {
            var e = window.event, reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (!document.startViewTransition || reduce) return change();
            var r = e && e.currentTarget && e.currentTarget.getBoundingClientRect ? e.currentTarget.getBoundingClientRect() : null;
            var x = r ? r.left + r.width / 2 : innerWidth / 2, y = r ? r.top + r.height / 2 : 0;
            var end = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
            document.startViewTransition(change).ready.then(function () {
                document.documentElement.animate(
                    { clipPath: ['circle(0px at ' + x + 'px ' + y + 'px)', 'circle(' + end + 'px at ' + x + 'px ' + y + 'px)'] },
                    { duration: 700, easing: 'cubic-bezier(.65,0,.25,1)', pseudoElement: '::view-transition-new(root)' }
                );
            }, function () {});
        }

        window.sunatesTogglePalette = function () {
            ripple(function () {
                var next = root.dataset.palette === 'coffee' ? 'green' : 'coffee';
                if (next === 'green') delete root.dataset.palette; else root.dataset.palette = 'coffee';
                try { localStorage.setItem(PKEY, next); } catch (e) {}
                label();
            });
        };

        window.sunatesToggleTheme = function () {
            ripple(function () {
                var next = current() === 'dark' ? 'light' : 'dark';
                root.dataset.theme = next;
                try { localStorage.setItem(KEY, next); } catch (e) {}
                label();
            });
        };

        document.addEventListener('DOMContentLoaded', label);
        // Livewire page navigation swaps the body; keep the button's label right.
        document.addEventListener('livewire:navigated', label);
    })();
</script>
