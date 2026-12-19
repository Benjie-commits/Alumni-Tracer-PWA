<script setup>
import PasswordInput from "../components/PasswordInput.vue"
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '../api.js'
import { useForm } from '../useForm.js'
import CredentialLinks from '../components/CredentialLinks.vue'
import MentoringCard from '../components/MentoringCard.vue'
import PublicPageCard from '../components/PublicPageCard.vue'
import Field from '../components/Field.vue'
import PhoneInput from '../components/PhoneInput.vue'
import Section from '../components/Section.vue'
import { formatPhone } from '../phone/number.js'

const profile = ref(null)
const options = ref({ employment_status: [], further_study_status: [] })
const loadError = ref('')
const saved = ref(false)
const { busy, message, errors, submit, clear } = useForm()
const editing = ref(false)

const EDITABLE = [
  'email', 'phone', 'whatsapp_number', 'country', 'city', 'linkedin_url',
  'employment_status', 'further_study_status', 'further_study_institution', 'further_study_programme',
]
const form = reactive(Object.fromEntries(EDITABLE.map((key) => [key, ''])))

// The email is also the sign-in email, so changing it needs the current password (the API insists).
const currentPassword = ref('')
const emailChanged = computed(() =>
  Boolean(profile.value) && form.email.toLowerCase() !== (profile.value.email || '').toLowerCase(),
)

const status = computed(() => profile.value?.verification_status?.value)
const lastUpdated = computed(() => {
  const iso = profile.value?.profile_updated_at
  return iso ? new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'long', year: 'numeric' }) : null
})

function fill(data) {
  profile.value = data
  for (const key of EDITABLE) form[key] = data[key] ?? ''
}

const labelFor = (list, value) => options.value[list].find((o) => o.value === value)?.label ?? value

/** Their own details, read back. A null value is something we do not hold yet. */
const details = computed(() => {
  const p = profile.value
  const study = [p.further_study_programme, p.further_study_institution].filter(Boolean).join(', ')
  return [
    ['Doing now', p.employment_status && labelFor('employment_status', p.employment_status)],
    ['Further study', p.further_study_status && labelFor('further_study_status', p.further_study_status) + (study ? ` (${study})` : '')],
    ['Phone', formatPhone(p.phone)],
    ['WhatsApp', p.whatsapp_number ? formatPhone(p.whatsapp_number) : p.phone && 'Same as phone'],
    ['Email', p.email],
    ['Lives in', [p.city, p.country].filter(Boolean).join(', ')],
    ['LinkedIn', p.linkedin_url?.replace(/^https?:\/\/(www\.)?/, '')],
  ]
})

function startEditing() {
  saved.value = false
  editing.value = true
}

function cancelEditing() {
  fill(profile.value)
  currentPassword.value = ''
  clear()
  editing.value = false
}

const surveys = ref([])
const prefs = reactive({ sms: true, whatsapp: true })
const prefsLoaded = ref(false)
const prefsStatus = computed(() =>
  prefsLoaded.value ? [prefs.whatsapp && 'WhatsApp', prefs.sms && 'SMS'].filter(Boolean).join(', ') || 'Off' : '',
)
const prefsSaved = ref(false)
const prefsError = ref('')

onMounted(async () => {
  try {
    const [{ data }, refs] = await Promise.all([api.get('/me/profile'), api.get('/reference/options', { auth: false })])
    fill(data)
    options.value = refs.data
  } catch (error) {
    loadError.value = error.offline
      ? "You're offline, so your profile can't be loaded. Reconnect and refresh."
      : error.message
    return
  }

  // Secondary cards: a failure here must not hide the profile itself.
  const [waiting, preferences] = await Promise.allSettled([api.get('/me/surveys'), api.get('/me/notification-preferences')])
  if (waiting.status === 'fulfilled') surveys.value = waiting.value.data
  if (preferences.status === 'fulfilled') {
    Object.assign(prefs, preferences.value.data)
    prefsLoaded.value = true
  }
})

async function savePreference(channel) {
  prefsSaved.value = false
  prefsError.value = ''
  try {
    Object.assign(prefs, (await api.put('/me/notification-preferences', { [channel]: prefs[channel] })).data)
    prefsSaved.value = true
  } catch (error) {
    prefs[channel] = !prefs[channel] // put the switch back: it did not save
    prefsError.value = error.offline ? "You're offline, so that didn't save. Try again when you're connected." : error.message
  }
}

async function save() {
  saved.value = false
  const ok = await submit(async () => {
    const payload = Object.fromEntries(EDITABLE.map((key) => [key, form[key] === '' ? null : form[key]]))
    if (emailChanged.value) payload.current_password = currentPassword.value
    fill((await api.put('/me/profile', payload)).data)
  })
  saved.value = ok
  if (!ok) return
  currentPassword.value = ''
  editing.value = false
  document.getElementById('your-details')?.scrollIntoView({ block: 'start' }) // the form was long; show what was saved
}
</script>

<template>
  <p v-if="loadError" class="alert bad" role="alert">{{ loadError }}</p>
  <p v-else-if="!profile" class="muted">Loading your profile…</p>

  <template v-else>
    <header class="profile-head">
      <h1>{{ profile.full_name }}</h1>
      <p v-if="profile.programme || profile.graduation_year" class="muted">
        {{ [profile.programme?.name, profile.graduation_year && `class of ${profile.graduation_year}`].filter(Boolean).join(', ') }}
      </p>
      <p v-if="status === 'verified'" class="badge">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
        Verified graduate of Soroti University
      </p>
    </header>

    <p v-if="status === 'pending'" class="alert warn">
      <strong>Waiting for the Registrar.</strong> We couldn't match you to a graduate record automatically, so a member
      of staff will check your registration. You can still fill in your details below.
    </p>
    <p v-else-if="status === 'rejected'" class="alert bad">
      <strong>We couldn't verify your registration.</strong> Please contact the Registrar's office with your student number.
    </p>

    <section v-if="surveys.length" class="card survey-card">
      <h2>{{ surveys.length === 1 ? 'A survey is waiting for you' : 'Surveys are waiting for you' }}</h2>
      <p v-for="survey in surveys" :key="survey.token" class="survey-row">
        <span>{{ survey.title }}<span class="hint small"> · open until {{ new Date(survey.expires_at).toLocaleDateString(undefined, { day: 'numeric', month: 'long' }) }}</span></span>
        <RouterLink class="btn" :to="{ name: 'survey', params: { token: survey.token } }">Answer (2 min)</RouterLink>
      </p>
    </section>

    <section v-if="!editing" id="your-details" class="card">
      <div class="card-head">
        <h2>Your details</h2>
        <button type="button" class="secondary small-btn" @click="startEditing">Edit</button>
      </div>
      <p v-if="saved" class="alert ok" role="status">Saved. Thank you!</p>
      <dl class="facts">
        <template v-for="[name, value] in details" :key="name">
          <dt>{{ name }}</dt><dd :class="{ hint: !value }">{{ value || 'Not given' }}</dd>
        </template>
      </dl>
      <p class="hint small">
        {{ lastUpdated ? `You last confirmed these on ${lastUpdated}.` : 'You have not confirmed these yet.' }}
        Something changed? Press Edit.
      </p>
    </section>

    <form v-else class="card" novalidate @submit.prevent="save">
      <h2>Edit your details</h2>
      <p v-if="message" class="alert bad" role="alert">{{ message }}</p>

      <Field label="What are you doing now?" :error="errors.employment_status">
        <select v-model="form.employment_status">
          <option value="">Prefer not to say</option>
          <option v-for="o in options.employment_status" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
      </Field>
      <Field label="Further study" :error="errors.further_study_status">
        <select v-model="form.further_study_status">
          <option value="">Prefer not to say</option>
          <option v-for="o in options.further_study_status" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
      </Field>
      <template v-if="form.further_study_status === 'studying' || form.further_study_status === 'planned'">
        <Field label="Institution" :error="errors.further_study_institution"><input v-model.trim="form.further_study_institution" /></Field>
        <Field label="Course" :error="errors.further_study_programme"><input v-model.trim="form.further_study_programme" /></Field>
      </template>

      <Field label="Email" :error="errors.email" hint="You also sign in with this email.">
        <input v-model.trim="form.email" type="email" inputmode="email" autocomplete="email" required />
      </Field>
      <Field
        v-if="emailChanged"
        label="Current password"
        :error="errors.current_password"
        hint="Needed to change the email you sign in with."
      >
        <PasswordInput v-model="currentPassword" autocomplete="current-password" />
      </Field>
      <Field label="Phone" input-id="phone" :error="errors.phone">
        <PhoneInput id="phone" v-model="form.phone" />
      </Field>
      <Field label="WhatsApp number" input-id="whatsapp" :error="errors.whatsapp_number" hint="If different from your phone.">
        <PhoneInput id="whatsapp" v-model="form.whatsapp_number" autocomplete="off" />
      </Field>
      <div class="row">
        <Field label="Town / city" :error="errors.city"><input v-model.trim="form.city" autocomplete="address-level2" /></Field>
        <Field label="Country" :error="errors.country"><input v-model.trim="form.country" autocomplete="country-name" /></Field>
      </div>

      <Field
        label="LinkedIn profile (optional)"
        :error="errors.linkedin_url"
        hint="Only university staff can see this. If we can't reach you, they may look at your profile by hand to check your details. We never connect to your LinkedIn account."
      >
        <input v-model.trim="form.linkedin_url" type="url" inputmode="url" autocomplete="url" placeholder="linkedin.com/in/your-name" />
      </Field>

      <div class="actions">
        <button type="submit" :disabled="busy">{{ busy ? 'Saving…' : 'Save changes' }}</button>
        <button type="button" class="secondary" :disabled="busy" @click="cancelEditing">Cancel</button>
      </div>
    </form>

    <div class="card sections">
      <Section title="Your academic record">
        <dl class="facts">
          <dt>Student number</dt><dd>{{ profile.student_number || 'Pending verification' }}</dd>
          <template v-if="profile.programme">
            <dt>Programme</dt><dd>{{ profile.programme.name }}</dd>
            <dt>School</dt><dd>{{ profile.programme.school }}</dd>
          </template>
          <dt>Graduated</dt><dd>{{ profile.graduation_year || '—' }}</dd>
          <template v-if="profile.class_of_award"><dt>Award</dt><dd>{{ profile.class_of_award }}</dd></template>
        </dl>
        <p class="hint small">Something wrong here? Only the Registrar's office can change academic records.</p>
      </Section>
      <Section title="University messages" :status="prefsStatus" :on="prefs.whatsapp || prefs.sms">
        <p class="hint small" style="margin-top:0">We send survey links and the occasional reminder. Switch off whichever you don't want.</p>
        <p v-if="prefsError" class="alert bad" role="alert">{{ prefsError }}</p>
        <label class="check">
          <input v-model="prefs.whatsapp" type="checkbox" @change="savePreference('whatsapp')" />
          <span>WhatsApp messages</span>
        </label>
        <label class="check">
          <input v-model="prefs.sms" type="checkbox" @change="savePreference('sms')" />
          <span>SMS messages</span>
        </label>
        <p v-if="prefsSaved" class="hint small" role="status" style="margin-bottom:0">Saved.</p>
      </Section>
      <!-- These load on their own and appear when ready: last, so they never push a row away from a finger. -->
      <CredentialLinks v-if="status === 'verified'" />
      <PublicPageCard />
      <MentoringCard />
    </div>

    <p class="center"><RouterLink :to="{ name: 'work' }">Add or update your work history →</RouterLink></p>
  </template>
</template>
