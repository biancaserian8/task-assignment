/**
 * Proxies every other /api/* request to the Symfony backend.
 * The browser only ever talks to Nuxt; the backend URL stays server-side.
 */
export default defineEventHandler(event => forwardToBackend(event, getRouterParam(event, 'path') ?? ''))
