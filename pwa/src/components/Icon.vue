<script setup>
// One line-icon set for the whole site, drawn to match the menu icons in App.vue (24 grid, round 1.8 strokes,
// colour from the text around it). Emoji were used before, but every phone and computer draws them differently.
// The same shapes live in backend/resources/views/partials/icon.blade.php: change both together.
// Decorative only (hidden from screen readers): the text next to it carries the meaning.
defineProps({ name: { type: String, required: true } })
</script>

<template>
  <svg class="icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    <template v-if="name === 'cap'"><path d="M2 9l10-5 10 5-10 5z" /><path d="M6 11v5c0 1.5 3 3 6 3s6-1.5 6-3v-5M22 9v6" /></template>
    <path v-else-if="name === 'book'" d="M12 6.5C10 5 7 4.5 4 4.5v13c3 0 6 .5 8 2 2-1.5 5-2 8-2v-13c-3 0-6 .5-8 2zM12 6.5v13" />
    <template v-else-if="name === 'briefcase'"><rect x="3" y="8" width="18" height="12" rx="2" /><path d="M9 8V5h6v3M3 13h18" /></template>
    <path v-else-if="name === 'building'" d="M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18" />
    <template v-else-if="name === 'check'"><circle cx="12" cy="12" r="9" /><path d="M8 12.5l2.5 2.5L16 9.5" /></template>
    <path v-else-if="name === 'inbox'" d="M3 13l3-8h12l3 8v6H3zM3 13h5l1.5 2.5h5L16 13h5" />
  </svg>
</template>
