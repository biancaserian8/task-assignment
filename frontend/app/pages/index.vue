<script setup lang="ts">
import { datasetToText, isSameDataset, parseDatasetText } from '~/utils/datasetText'

useHead({ title: 'Task Assignment' })

const {
  sample, mock, initialPending, initialError, reloadInitial,
  solved, running, runError, run, retry,
} = await useTaskAssignment()

const employeeIds = computed(() => solved.value?.dataset.employees.map(e => e.employeeId) ?? [])
const { variant, employeeFilter } = useDashboardQuery(employeeIds)

const view = useSolutionView(solved, variant, employeeFilter)

// ---- Dataset editor
const employeesText = ref('')
const tasksText = ref('')
const parseErrors = ref<string[]>([])

function resetEditor(): void {
  if (sample.value) {
    employeesText.value = datasetToText(sample.value.employees)
    tasksText.value = datasetToText(sample.value.tasks)
    parseErrors.value = []
  }
}
watch(sample, resetEditor, { immediate: true })

const edited = computed(() => sample.value !== null && !isSameDataset(employeesText.value, tasksText.value, sample.value))

/** The editor holds a dataset other than the one the results are for. */
const stale = computed(() => {
  const current = solved.value
  return current !== null && !running.value && !isSameDataset(employeesText.value, tasksText.value, current.dataset)
})

async function runEditedDataset(): Promise<void> {
  const parsed = parseDatasetText(employeesText.value, tasksText.value)
  if (!parsed.ok) {
    parseErrors.value = parsed.errors
    return
  }
  parseErrors.value = []
  await run(parsed.body, !edited.value)
}
</script>

<template>
  <main class="min-h-screen bg-slate-100 text-slate-900">
    <div class="mx-auto max-w-6xl space-y-6 px-4 py-8">
      <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold">Task Assignment</h1>
          <p class="text-sm text-slate-500">Minimum total cost and minimum makespan, side by side.</p>
        </div>
        <span v-if="mock" class="rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-900">Mock mode</span>
      </header>

      <div v-if="initialPending" class="space-y-4" aria-busy="true" aria-label="Loading">
        <div class="h-14 animate-pulse rounded-xl bg-white" />
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
          <div v-for="n in 4" :key="n" class="h-24 animate-pulse rounded-xl bg-white" />
        </div>
        <div class="h-64 animate-pulse rounded-xl bg-white" />
      </div>

      <RequestErrorNotice v-else-if="initialError" :error="initialError" retryable @retry="reloadInitial" />

      <template v-else-if="solved">
        <DatasetPanel
          v-model:employees-text="employeesText"
          v-model:tasks-text="tasksText"
          :mock="mock"
          :running="running"
          :edited="edited"
          :parse-errors="parseErrors"
          @run="runEditedDataset"
          @reset="resetEditor"
        />

        <RequestErrorNotice v-if="runError" :error="runError" :retryable="runError.kind === 'unreachable'" @retry="retry" />

        <p class="text-sm text-slate-500">
          Results for the <strong class="font-medium text-slate-700">{{ solved.isSample ? 'sample dataset' : 'edited dataset' }}</strong>
          <template v-if="stale"> · the dataset was edited since; press Run to update.</template>
        </p>

        <div class="space-y-6 transition-opacity" :class="{ 'pointer-events-none opacity-50': running }" :aria-busy="running">
          <InfeasibleNotice v-if="!view.feasible.value" :task-ids="view.unassignableTaskIds.value" />

          <template v-else>
            <ComparisonPanel v-if="view.comparison.value" :comparison="view.comparison.value" />

            <VariantTabs v-model="variant" />

            <SummaryCards v-if="view.summary.value" :summary="view.summary.value" />

            <AssignmentsTable
              v-model:employee-filter="employeeFilter"
              :rows="view.filteredRows.value"
              :total-cost="view.filteredTotalCost.value"
              :employee-options="view.employeeOptions.value"
            />

            <div v-if="view.solution.value" class="grid gap-6">
              <WorkloadChart :bars="view.bars.value" :makespan="view.solution.value.makespan" />
              <TimelineChart :rows="view.timeline.value" :makespan="view.solution.value.makespan" />
            </div>
          </template>
        </div>
      </template>
    </div>
  </main>
</template>
