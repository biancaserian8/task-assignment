<script setup lang="ts">
const props = defineProps<{
  summary: {
    totalCost: number
    makespan: number
    taskCount: number
    busyEmployeeCount: number
    employeeCount: number
    lowerBound: number | null
    optimal: boolean | null
  }
}>()

/** Explains the lower bound for the case at hand: equal to the makespan, proven optimal with a gap, or not proven. */
const lowerBoundHint = computed(() => {
  const { makespan, lowerBound, optimal } = props.summary
  if (lowerBound === null) {
    return null
  }
  const intro = `No assignment can finish before ${formatDuration(lowerBound)}: that is the time if the work could be shared out perfectly. Tasks cannot be split, so the real best can be later.`
  if (lowerBound === makespan) {
    return `${intro} This makespan equals the lower bound, so it is the best possible.`
  }
  if (optimal) {
    return `${intro} The search checked every assignment that could beat ${formatDuration(makespan)} and found none, so this makespan is the best possible.`
  }
  return `${intro} The search stopped at its step limit before it could finish, so the best possible makespan is between ${formatDuration(lowerBound)} and ${formatDuration(makespan)}.`
})
</script>

<template>
  <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
      <dt class="text-sm text-slate-500">Total cost</dt>
      <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ formatMoney(summary.totalCost) }}</dd>
    </div>
    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
      <dt class="text-sm text-slate-500">Makespan</dt>
      <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ formatDuration(summary.makespan) }}</dd>
      <dd v-if="summary.lowerBound !== null" class="mt-1 flex items-center gap-1 text-xs" :class="summary.optimal ? 'text-emerald-700' : 'text-amber-700'">
        {{ summary.optimal ? 'Proven optimal' : 'Not proven optimal' }} · lower bound {{ formatDuration(summary.lowerBound) }}
        <span class="group/hint relative inline-flex">
          <button
            type="button"
            class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-slate-200 text-[10px] font-semibold text-slate-600 hover:bg-slate-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500"
            aria-label="What is the lower bound?"
            aria-describedby="lower-bound-hint"
          >
            i
          </button>
          <span
            id="lower-bound-hint"
            role="tooltip"
            class="invisible absolute top-full left-1/2 z-10 mt-2 w-72 -translate-x-1/2 rounded-lg bg-slate-900 p-3 text-xs leading-relaxed font-normal text-white opacity-0 shadow-lg transition-opacity group-hover/hint:visible group-hover/hint:opacity-100 group-focus-within/hint:visible group-focus-within/hint:opacity-100"
          >
            {{ lowerBoundHint }}
          </span>
        </span>
      </dd>
    </div>
    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
      <dt class="text-sm text-slate-500">Tasks</dt>
      <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ summary.taskCount }}</dd>
    </div>
    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
      <dt class="text-sm text-slate-500">Busy employees</dt>
      <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">
        {{ summary.busyEmployeeCount }}
        <span class="text-base font-normal text-slate-500">of {{ summary.employeeCount }}</span>
      </dd>
    </div>
  </dl>
</template>
