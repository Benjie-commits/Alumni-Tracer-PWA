import { defineConfig } from 'vite'

// The country code picker for the server-rendered pages (staff console, public "Verify a graduate"), built from
// the same source as the alumni app's picker. The output is committed, so those pages work without a build step.
export default defineConfig({
  publicDir: false,
  build: {
    outDir: '../backend/public/js',
    emptyOutDir: false,
    lib: {
      entry: 'src/phone/server-pages.js',
      formats: ['iife'],
      name: 'SunPhone',
      fileName: () => 'phone-input.js',
    },
  },
})
