/**
 * Compile-time check that the backend-generated fixtures in data/ fit the API types.
 * `npm run typecheck` fails here when the backend renames, removes or retypes a field.
 * The backend's ResponseFixturesTest keeps the fixtures equal to its live output (docs/adr/0002).
 * Nothing imports this file at runtime.
 */
import type { ApiErrorBody, FeasibleResponse, InfeasibleResponse } from '../types/api'
import mockResults from '../../../data/mock-results.json'
import infeasible from '../../../data/fixtures/infeasible.json'
import validationError from '../../../data/fixtures/validation-error.json'

/**
 * TypeScript types an imported JSON string as `string`, never as a literal such as 'feasible',
 * so literal unions are widened before the comparison. test/unit/contract.test.ts checks the literals.
 */
type Widen<T> =
  T extends string ? string
    : T extends readonly (infer U)[] ? Widen<U>[]
      : T extends object ? { [K in keyof T]: Widen<T[K]> }
        : T

export const checks = [
  mockResults satisfies Widen<FeasibleResponse>,
  infeasible satisfies Widen<InfeasibleResponse>,
  validationError satisfies Widen<ApiErrorBody>,
]
