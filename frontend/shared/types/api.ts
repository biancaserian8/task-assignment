/**
 * The contract of the backend's POST /api/assign-tasks, written by hand from
 * backend/src/Resource/. shared/contract/fixtures.ts type-checks the backend-generated fixtures
 * in data/ against these types, so a renamed, removed or retyped field fails `npm run typecheck`.
 */

export interface Employee {
  employeeId: number
  skillLevel: number
  hourlyRate: number
}

export interface Task {
  taskId: number
  skillLevel: number
  /** The task's duration in hours. */
  estimation: number
}

export interface Dataset {
  employees: Employee[]
  tasks: Task[]
}

export interface Assignment {
  taskId: number
  employeeId: number
}

export interface EmployeeLoad {
  employeeId: number
  /** The employee's load, in hours. */
  totalAssignedHours: number
  cost: number
  taskIds: number[]
}

export interface CostSolution {
  /** Sorted by taskId. */
  assignments: Assignment[]
  totalCost: number
  makespan: number
  /** Every employee of the dataset, sorted by employeeId, idle ones included. */
  employees: EmployeeLoad[]
}

export interface MakespanSolution extends CostSolution {
  lowerBound: number
  optimal: boolean
}

export type Solution = CostSolution | MakespanSolution

export type DatasetSource = 'sample' | 'request'

export interface FeasibleResponse {
  source: DatasetSource
  status: 'feasible'
  unassignableTaskIds: number[]
  totalHours: number
  minCost: CostSolution
  minMakespan: MakespanSolution
}

export interface InfeasibleResponse {
  source: DatasetSource
  status: 'infeasible'
  unassignableTaskIds: number[]
  totalHours: number
  minCost: null
  minMakespan: null
}

export type AssignTasksResponse = FeasibleResponse | InfeasibleResponse

/** Body of a 400, 415 or 502 response. */
export interface ApiErrorBody {
  errors: string[]
}

/** GET /api/initial-state: the sample dataset and its saved results (docs/adr/0002). */
export interface InitialState {
  dataset: Dataset
  results: AssignTasksResponse
  /** True when NUXT_USE_MOCK is on: every run returns the same mock results. */
  mock: boolean
}

export type Variant = 'cost' | 'makespan'
