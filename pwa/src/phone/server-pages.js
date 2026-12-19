/**
 * The alumni app's country code picker, for the server-rendered pages (staff console, public "Verify a graduate").
 * Built from the same country list and number rules as PhoneInput.vue, into backend/public/js/phone-input.js
 * by `npm run build` (vite.server-pages.config.js). Do not edit that file by hand.
 *
 * Two ways in:
 *  - Staff console (Livewire + Alpine): <x-phone-input wire:model="form.phone" id="..." />, see
 *    backend/resources/views/components/phone-input.blade.php.
 *  - Plain forms: <input type="tel" data-phone id="..." name="...">. Without this script it stays an ordinary
 *    box; with it, the box becomes hidden and carries the full number ("+256700123456") when the form is sent.
 */
import { COUNTRIES } from './countries.js'
import { COMMON, country, joinPhone, parsePhone, phoneProblem, typedInternational } from './number.js'

function el(tag, attrs = {}, children = []) {
  const node = document.createElement(tag)
  for (const [name, value] of Object.entries(attrs)) if (value != null) node.setAttribute(name, value)
  for (const child of children) node.append(child)
  return node
}

function group(label, list) {
  return el('optgroup', { label }, list.map((c) => {
    const option = el('option', { value: c.iso })
    option.textContent = `${c.name} (+${c.code})` // textContent: never parsed as HTML
    return option
  }))
}

/**
 * Draw the picker into `box`. onChange gets the full number ("" when empty).
 * Returns set(value), to show a number saved elsewhere.
 */
export function mountPicker(box, { id, autocomplete = 'off', onChange }) {
  let iso = 'UG'
  let number = ''
  let sent = null
  let timer

  const shown = el('span', { 'aria-hidden': 'true' })
  const arrow = document.createElementNS('http://www.w3.org/2000/svg', 'svg')
  arrow.setAttribute('viewBox', '0 0 12 12')
  const path = document.createElementNS('http://www.w3.org/2000/svg', 'path')
  path.setAttribute('d', 'M2.5 4.5L6 8l3.5-3.5')
  arrow.append(path)
  const shownText = document.createTextNode('')
  shown.append(shownText, arrow)

  const select = el('select', { 'aria-label': 'Country code' }, [
    group('Common', COMMON.map(country)),
    group('All other countries', COUNTRIES.filter((c) => !COMMON.includes(c.iso))),
  ])
  const input = el('input', { id, type: 'tel', inputmode: 'tel', maxlength: '24', autocomplete })
  const problem = el('small', { class: 'phone-problem', role: 'status', id: id ? `${id}-problem` : null })
  problem.hidden = true

  box.replaceChildren(el('div', { class: 'phone' }, [el('span', { class: 'phone-code' }, [shown, select]), input]), problem)

  function draw() {
    const c = country(iso)
    shownText.textContent = `${c.iso} +${c.code}`
    select.value = iso
    select.title = c.name
    input.value = number
    input.placeholder = iso === 'UG' ? '700 123 456' : 'Phone number'
  }

  function advise(text) {
    problem.textContent = text
    problem.hidden = !text
    if (text && id) input.setAttribute('aria-describedby', `${id}-problem`)
    else input.removeAttribute('aria-describedby')
  }

  function send() {
    sent = joinPhone(iso, number)
    onChange(sent)
  }

  select.addEventListener('change', () => {
    iso = select.value
    draw()
    send()
  })
  input.addEventListener('input', () => {
    const whole = typedInternational(input.value)
    if (whole) iso = whole.iso
    number = whole ? whole.number : input.value.replace(/[^\d\s+-]/g, '')
    draw()
    send()
  })
  // Advice waits until they have left the box, and a moment more: leaving is often a tap on Save, and text
  // appearing at that instant would move the button out from under the finger.
  input.addEventListener('focus', () => {
    clearTimeout(timer)
    advise('')
  })
  input.addEventListener('blur', () => {
    timer = setTimeout(() => advise(phoneProblem(iso, number)), 400)
  })

  function set(value) {
    if (value === sent) return // our own change coming back
    ;({ iso, number } = parsePhone(value))
    advise('')
    draw()
  }

  draw()
  return set
}

/** Plain forms: turn each <input data-phone> into the picker, keeping the original as the value sent. */
export function enhance(root = document) {
  for (const original of root.querySelectorAll('input[data-phone]:not([data-phone-ready])')) {
    original.setAttribute('data-phone-ready', '')
    const id = original.id
    original.removeAttribute('id') // the visible number box takes the id, so its <label for> still points at it
    original.type = 'hidden'
    const box = el('div', { class: 'phone-field' })
    original.after(box)
    const set = mountPicker(box, { id, autocomplete: original.getAttribute('autocomplete') || 'tel-national', onChange: (v) => (original.value = v) })
    set(original.value)
  }
}

// Staff console: an Alpine component, registered before Livewire starts Alpine.
document.addEventListener('alpine:init', () => {
  window.Alpine.data('phoneInput', ({ id, autocomplete }) => ({
    value: '',
    init() {
      const set = mountPicker(this.$refs.box, { id, autocomplete, onChange: (v) => (this.value = v) })
      set(this.value ?? '')
      this.$watch('value', (v) => set(v ?? ''))
    },
  }))
})

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => enhance())
else enhance()
