<script setup>
/** A part of the profile that stays folded to one line, with its current state, until it is wanted. */
defineProps({
  title: { type: String, required: true },
  status: { type: String, default: '' },
  on: { type: Boolean, default: false },
})
</script>

<template>
  <details class="section">
    <summary>
      <span class="section-title">{{ title }}</span>
      <span v-if="status" class="section-status" :class="{ on }">{{ status }}</span>
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
    </summary>
    <div class="section-body"><slot /></div>
  </details>
</template>
