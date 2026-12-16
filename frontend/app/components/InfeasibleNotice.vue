<script setup lang="ts">
defineProps<{ taskIds: number[] }>()
</script>

<template>
  <section role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">
    <h2 class="font-semibold">No assignment is possible</h2>
    <p class="mt-1">
      No employee has the required skill level for
      {{ taskIds.length === 1 ? 'task' : 'tasks' }}
      <span class="font-medium tabular-nums">{{ taskIds.map(id => `#${id}`).join(', ') }}</span>.
      Both variants need every task to be assigned, so neither has a solution.
    </p>
  </section>
</template>
