<script setup lang="ts">
import type { TimelineRow } from '~/utils/solution'

const props = defineProps<{
  rows: TimelineRow[]
  makespan: number
}>()

const ticks = computed(() => [0, 0.25, 0.5, 0.75, 1].map(f => ({ percent: f * 100, hours: f * props.makespan })))
</script>

<template>
  <CollapsibleSection title="Timeline">
    <div class="p-4">
      <p class="text-xs text-slate-500">Everyone starts at 0 h; each employee's tasks run back to back, in task ID order.</p>

      <div class="mt-4 space-y-1.5">
        <div v-for="row in rows" :key="row.employeeId" class="grid grid-cols-[5rem_1fr] items-center gap-3 text-sm">
          <span :class="{ 'font-semibold text-amber-700': row.state === 'bottleneck', 'text-slate-400': row.state === 'idle', 'text-slate-700': row.state === 'busy' }">
            #{{ row.employeeId }}
          </span>
          <div class="relative h-6 rounded bg-slate-50">
            <div
              v-for="block in row.blocks"
              :key="block.taskId"
              class="absolute inset-y-0 overflow-hidden rounded-sm border border-white text-[10px] leading-6 text-white"
              :class="row.state === 'bottleneck' ? 'bg-amber-500' : 'bg-sky-500'"
              :style="{ left: `${block.leftPercent}%`, width: `${block.widthPercent}%` }"
              :title="`Task #${block.taskId}: ${formatDuration(block.start)} – ${formatDuration(block.start + block.hours)} (${formatDuration(block.hours)})`"
            >
              <span class="px-1">{{ block.taskId }}</span>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-[5rem_1fr] gap-3">
          <span />
          <div class="relative h-4 text-[10px] text-slate-400 tabular-nums">
            <span
              v-for="tick in ticks"
              :key="tick.percent"
              class="absolute -translate-x-1/2 first:translate-x-0 last:-translate-x-full"
              :style="{ left: `${tick.percent}%` }"
            >{{ formatDuration(tick.hours) }}</span>
          </div>
        </div>
      </div>
    </div>
  </CollapsibleSection>
</template>
