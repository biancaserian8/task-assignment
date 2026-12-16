import type { Dataset } from '#shared/types/api'

export function datasetToText(list: unknown): string {
  return `${JSON.stringify(list, null, 2)}\n`
}

export type ParsedDataset =
  | { ok: true, body: { employees: unknown, tasks: unknown } }
  | { ok: false, errors: string[] }

/**
 * Checks only that both texts are JSON. The backend validates everything else and
 * answers 400 with the problems found.
 */
export function parseDatasetText(employeesText: string, tasksText: string): ParsedDataset {
  const errors: string[] = []
  const parse = (label: string, text: string): unknown => {
    try {
      return JSON.parse(text)
    }
    catch (error) {
      errors.push(`${label}: not valid JSON (${(error as Error).message})`)
      return undefined
    }
  }
  const employees = parse('Employees', employeesText)
  const tasks = parse('Tasks', tasksText)

  return errors.length > 0 ? { ok: false, errors } : { ok: true, body: { employees, tasks } }
}

/** True when the texts parse to exactly the given dataset, whatever their formatting. */
export function isSameDataset(employeesText: string, tasksText: string, dataset: Dataset): boolean {
  const parsed = parseDatasetText(employeesText, tasksText)
  return parsed.ok
    && JSON.stringify(parsed.body.employees) === JSON.stringify(dataset.employees)
    && JSON.stringify(parsed.body.tasks) === JSON.stringify(dataset.tasks)
}
