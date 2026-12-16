import type { Ref } from 'vue'
import type { Variant } from '#shared/types/api'
import { parseEmployeeFilter, parseVariant } from '~/utils/solution'

/** The selected variant (?variant=cost|makespan) and employee filter (?employee=3), kept in the URL. */
export function useDashboardQuery(employeeIds: Ref<number[]>) {
  const route = useRoute()
  const router = useRouter()

  const setQuery = (key: string, value: string | undefined) =>
    router.replace({ query: { ...route.query, [key]: value } })

  const variant = computed<Variant>({
    get: () => parseVariant(route.query.variant),
    set: value => setQuery('variant', value),
  })

  const employeeFilter = computed<number | null>({
    get: () => parseEmployeeFilter(route.query.employee, employeeIds.value),
    set: value => setQuery('employee', value === null ? undefined : String(value)),
  })

  return { variant, employeeFilter }
}
