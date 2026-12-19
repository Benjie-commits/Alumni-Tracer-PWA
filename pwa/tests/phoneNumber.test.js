import { test } from 'node:test'
import assert from 'node:assert/strict'
import { COUNTRIES, MAIN_COUNTRY } from '../src/phone/countries.js'
import { COMMON, country, formatPhone, joinPhone, parsePhone, phoneProblem, typedInternational } from '../src/phone/number.js'

test('a Ugandan number is saved the same way however it is typed', () => {
  for (const typed of ['0700 123 456', '700123456', '0700-123-456', '256700123456', '+256 700 123 456']) {
    assert.equal(joinPhone('UG', typed), '+256700123456', typed)
  }
})

test('an empty box, or only a leading zero, saves nothing', () => {
  assert.equal(joinPhone('UG', ''), '')
  assert.equal(joinPhone('UG', '0'), '')
  assert.equal(joinPhone('GB', '  '), '')
})

test('the leading zero is dropped only where the country drops it', () => {
  assert.equal(joinPhone('GB', '07400 123456'), '+447400123456')
  assert.equal(joinPhone('IT', '06 1234 5678'), '+390612345678') // Italy keeps it
  assert.equal(joinPhone('US', '1 202 555 0123'), '+12025550123')
  assert.equal(joinPhone('RU', '8 912 345 67 89'), '+79123456789')
})

test('older saved numbers open with the right country', () => {
  assert.deepEqual(parsePhone('0700 123 456'), { iso: 'UG', number: '700123456' })
  assert.deepEqual(parsePhone('256700123456'), { iso: 'UG', number: '700123456' })
  assert.deepEqual(parsePhone('+254 712 345678'), { iso: 'KE', number: '712345678' })
  assert.deepEqual(parsePhone('00447400123456'), { iso: 'GB', number: '7400123456' })
  assert.deepEqual(parsePhone('971501234567'), { iso: 'AE', number: '501234567' })
  assert.deepEqual(parsePhone(null), { iso: 'UG', number: '' })
})

test('a full number pasted into the box moves the country', () => {
  assert.deepEqual(typedInternational('+44 7400 123456'), { iso: 'GB', number: '7400123456' })
  assert.deepEqual(typedInternational('00254712345678'), { iso: 'KE', number: '712345678' })
  assert.equal(typedInternational('0700123456'), null)
  assert.equal(typedInternational('+'), null)
})

test('wrong lengths are explained, and right ones are not', () => {
  assert.equal(phoneProblem('UG', '0700123456'), '')
  assert.equal(phoneProblem('UG', ''), '')
  assert.match(phoneProblem('UG', '070012345'), /Uganda mobile numbers have 9 digits after \+256, and this one has 8/)
  assert.match(phoneProblem('US', '555'), /10 digits after \+1, and this one has 3/)
})

test('numbers read back in groups', () => {
  assert.equal(formatPhone('+256700123456'), '+256 700 123 456')
  assert.equal(formatPhone('0700123456'), '+256 700 123 456')
  assert.equal(formatPhone('+12025550123'), '+1 202 555 0123')
  assert.equal(formatPhone(''), '')
})

test('every country round-trips to its own calling code', () => {
  for (const { iso, code, min } of COUNTRIES) {
    const saved = joinPhone(iso, '2'.repeat(min))
    assert.ok(saved.startsWith(`+${code}`), iso)
    assert.equal(country(parsePhone(saved).iso).code, code, iso)
  }
})

test('the country list is sound', () => {
  assert.equal(new Set(COUNTRIES.map((c) => c.iso)).size, COUNTRIES.length)
  const codes = [...new Set(COUNTRIES.map((c) => c.code))]
  for (const a of codes) assert.ok(!codes.some((b) => b !== a && b.startsWith(a)), `+${a} begins another code`)
  for (const iso of [...COMMON, ...Object.values(MAIN_COUNTRY)]) assert.equal(country(iso).iso, iso)
})
