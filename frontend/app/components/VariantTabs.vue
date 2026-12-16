<script setup lang="ts">
import type { Variant } from '#shared/types/api'

const variant = defineModel<Variant>({ required: true })

const tabs: { value: Variant, label: string, hint: string }[] = [
  { value: 'cost', label: 'Min Cost', hint: 'Lowest total cost' },
  { value: 'makespan', label: 'Min Makespan', hint: 'Earliest completion' },
]
</script>

<template>
  <div role="tablist" aria-label="Variant" class="inline-flex rounded-lg bg-slate-200 p-1">
    <button
      v-for="tab in tabs"
      :key="tab.value"
      type="button"
      role="tab"
      :aria-selected="variant === tab.value"
      :title="tab.hint"
      class="rounded-md px-4 py-1.5 text-sm font-medium transition"
      :class="variant === tab.value ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
      @click="variant = tab.value"
    >
      {{ tab.label }}
    </button>
  </div>
</template>
