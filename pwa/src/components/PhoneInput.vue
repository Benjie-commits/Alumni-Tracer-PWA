<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { COUNTRIES } from '../phone/countries.js'
import { COMMON, country, joinPhone, parsePhone, phoneProblem, typedInternational } from '../phone/number.js'

/**
 * Country code list plus the number. v-model is always the full number ("+256700123456"), or "".
 * The list is the phone's own picker, with the short "UG +256" drawn over it when closed.
 */
const props = defineProps({
  id: { type: String, required: true },
  autocomplete: { type: String, default: 'tel-national' },
})
const model = defineModel({ type: String, default: '' })

const common = COMMON.map(country)
const others = COUNTRIES.filter((c) => !COMMON.includes(c.iso))

const iso = ref('UG')
const number = ref('')
const left = ref(false) // say nothing about the length until they have finished typing

// Leaving the box is often a tap on Save. Advice appearing at that instant would push the button out
// from under the finger and the tap would be lost, so it waits a moment.
let timer
function focused() {
  clearTimeout(timer)
  left.value = false
}
function blurred() {
  timer = setTimeout(() => (left.value = true), 400)
}
onBeforeUnmount(() => clearTimeout(timer))

let sent = null
watch(model, (value) => {
  if (value === sent) return // our own change coming back
  ;({ iso: iso.value, number: number.value } = parsePhone(value))
  left.value = false
}, { immediate: true })

function send() {
  sent = joinPhone(iso.value, number.value)
  model.value = sent
}

function typed(event) {
  const text = event.target.value
  const whole = typedInternational(text)
  if (whole) iso.value = whole.iso
  number.value = whole ? whole.number : text.replace(/[^\d\s+-]/g, '')
  event.target.value = number.value
  send()
}

const selected = computed(() => country(iso.value))
const problem = computed(() => (left.value ? phoneProblem(iso.value, number.value) : ''))
</script>

<template>
  <div>
    <div class="phone">
      <span class="phone-code">
        <span aria-hidden="true">{{ selected.iso }} +{{ selected.code }}
          <svg viewBox="0 0 12 12"><path d="M2.5 4.5L6 8l3.5-3.5" /></svg>
        </span>
        <select v-model="iso" aria-label="Country code" :title="selected.name" @change="send">
          <optgroup label="Common">
            <option v-for="c in common" :key="c.iso" :value="c.iso">{{ c.name }} (+{{ c.code }})</option>
          </optgroup>
          <optgroup label="All other countries">
            <option v-for="c in others" :key="c.iso" :value="c.iso">{{ c.name }} (+{{ c.code }})</option>
          </optgroup>
        </select>
      </span>
      <input
        :id="props.id" type="tel" inputmode="tel" maxlength="24" :autocomplete="autocomplete" :value="number"
        :placeholder="iso === 'UG' ? '700 123 456' : 'Phone number'" :aria-describedby="problem ? `${props.id}-problem` : null"
        @input="typed" @focus="focused" @blur="blurred"
      />
    </div>
    <small v-if="problem" :id="`${props.id}-problem`" class="phone-problem" role="status">{{ problem }}</small>
  </div>
</template>
