/**
 * Exact money arithmetic. Rates and durations have at most 2 decimals, so a task cost is an exact
 * integer in cents × centi-hours, as in the backend. Sums of up to 200 such costs can pass
 * Number.MAX_SAFE_INTEGER, hence bigint. Rounding happens only for display.
 */

/** A cost in cents × centi-hours. Divide by 10 000 for currency units. */
export type ExactCost = bigint

export function toHundredths(value: number): bigint {
  return BigInt(Math.round(value * 100))
}

/** The task cost: hourly rate × duration. */
export function taskCost(hourlyRate: number, hours: number): ExactCost {
  return toHundredths(hourlyRate) * toHundredths(hours)
}

/** Rounds to whole cents, half up, as the backend does. Costs are never negative. */
export function toCents(cost: ExactCost): bigint {
  return (cost + 50n) / 100n
}

const moneyFormat = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const wholeFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 })
const percentFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 1, signDisplay: 'exceptZero' })
const signedFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 2, signDisplay: 'exceptZero' })

/** Formats an amount already rounded to cents, such as the backend's totalCost: 17460 → "17,460.00". */
export function formatMoney(amount: number): string {
  return moneyFormat.format(amount)
}

export function formatExactCost(cost: ExactCost): string {
  return formatMoney(Number(toCents(cost)) / 100)
}

/**
 * Formats decimal hours for reading: 1.5 → "1 h 30 min", 0.25 → "15 min", 0.33 → "19 min 48 s".
 * Calculations stay in decimal hours; this only changes what is shown.
 */
export function formatDuration(hours: number): string {
  const totalSeconds = Math.round(Math.abs(hours) * 3600)
  const h = Math.floor(totalSeconds / 3600)
  const min = Math.floor((totalSeconds % 3600) / 60)
  const s = totalSeconds % 60

  const parts = [
    h > 0 ? `${wholeFormat.format(h)} h` : '',
    min > 0 ? `${min} min` : '',
    s > 0 ? `${s} s` : '',
  ].filter(Boolean)

  return parts.length > 0 ? parts.join(' ') : '0 h'
}

/** A duration difference with its sign: -40 → "−40 h", 1.5 → "+1 h 30 min". */
export function formatSignedDuration(hours: number): string {
  if (Math.round(hours * 3600) === 0) {
    return '0 h'
  }
  return `${hours > 0 ? '+' : '−'}${formatDuration(hours)}`
}

export function formatSigned(value: number): string {
  return signedFormat.format(value)
}

export function formatPercent(value: number): string {
  return `${percentFormat.format(value)} %`
}
