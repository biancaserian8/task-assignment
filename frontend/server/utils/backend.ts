import type { H3Event } from 'h3'
import type { ApiErrorBody } from '#shared/types/api'

/**
 * Forwards the request to the Symfony backend. When the backend cannot be reached,
 * answers 502 in the backend's own error format, so the page handles one shape.
 */
export async function forwardToBackend(event: H3Event, path: string): Promise<unknown> {
  const { backendUrl } = useRuntimeConfig(event)
  const query = getRequestURL(event).search

  try {
    return await proxyRequest(event, `${backendUrl}/api/${path}${query}`)
  }
  catch (error) {
    // h3's proxyRequest throws a 502 only when the fetch itself fails (connection refused, DNS, timeout).
    if (isError(error) && error.statusCode === 502) {
      setResponseStatus(event, 502)
      return { errors: ['Backend unreachable'] } satisfies ApiErrorBody
    }
    throw error
  }
}
