import { describe, expect, it } from 'vitest'
import { formatDuration, formatExactCost, formatMoney, formatSignedDuration, taskCost, toCents } from '~/utils/money'

describe('task cost', () => {
  it('is the hourly rate times the duration, exact in cents × centi-hours', () => {
    expect(taskCost(100, 1.5)).toBe(10000n * 150n)
    expect(taskCost(0.1, 0.2)).toBe(200n)
  })

  it('does not suffer from float noise', () => {
    // 0.1 × 3 is 0.30000000000000004 as a float.
    expect(formatExactCost(taskCost(0.1, 3))).toBe('0.30')
  })

  it('stays exact past Number.MAX_SAFE_INTEGER', () => {
    const max = taskCost(1_000_000, 10_000)
    const sum = Array.from({ length: 200 }, () => max).reduce((a, b) => a + b, 0n)
    expect(sum > BigInt(Number.MAX_SAFE_INTEGER)).toBe(true)
    expect(formatExactCost(sum)).toBe('2,000,000,000,000.00')
  })
})

describe('rounding', () => {
  it('rounds to cents half up, as the backend does', () => {
    // 12.34 × 0.25 = 3.085 → 3.09
    expect(toCents(taskCost(12.34, 0.25))).toBe(309n)
    // 12.34 × 0.15 = 1.851 → 1.85
    expect(toCents(taskCost(12.34, 0.15))).toBe(185n)
  })

  it('formats with two decimals and thousands separators', () => {
    expect(formatMoney(17460)).toBe('17,460.00')
    expect(formatMoney(0.5)).toBe('0.50')
  })
})

describe('durations', () => {
  it('shows decimal hours as hours, minutes and seconds', () => {
    expect(formatDuration(1.5)).toBe('1 h 30 min')
    expect(formatDuration(0.25)).toBe('15 min')
    expect(formatDuration(2.1)).toBe('2 h 6 min')
    expect(formatDuration(51)).toBe('51 h')
    expect(formatDuration(0.33)).toBe('19 min 48 s')
    expect(formatDuration(0.01)).toBe('36 s')
    expect(formatDuration(0)).toBe('0 h')
    expect(formatDuration(10000)).toBe('10,000 h')
  })

  it('signs a difference of durations', () => {
    expect(formatSignedDuration(-40)).toBe('−40 h')
    expect(formatSignedDuration(1.5)).toBe('+1 h 30 min')
    expect(formatSignedDuration(0)).toBe('0 h')
  })
})
