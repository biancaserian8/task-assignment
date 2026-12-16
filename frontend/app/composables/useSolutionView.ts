import type { Ref } from 'vue'
import type { Solution, Variant } from '#shared/types/api'
import {
  assignmentRows,
  busyEmployeeCount,
  compareVariants,
  filterRowsByEmployee,
  solutionOf,
  sumTaskCosts,
  timelineRows,
  workloadBars,
} from '~/utils/solution'
import type { Solved } from './useTaskAssignment'

export interface EmployeeOption {
  id: number
  label: string
}

/** Everything the dashboard derives from the solved dataset, for the selected variant. */
export function useSolutionView(solved: Ref<Solved | null>, variant: Ref<Variant>, employeeFilter: Ref<number | null>) {
  const feasible = computed(() => (solved.value?.results.status === 'feasible' ? solved.value.results : null))
  const unassignableTaskIds = computed(() => solved.value?.results.unassignableTaskIds ?? [])
  const dataset = computed(() => solved.value?.dataset ?? null)

  const solution = computed<Solution | null>(() => (feasible.value ? solutionOf(feasible.value, variant.value) : null))

  const comparison = computed(() => (feasible.value ? compareVariants(feasible.value) : null))

  const summary = computed(() => {
    if (!solution.value || !dataset.value) {
      return null
    }
    return {
      totalCost: solution.value.totalCost,
      makespan: solution.value.makespan,
      taskCount: dataset.value.tasks.length,
      busyEmployeeCount: busyEmployeeCount(solution.value),
      employeeCount: dataset.value.employees.length,
      lowerBound: 'lowerBound' in solution.value ? solution.value.lowerBound : null,
      optimal: 'optimal' in solution.value ? solution.value.optimal : null,
    }
  })

  const rows = computed(() => (solution.value && dataset.value ? assignmentRows(dataset.value, solution.value) : []))
  const filteredRows = computed(() => filterRowsByEmployee(rows.value, employeeFilter.value))
  const filteredTotalCost = computed(() => sumTaskCosts(filteredRows.value))

  const bars = computed(() => (solution.value && dataset.value ? workloadBars(dataset.value, solution.value) : []))
  const timeline = computed(() => (solution.value && dataset.value ? timelineRows(dataset.value, solution.value) : []))

  const employeeOptions = computed<EmployeeOption[]>(() => bars.value.map(bar => ({
    id: bar.employeeId,
    label: `#${bar.employeeId} · skill ${bar.skillLevel}${bar.state === 'idle' ? ' · idle' : ''}`,
  })))

  return {
    feasible,
    unassignableTaskIds,
    solution,
    comparison,
    summary,
    filteredRows,
    filteredTotalCost,
    bars,
    timeline,
    employeeOptions,
  }
}
