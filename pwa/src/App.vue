<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from './api.js'
import { endSession, isSignedIn, isStudent } from './session.js'
import { currentTheme, nextTheme, setTheme } from './theme.js'
import { discardQueuedSurveys, dismissSurveyProblems, pendingSurveyCount, surveyProblems, syncSurveys } from './survey/sync.js'

const router = useRouter()
const sendingNow = ref(false)

const theme = ref(currentTheme())
function toggleTheme() {
  theme.value = nextTheme(theme.value)
  setTheme(theme.value)
}

async function sendSurveysNow() {
  sendingNow.value = true
  try {
    await syncSurveys()
  } catch {
    /* still offline: the banner stays and the automatic retries carry on */
  } finally {
    sendingNow.value = false
  }
}
const online = ref(navigator.onLine)
const setOnline = () => (online.value = navigator.onLine)

onMounted(() => {
  window.addEventListener('online', setOnline)
  window.addEventListener('offline', setOnline)
})
onBeforeUnmount(() => {
  window.removeEventListener('online', setOnline)
  window.removeEventListener('offline', setOnline)
})

async function signOut() {
  // Survey answers waiting on this phone hold personal information, and phones are often shared.
  // Try to send them first; if that is impossible, let the person decide rather than silently
  // keeping (or silently losing) them.
  if (pendingSurveyCount.value > 0) {
    await syncSurveys().catch(() => {})
  }
  if (pendingSurveyCount.value > 0) {
    const n = pendingSurveyCount.value
    const discard = window.confirm(
      `${n === 1 ? 'A survey answer has' : `${n} survey answers have`} not been sent yet because you're offline.\n\n` +
        'OK: delete them from this phone (choose this if the phone is shared).\n' +
        'Cancel: keep them here and send them automatically when you are back online.',
    )
    if (discard) discardQueuedSurveys()
  }

  try {
    await api.post('/auth/logout')
  } catch {
    /* offline or already expired: the local sign-out below is what matters */
  }
  endSession()
  router.replace({ name: 'login' })
}
</script>

<template>
  <header class="topbar">
    <a class="brand" href="/" title="Back to the landing page">SUN Alumni</a>
    <!-- One menu: a bottom tab bar on phones, links inside this bar on computers (see .tabs in style.css). -->
    <nav v-if="isSignedIn" class="tabs" aria-label="Main">
      <template v-if="isStudent">
        <RouterLink :to="{ name: 'student-home' }">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11l8-7 8 7v9h-5v-6H9v6H4z" /></svg>
          Home
        </RouterLink>
        <RouterLink :to="{ name: 'opportunities' }">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="16" rx="2" /><path d="M4 10h16M8 3v4M16 3v4" /></svg>
          Internships &amp; events
        </RouterLink>
      </template>
      <template v-else>
        <RouterLink :to="{ name: 'profile' }">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4" /><path d="M4 20c1-4 4-6 8-6s7 2 8 6" /></svg>
          My profile
        </RouterLink>
        <RouterLink :to="{ name: 'work' }">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="8" width="18" height="12" rx="2" /><path d="M9 8V5h6v3M3 13h18" /></svg>
          Work
        </RouterLink>
        <RouterLink :to="{ name: 'opportunities' }">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="16" rx="2" /><path d="M4 10h16M8 3v4M16 3v4" /></svg>
          Jobs &amp; events
        </RouterLink>
      </template>
    </nav>
    <span class="bar-actions">
      <button type="button" class="link" :aria-label="`Switch to ${nextTheme(theme)} mode`" @click="toggleTheme">
        {{ theme === 'dark' ? '☀ Light' : '☾ Dark' }}
      </button>
      <button v-if="isSignedIn" type="button" class="link" style="margin-left:14px" @click="signOut">Sign out</button>
    </span>
  </header>

  <p v-if="!online" class="offline" role="status">
    You're offline. You can look around, but changes can't be saved until you reconnect.
  </p>

  <p v-if="pendingSurveyCount > 0" class="queued" role="status">
    {{ pendingSurveyCount === 1 ? 'A survey answer is' : `${pendingSurveyCount} survey answers are` }} saved on your phone and will be sent as soon as you're online.
    <button type="button" class="link" :disabled="sendingNow" @click="sendSurveysNow">{{ sendingNow ? 'Trying…' : 'Send now' }}</button>
  </p>

  <p v-if="surveyProblems.length" class="alert bad problems" role="alert">
    {{ surveyProblems.length === 1 ? 'One survey answer' : `${surveyProblems.length} survey answers` }} could not be accepted (the survey may have closed or was already completed).
    <button type="button" class="link" @click="dismissSurveyProblems">Dismiss</button>
  </p>

  <main class="page">
    <RouterView />
  </main>
</template>
