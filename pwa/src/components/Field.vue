<script setup>
defineProps({
  label: { type: String, required: true },
  error: { type: String, default: '' },
  hint: { type: String, default: '' },
  /** Set when the slot holds more than one control: the label then names this one instead of wrapping them all. */
  inputId: { type: String, default: '' },
})
</script>

<template>
  <component :is="inputId ? 'div' : 'label'" class="field" :class="{ invalid: error }">
    <label v-if="inputId" class="label" :for="inputId">{{ label }}</label>
    <span v-else class="label">{{ label }}</span>
    <slot />
    <small v-if="error" class="error" role="alert">{{ error }}</small>
    <small v-else-if="hint" class="hint">{{ hint }}</small>
  </component>
</template>
