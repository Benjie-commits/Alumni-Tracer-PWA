{{-- Forest / coffee switch. State comes from <html data-palette> via partials/theme.blade.php (aria-checked = coffee). --}}
<button type="button" role="switch" aria-checked="false" aria-label="Colour palette" title="Colour palette"
        class="pswitch {{ $cls ?? '' }}" data-palette-toggle onclick="sunatesTogglePalette()">
    <svg class="pi pi-leaf" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19c0-9 5-14 15-14 0 10-5 15-13 15-1 0-2 0-2-1zm2-1c3-5 6-8 10-10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <svg class="pi pi-bean" viewBox="0 0 24 24" aria-hidden="true"><ellipse cx="12" cy="12" rx="6.5" ry="9" transform="rotate(35 12 12)" fill="none" stroke="currentColor" stroke-width="2"/><path d="M8 18c4-2 4-8 8-12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
    <span class="pknob"></span>
</button>
