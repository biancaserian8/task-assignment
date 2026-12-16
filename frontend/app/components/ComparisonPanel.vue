<script setup lang="ts">
import type { VariantDifference } from '~/utils/solution'

defineProps<{
  comparison: { totalCost: VariantDifference, makespan: VariantDifference }
}>()
</script>

<template>
  <section class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
    <h2 class="text-sm font-semibold text-slate-900">Variants compared</h2>
    <table class="mt-3 w-full text-sm">
      <thead class="text-left text-slate-500">
        <tr>
          <th class="py-1 font-normal" />
          <th class="py-1 text-right font-normal">Min Cost</th>
          <th class="py-1 text-right font-normal">Min Makespan</th>
          <th class="py-1 text-right font-normal">Difference</th>
        </tr>
      </thead>
      <tbody class="tabular-nums">
        <tr class="border-t border-slate-100">
          <th class="py-1.5 text-left font-medium text-slate-700">Total cost</th>
          <td class="py-1.5 text-right">{{ formatMoney(comparison.totalCost.cost) }}</td>
          <td class="py-1.5 text-right">{{ formatMoney(comparison.totalCost.makespan) }}</td>
          <td class="py-1.5 text-right font-medium" :class="comparison.totalCost.difference > 0 ? 'text-rose-700' : 'text-emerald-700'">
            {{ formatSigned(comparison.totalCost.difference) }}
            <span v-if="comparison.totalCost.percent !== null" class="font-normal text-slate-500">({{ formatPercent(comparison.totalCost.percent) }})</span>
          </td>
        </tr>
        <tr class="border-t border-slate-100">
          <th class="py-1.5 text-left font-medium text-slate-700">Makespan</th>
          <td class="py-1.5 text-right">{{ formatDuration(comparison.makespan.cost) }}</td>
          <td class="py-1.5 text-right">{{ formatDuration(comparison.makespan.makespan) }}</td>
          <td class="py-1.5 text-right font-medium" :class="comparison.makespan.difference < 0 ? 'text-emerald-700' : 'text-slate-700'">
            {{ formatSignedDuration(comparison.makespan.difference) }}
            <span v-if="comparison.makespan.percent !== null" class="font-normal text-slate-500">({{ formatPercent(comparison.makespan.percent) }})</span>
          </td>
        </tr>
      </tbody>
    </table>
    <p class="mt-2 text-xs text-slate-500">Difference: Min Makespan minus Min Cost.</p>
  </section>
</template>
