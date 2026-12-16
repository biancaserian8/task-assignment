// https://nuxt.com/docs/api/configuration/nuxt-config
import { fileURLToPath } from 'node:url'
import tailwindcss from '@tailwindcss/vite'

export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },

  css: ['~/assets/css/main.css'],

  vite: {
    plugins: [tailwindcss()],
  },

  typescript: {
    strict: true,
  },

  // Private (server-only) settings, overridden at runtime by NUXT_* environment variables.
  // None of them reaches the browser: every backend call goes through server/api/.
  runtimeConfig: {
    // NUXT_BACKEND_URL
    backendUrl: 'http://localhost:8000',
    // NUXT_USE_MOCK: answer POST /api/assign-tasks with mock-results.json instead of calling the backend.
    useMock: false,
    // NUXT_SAMPLE_DATA_DIR: the repo's data/ folder, shared with the backend.
    sampleDataDir: fileURLToPath(new URL('../data', import.meta.url)),
  },
})
