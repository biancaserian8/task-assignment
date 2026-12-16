import { describe, expect, it } from 'vitest'
import type { CostSolution, Dataset, FeasibleResponse, MakespanSolution } from '#shared/types/api'
import { formatExactCost } from '~/utils/money'
import {
  assignmentRows,
  busyEmployeeCount,
  compareVariants,
  employeeState,
  filterRowsByEmployee,
  parseEmployeeFilter,
  parseVariant,
  sumTaskCosts,
  timelineRows,
  workloadBars,
} from '~/utils/solution'

const dataset: Dataset = {
  employees: [
    { employeeId: 1, skillLevel: 1, hourlyRate: 10 },
    { employeeId: 2, skillLevel: 3, hourlyRate: 25.5 },
    { employeeId: 3, skillLevel: 2, hourlyRate: 40 },
  ],
  tasks: [
    { taskId: 10, skillLevel: 1, estimation: 2 },
    { taskId: 11, skillLevel: 3, estimation: 1.5 },
    { taskId: 12, skillLevel: 1, estimation: 1.5 },
  ],
}

const solution: CostSolution = {
  assignments: [
    { taskId: 10, employeeId: 1 },
    { taskId: 11, employeeId: 2 },
    { taskId: 12, employeeId: 2 },
  ],
  totalCost: 96.5,
  makespan: 3,
  employees: [
    { employeeId: 1, totalAssignedHours: 2, cost: 20, taskIds: [10] },
    { employeeId: 2, totalAssignedHours: 3, cost: 76.5, taskIds: [12, 11] },
    { employeeId: 3, totalAssignedHours: 0, cost: 0, taskIds: [] },
  ],
}

describe('assignment rows', () => {
  it('joins each assignment with its task and employee', () => {
    expect(assignmentRows(dataset, solution)[1]).toEqual({
      taskId: 11,
      requiredSkill: 3,
      hours: 1.5,
      employeeId: 2,
      employeeSkill: 3,
      hourlyRate: 25.5,
      taskCost: 2550n * 150n,
    })
  })

  it('sums the task costs to the total cost', () => {
    expect(formatExactCost(sumTaskCosts(assignmentRows(dataset, solution)))).toBe('96.50')
  })

  it('filters by employee, and "All" keeps every row', () => {
    const rows = assignmentRows(dataset, solution)
    expect(filterRowsByEmployee(rows, 2).map(r => r.taskId)).toEqual([11, 12])
    expect(filterRowsByEmployee(rows, 3)).toEqual([])
    expect(filterRowsByEmployee(rows, null)).toHaveLength(3)
  })

  it('fails loudly when the results and the dataset do not match', () => {
    const other = { ...dataset, tasks: dataset.tasks.slice(1) }
    expect(() => assignmentRows(other, solution)).toThrow('Task 10 is in the results but not in the dataset.')
  })
})

describe('employees', () => {
  it('classifies idle, busy and bottleneck employees', () => {
    expect(employeeState(0, 3)).toBe('idle')
    expect(employeeState(2, 3)).toBe('busy')
    expect(employeeState(3, 3)).toBe('bottleneck')
    expect(employeeState(0, 0)).toBe('idle')
  })

  it('counts busy employees', () => {
    expect(busyEmployeeCount(solution)).toBe(2)
  })

  it('sizes workload bars relative to the makespan', () => {
    expect(workloadBars(dataset, solution).map(b => [b.employeeId, Math.round(b.widthPercent), b.state])).toEqual([
      [1, 67, 'busy'],
      [2, 100, 'bottleneck'],
      [3, 0, 'idle'],
    ])
  })

  it('marks every employee whose load equals the makespan as a bottleneck', () => {
    const tie = { ...solution, makespan: 2, employees: solution.employees.map(e => (e.employeeId === 2 ? { ...e, totalAssignedHours: 2 } : e)) }
    expect(workloadBars(dataset, tie).filter(b => b.state === 'bottleneck').map(b => b.employeeId)).toEqual([1, 2])
  })
})

describe('timeline', () => {
  it('places tasks back to back from 0, by task ID', () => {
    const row = timelineRows(dataset, solution)[1]!
    expect(row.blocks.map(b => [b.taskId, b.start, b.hours])).toEqual([[11, 0, 1.5], [12, 1.5, 1.5]])
    expect(row.blocks.map(b => [b.leftPercent, b.widthPercent])).toEqual([[0, 50], [50, 50]])
  })
})

describe('comparison', () => {
  const makespanSolution: MakespanSolution = { ...solution, totalCost: 24930, makespan: 11, lowerBound: 11, optimal: true }
  const response: FeasibleResponse = {
    source: 'sample',
    status: 'feasible',
    unassignableTaskIds: [],
    totalHours: 78,
    minCost: { ...solution, totalCost: 17460, makespan: 51 },
    minMakespan: makespanSolution,
  }

  it('gives Min Makespan minus Min Cost, absolute and relative', () => {
    const { totalCost, makespan } = compareVariants(response)
    expect(totalCost.difference).toBe(7470)
    expect(totalCost.percent).toBeCloseTo(42.78, 2)
    expect(makespan.difference).toBe(-40)
    expect(makespan.percent).toBeCloseTo(-78.43, 2)
  })

  it('avoids float noise in the difference', () => {
    const r = { ...response, minCost: { ...response.minCost, totalCost: 0.1 }, minMakespan: { ...makespanSolution, totalCost: 0.3 } }
    expect(compareVariants(r).totalCost.difference).toBe(0.2)
  })

  it('has no percentage when the base is 0', () => {
    const empty = { ...response, minCost: { ...response.minCost, totalCost: 0 }, minMakespan: { ...makespanSolution, totalCost: 0 } }
    expect(compareVariants(empty).totalCost.percent).toBeNull()
  })
})

describe('URL query', () => {
  it('reads the variant, defaulting to cost', () => {
    expect(parseVariant('makespan')).toBe('makespan')
    expect(parseVariant('cost')).toBe('cost')
    expect(parseVariant('nonsense')).toBe('cost')
    expect(parseVariant(undefined)).toBe('cost')
  })

  it('reads the employee filter, falling back to all employees', () => {
    expect(parseEmployeeFilter('2', [1, 2, 3])).toBe(2)
    expect(parseEmployeeFilter('9', [1, 2, 3])).toBeNull()
    expect(parseEmployeeFilter('2abc', [1, 2, 3])).toBeNull()
    expect(parseEmployeeFilter(['2'], [1, 2, 3])).toBeNull()
  })
})
