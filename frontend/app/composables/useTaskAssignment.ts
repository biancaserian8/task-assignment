import type { AssignTasksResponse, Dataset, InitialState } from '#shared/types/api'
import { describeRequestError, type RequestError } from '~/utils/requestError'

/** The results on screen and the dataset they were computed for: the join always uses this pair. */
export interface Solved {
  dataset: Dataset
  results: AssignTasksResponse
  /** True when the results are for the sample dataset. */
  isSample: boolean
}

/**
 * Loads the first screen from /api/initial-state (no backend call, docs/adr/0002) and
 * runs the optimization for an edited dataset through POST /api/assign-tasks.
 */
export async function useTaskAssignment() {
  const initial = await useFetch<InitialState>('/api/initial-state')

  const solved = ref<Solved | null>(null)
  watch(() => initial.data.value, (state) => {
    if (state) {
      solved.value = { dataset: state.dataset, results: state.results, isSample: true }
    }
  }, { immediate: true })

  const running = ref(false)
  const runError = ref<RequestError | null>(null)
  let lastBody: { employees: unknown, tasks: unknown } | null = null

  async function run(body: { employees: unknown, tasks: unknown }, isSample: boolean): Promise<void> {
    lastBody = body
    running.value = true
    runError.value = null
    try {
      const results = await $fetch<AssignTasksResponse>('/api/assign-tasks', { method: 'POST', body })
      // A 200 means the backend accepted the body, so it is a valid dataset.
      solved.value = { dataset: body as Dataset, results, isSample }
    }
    catch (error) {
      runError.value = describeRequestError(error)
    }
    finally {
      running.value = false
    }
  }

  async function retry(): Promise<void> {
    if (lastBody) {
      await run(lastBody, false)
    }
  }

  return {
    sample: computed(() => initial.data.value?.dataset ?? null),
    mock: computed(() => initial.data.value?.mock ?? false),
    initialPending: computed(() => initial.status.value === 'pending'),
    initialError: computed(() => (initial.error.value ? describeRequestError(initial.error.value) : null)),
    reloadInitial: () => initial.refresh(),
    solved,
    running,
    runError,
    run,
    retry,
  }
}
