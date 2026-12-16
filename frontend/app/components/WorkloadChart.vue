<script setup lang="ts">
import type { WorkloadBar } from '~/utils/solution'

defineProps<{
  bars: WorkloadBar[]
  makespan: number
}>()
</script>

<template>
  <CollapsibleSection title="Employee workload">
    <div class="p-4">
      <p class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
        <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-sm bg-amber-500" />Bottleneck (load = makespan)</span>
        <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-sm bg-sky-500" />Busy</span>
        <span class="flex items-center gap-1"><span class="inline-block h-2.5 w-2.5 rounded-sm bg-slate-200" />Idle</span>
      </p>

      <ul class="mt-4 space-y-2">
        <li
          v-for="bar in bars"
          :key="bar.employeeId"
          class="grid grid-cols-[5rem_1fr_7.5rem] items-center gap-3 text-sm"
          :class="bar.state === 'idle' ? 'text-slate-400' : 'text-slate-700'"
        >
          <span :class="bar.state === 'bottleneck' ? 'font-semibold text-amber-700' : ''">#{{ bar.employeeId }}</span>
          <div
            class="h-5 rounded bg-slate-100"
            role="img"
            :aria-label="`Employee ${bar.employeeId}: ${formatDuration(bar.load)} of ${formatDuration(makespan)}, ${bar.state}`"
          >
            <div
              class="h-full rounded"
              :class="{ 'bg-amber-500': bar.state === 'bottleneck', 'bg-sky-500': bar.state === 'busy' }"
              :style="{ width: `${bar.widthPercent}%` }"
            />
          </div>
          <span class="text-right tabular-nums">
            <template v-if="bar.state === 'idle'">idle</template>
            <template v-else>{{ formatDuration(bar.load) }}</template>
          </span>
        </li>
      </ul>
    </div>
  </CollapsibleSection>
</template>
