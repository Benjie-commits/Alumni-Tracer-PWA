import { COUNTRIES, MAIN_COUNTRY } from './countries.js'

/**
 * Phone numbers are typed as a country plus the number people know ("0700 123 456") and saved in the one
 * form the messaging providers accept ("+256700123456"). Reading an older number follows the same rules
 * as PhoneNumber::toE164 on the server: without a country code, it is Ugandan.
 */
export const HOME = 'UG'

/** Shown first in the list: the region, then where graduates most often go. */
export const COMMON = ['UG', 'KE', 'TZ', 'RW', 'SS', 'CD', 'BI', 'ZA', 'AE', 'GB', 'US']

const byIso = new Map(COUNTRIES.map((country) => [country.iso, country]))
const digitsOf = (text) => String(text ?? '').replace(/\D+/g, '')

export const country = (iso) => byIso.get(iso) ?? byIso.get(HOME)

/** Digits after a "+" → the country and the rest, or null. No calling code is the start of another. */
function splitInternational(digits) {
  for (const length of [1, 2, 3]) {
    const code = digits.slice(0, length)
    if (code.length < length) return null
    const iso = MAIN_COUNTRY[code] ?? COUNTRIES.find((c) => c.code === code)?.iso
    if (iso) return { iso, number: digits.slice(length) }
  }
  return null
}

/** The number as dialled from abroad: no country code typed by habit, no leading 0 (or local equivalent). */
function nationalDigits(iso, typed) {
  const { code, trunk, max } = country(iso)
  let digits = digitsOf(typed)
  if (digits.startsWith(code) && digits.length > max) digits = digits.slice(code.length)
  if (trunk && digits.startsWith(trunk) && (trunk.startsWith('0') || digits.length > max)) digits = digits.slice(trunk.length)
  return digits
}

/** A saved number → what to show in the two boxes. */
export function parsePhone(saved) {
  const raw = String(saved ?? '').trim()
  const digits = digitsOf(raw)
  if (!digits) return { iso: HOME, number: '' }

  if (raw.startsWith('+')) return splitInternational(digits) ?? { iso: HOME, number: digits }
  if (digits.startsWith('00')) return splitInternational(digits.slice(2)) ?? { iso: HOME, number: digits }

  const home = country(HOME)
  const isHome = digits.startsWith('0') || digits.startsWith(home.code) || digits.length <= home.max
  return isHome ? { iso: HOME, number: nationalDigits(HOME, digits) } : splitInternational(digits) ?? { iso: HOME, number: digits }
}

/** A whole international number typed or pasted into the number box, or null if it is not one. */
export function typedInternational(typed) {
  const raw = String(typed ?? '').trim()
  if (raw.startsWith('+')) return splitInternational(digitsOf(raw))
  return raw.startsWith('00') ? splitInternational(digitsOf(raw).slice(2)) : null
}

/** The two boxes → the number to save ("" when nothing was typed). */
export function joinPhone(iso, typed) {
  const digits = nationalDigits(iso, typed)
  return digits ? `+${country(iso).code}${digits}` : ''
}

/** What looks wrong with the number, in words, or "". Advice only: numbering plans change. */
export function phoneProblem(iso, typed) {
  const digits = nationalDigits(iso, typed)
  const { name, code, min, max } = country(iso)
  if (!digits || (digits.length >= min && digits.length <= max)) return ''
  const expected = min === max ? `${max} digits` : `${min} to ${max} digits`
  return `Please check this number: ${name} mobile numbers have ${expected} after +${code}, and this one has ${digits.length}.`
}

/** "+256700123456" → "+256 700 123 456", for reading back. */
export function formatPhone(saved) {
  if (!saved) return ''
  const { iso, number } = parsePhone(saved)
  const groups = number.match(/\d{1,3}/g) ?? []
  if (groups.length > 1 && groups.at(-1).length === 1) groups.splice(-2, 2, groups.at(-2) + groups.at(-1))
  return `+${country(iso).code} ${groups.join(' ')}`
}
