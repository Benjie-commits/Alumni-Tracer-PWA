import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { build } from 'vite'

// The staff console and the public Verify page use a built copy of the phone picker that is committed to Git
// (backend/public/js/phone-input.js). If the country list or number rules change, that copy must be rebuilt.
test('the server pages\' phone picker was rebuilt after the last change to its source', async () => {
  const root = new URL('..', import.meta.url).pathname
  const [result] = [await build({ root, configFile: `${root}vite.server-pages.config.js`, logLevel: 'silent', build: { write: false } })].flat()
  const fresh = result.output.find((chunk) => chunk.fileName === 'phone-input.js').code
  const committed = await readFile(new URL('../../backend/public/js/phone-input.js', import.meta.url), 'utf8')
  assert.ok(fresh === committed, 'Run `npm run build` in pwa/ and commit backend/public/js/phone-input.js')
})
