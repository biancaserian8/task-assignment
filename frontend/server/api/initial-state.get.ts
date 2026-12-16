import type { AssignTasksResponse, Employee, InitialState, Task } from '#shared/types/api'

/**
 * The first screen: the sample dataset and its saved results, without calling the backend.
 * The saved results equal the backend's output for the sample dataset (docs/adr/0002).
 */
export default defineEventHandler(async (event): Promise<InitialState> => {
  const [employees, tasks, results] = await Promise.all([
    readSampleDataFile<Employee[]>(event, 'employees.json'),
    readSampleDataFile<Task[]>(event, 'tasks.json'),
    readSampleDataFile<AssignTasksResponse>(event, 'mock-results.json'),
  ])

  return {
    dataset: { employees, tasks },
    results,
    mock: Boolean(useRuntimeConfig(event).useMock),
  }
})
