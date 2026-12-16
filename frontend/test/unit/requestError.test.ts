import { describe, expect, it } from 'vitest'
import { describeRequestError } from '~/utils/requestError'
import { isSameDataset, parseDatasetText } from '~/utils/datasetText'

describe('request errors', () => {
  it('recognises an unreachable backend', () => {
    expect(describeRequestError({ statusCode: 502, data: { errors: ['Backend unreachable'] } })).toEqual({ kind: 'unreachable', messages: ['Backend unreachable'] })
  })

  it('lists the backend validation errors of a 400', () => {
    expect(describeRequestError({ statusCode: 400, data: { errors: ['tasks[0].estimation: This value should not be null.'] } }))
      .toEqual({ kind: 'invalid', messages: ['tasks[0].estimation: This value should not be null.'] })
  })

  it('falls back to the error message for anything else', () => {
    expect(describeRequestError({ statusCode: 500, message: 'Internal Server Error' })).toEqual({ kind: 'other', messages: ['Internal Server Error'] })
    expect(describeRequestError(undefined)).toEqual({ kind: 'other', messages: ['Unexpected error'] })
  })
})

describe('dataset text', () => {
  it('reports each list that is not JSON', () => {
    const parsed = parseDatasetText('[', '{')
    expect(parsed.ok).toBe(false)
    expect(!parsed.ok && parsed.errors.map(e => e.split(':')[0])).toEqual(['Employees', 'Tasks'])
  })

  it('compares datasets regardless of formatting', () => {
    const dataset = { employees: [{ employeeId: 1, skillLevel: 1, hourlyRate: 10 }], tasks: [] }
    expect(isSameDataset('[ {"employeeId":1, "skillLevel":1, "hourlyRate":10} ]', ' [ ] ', dataset)).toBe(true)
    expect(isSameDataset('[{"employeeId":1,"skillLevel":1,"hourlyRate":11}]', '[]', dataset)).toBe(false)
  })
})
