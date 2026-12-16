<script setup lang="ts">
import type { EmployeeOption } from '~/composables/useSolutionView'
import type { ExactCost } from '~/utils/money'
import type { AssignmentRow } from '~/utils/solution'

defineProps<{
  rows: AssignmentRow[]
  totalCost: ExactCost
  employeeOptions: EmployeeOption[]
}>()

const employeeFilter = defineModel<number | null>('employeeFilter', { required: true })
</script>

<template>
  <CollapsibleSection title="Assignments">
    <div class="flex justify-end border-b border-slate-100 px-4 py-3">
      <label class="flex items-center gap-2 text-sm text-slate-600">
        Employee
        <select
          v-model="employeeFilter"
          class="rounded-md border border-slate-300 bg-white px-2 py-1 text-sm text-slate-900"
        >
          <option :value="null">All employees</option>
          <option v-for="option in employeeOptions" :key="option.id" :value="option.id">{{ option.label }}</option>
        </select>
      </label>
    </div>

    <p v-if="rows.length === 0" class="p-6 text-center text-sm text-slate-500">
      <template v-if="employeeFilter !== null">Employee #{{ employeeFilter }} has no tasks in this variant.</template>
      <template v-else>The dataset has no tasks.</template>
    </p>

    <div v-else class="max-h-[28rem] overflow-auto">
      <table class="w-full text-sm tabular-nums">
        <thead class="sticky top-0 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <tr>
            <th class="px-4 py-2 font-medium">Task</th>
            <th class="px-4 py-2 text-right font-medium">Required skill</th>
            <th class="px-4 py-2 text-right font-medium">Duration</th>
            <th class="px-4 py-2 font-medium">Employee</th>
            <th class="px-4 py-2 text-right font-medium">Employee skill</th>
            <th class="px-4 py-2 text-right font-medium">Hourly rate</th>
            <th class="px-4 py-2 text-right font-medium">Task cost</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.taskId" class="border-t border-slate-100 hover:bg-slate-50">
            <td class="px-4 py-1.5">#{{ row.taskId }}</td>
            <td class="px-4 py-1.5 text-right">{{ row.requiredSkill }}</td>
            <td class="px-4 py-1.5 text-right">{{ formatDuration(row.hours) }}</td>
            <td class="px-4 py-1.5">#{{ row.employeeId }}</td>
            <td class="px-4 py-1.5 text-right">{{ row.employeeSkill }}</td>
            <td class="px-4 py-1.5 text-right">{{ formatMoney(row.hourlyRate) }}</td>
            <td class="px-4 py-1.5 text-right">{{ formatExactCost(row.taskCost) }}</td>
          </tr>
        </tbody>
        <tfoot class="sticky bottom-0 bg-slate-50 font-medium">
          <tr class="border-t border-slate-200">
            <td class="px-4 py-2" colspan="6">{{ rows.length }} task{{ rows.length === 1 ? '' : 's' }}</td>
            <td class="px-4 py-2 text-right">{{ formatExactCost(totalCost) }}</td>
          </tr>
        </tfoot>
      </table>
    </div>
  </CollapsibleSection>
</template>
