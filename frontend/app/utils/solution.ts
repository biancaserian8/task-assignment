import type { Dataset, Employee, FeasibleResponse, Solution, Task, Variant } from '#shared/types/api'
import { taskCost, toHundredths, type ExactCost } from './money'

export function solutionOf(response: FeasibleResponse, variant: Variant): Solution {
  return variant === 'cost' ? response.minCost : response.minMakespan
}

function indexById<T>(items: T[], id: (item: T) => number): Map<number, T> {
  return new Map(items.map(item => [id(item), item]))
}

function lookup<T>(map: Map<number, T>, id: number, kind: string): T {
  const item = map.get(id)
  if (item === undefined) {
    throw new Error(`${kind} ${id} is in the results but not in the dataset.`)
  }
  return item
}

// ---------------------------------------------------------------- Assignments table

export interface AssignmentRow {
  taskId: number
  requiredSkill: number
  hours: number
  employeeId: number
  employeeSkill: number
  hourlyRate: number
  taskCost: ExactCost
}

/** Joins the solution's assignments with the dataset that was solved. Keeps the order of the assignments (by task ID). */
export function assignmentRows(dataset: Dataset, solution: Solution): AssignmentRow[] {
  const tasks = indexById<Task>(dataset.tasks, t => t.taskId)
  const employees = indexById<Employee>(dataset.employees, e => e.employeeId)

  return solution.assignments.map(({ taskId, employeeId }) => {
    const task = lookup(tasks, taskId, 'Task')
    const employee = lookup(employees, employeeId, 'Employee')

    return {
      taskId,
      requiredSkill: task.skillLevel,
      hours: task.estimation,
      employeeId,
      employeeSkill: employee.skillLevel,
      hourlyRate: employee.hourlyRate,
      taskCost: taskCost(employee.hourlyRate, task.estimation),
    }
  })
}

export function filterRowsByEmployee(rows: AssignmentRow[], employeeId: number | null): AssignmentRow[] {
  return employeeId === null ? rows : rows.filter(row => row.employeeId === employeeId)
}

export function sumTaskCosts(rows: AssignmentRow[]): ExactCost {
  return rows.reduce((sum, row) => sum + row.taskCost, 0n)
}

// ---------------------------------------------------------------- Employees and workload

export type EmployeeState = 'bottleneck' | 'busy' | 'idle'

/**
 * Idle: load 0. Bottleneck: load equals the makespan. The backend rounds both from the same
 * exact centi-hours, so comparing the numbers it sends is exact.
 */
export function employeeState(load: number, makespan: number): EmployeeState {
  if (load === 0) {
    return 'idle'
  }
  return load === makespan ? 'bottleneck' : 'busy'
}

export function busyEmployeeCount(solution: Solution): number {
  return solution.employees.filter(e => e.totalAssignedHours > 0).length
}

export interface WorkloadBar {
  employeeId: number
  skillLevel: number
  load: number
  taskCount: number
  /** Load relative to the makespan, 0–100. */
  widthPercent: number
  state: EmployeeState
}

export function workloadBars(dataset: Dataset, solution: Solution): WorkloadBar[] {
  const employees = indexById<Employee>(dataset.employees, e => e.employeeId)

  return solution.employees.map(load => ({
    employeeId: load.employeeId,
    skillLevel: lookup(employees, load.employeeId, 'Employee').skillLevel,
    load: load.totalAssignedHours,
    taskCount: load.taskIds.length,
    widthPercent: solution.makespan > 0 ? (load.totalAssignedHours / solution.makespan) * 100 : 0,
    state: employeeState(load.totalAssignedHours, solution.makespan),
  }))
}

// ---------------------------------------------------------------- Timeline

export interface TimelineBlock {
  taskId: number
  start: number
  hours: number
  leftPercent: number
  widthPercent: number
}

export interface TimelineRow {
  employeeId: number
  state: EmployeeState
  blocks: TimelineBlock[]
}

/**
 * Each employee's tasks back to back from t = 0, by task ID. The backend assigns tasks
 * but does not order them, so the order is a display choice; the row's length is the load either way.
 */
export function timelineRows(dataset: Dataset, solution: Solution): TimelineRow[] {
  const tasks = indexById<Task>(dataset.tasks, t => t.taskId)
  const scale = solution.makespan > 0 ? 100 / solution.makespan : 0

  return solution.employees.map((load) => {
    let startHundredths = 0n
    const blocks = [...load.taskIds].sort((a, b) => a - b).map((taskId) => {
      const hours = lookup(tasks, taskId, 'Task').estimation
      const start = Number(startHundredths) / 100
      startHundredths += toHundredths(hours)

      return { taskId, start, hours, leftPercent: start * scale, widthPercent: hours * scale }
    })

    return { employeeId: load.employeeId, state: employeeState(load.totalAssignedHours, solution.makespan), blocks }
  })
}

// ---------------------------------------------------------------- Comparison

export interface VariantDifference {
  cost: number
  makespan: number
  /** Makespan variant minus Cost variant. */
  difference: number
  /** The difference relative to the Cost variant, in %; null when the Cost variant's value is 0. */
  percent: number | null
}

function difference(cost: number, makespan: number): VariantDifference {
  const diff = Number(toHundredths(makespan) - toHundredths(cost)) / 100

  return { cost, makespan, difference: diff, percent: cost === 0 ? null : (diff / cost) * 100 }
}

export function compareVariants(response: FeasibleResponse): { totalCost: VariantDifference, makespan: VariantDifference } {
  return {
    totalCost: difference(response.minCost.totalCost, response.minMakespan.totalCost),
    makespan: difference(response.minCost.makespan, response.minMakespan.makespan),
  }
}

// ---------------------------------------------------------------- URL query

export function parseVariant(value: unknown): Variant {
  return value === 'makespan' ? 'makespan' : 'cost'
}

/** An unknown or malformed employee ID means "All employees". */
export function parseEmployeeFilter(value: unknown, employeeIds: number[]): number | null {
  if (typeof value !== 'string' || !/^\d+$/.test(value)) {
    return null
  }
  const id = Number(value)
  return employeeIds.includes(id) ? id : null
}
