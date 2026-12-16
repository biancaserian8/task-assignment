import type { ApiErrorBody } from '#shared/types/api'

export type RequestErrorKind = 'unreachable' | 'invalid' | 'other'

export interface RequestError {
  kind: RequestErrorKind
  messages: string[]
}

function errorsOf(data: unknown): string[] | null {
  if (typeof data === 'object' && data !== null && Array.isArray((data as ApiErrorBody).errors)) {
    return (data as ApiErrorBody).errors.map(String)
  }
  return null
}

/** Classifies an error thrown by $fetch or returned by useFetch. */
export function describeRequestError(error: unknown): RequestError {
  const { statusCode, data, message } = (error ?? {}) as { statusCode?: number, data?: unknown, message?: string }
  const messages = errorsOf(data)

  if (statusCode === 502) {
    return { kind: 'unreachable', messages: messages ?? ['Backend unreachable'] }
  }
  if ((statusCode === 400 || statusCode === 415) && messages !== null) {
    return { kind: 'invalid', messages }
  }
  return { kind: 'other', messages: messages ?? [message || 'Unexpected error'] }
}
