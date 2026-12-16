import type { AssignTasksResponse } from '#shared/types/api'

/**
 * In mock mode, answers with the saved results of the sample dataset and ignores the body.
 * The page knows from /api/initial-state that it is in mock mode and disables runs.
 */
export default defineEventHandler(async (event) => {
  if (useRuntimeConfig(event).useMock) {
    return readSampleDataFile<AssignTasksResponse>(event, 'mock-results.json')
  }

  return forwardToBackend(event, 'assign-tasks')
})
