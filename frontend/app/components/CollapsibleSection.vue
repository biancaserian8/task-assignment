<script setup lang="ts">
withDefaults(defineProps<{ title: string, open?: boolean }>(), { open: false })
</script>

<template>
  <details :open="open" class="group/section rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
    <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-3 rounded-xl p-4 hover:bg-slate-50 [&::-webkit-details-marker]:hidden">
      <span class="flex items-center gap-2">
        <svg
          class="h-4 w-4 shrink-0 text-slate-500 transition-transform group-open/section:rotate-90"
          viewBox="0 0 20 20"
          fill="currentColor"
          aria-hidden="true"
        >
          <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.17 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
        </svg>
        <h2 class="text-sm font-semibold text-slate-900">{{ title }}</h2>
        <slot name="badge" />
      </span>
      <slot name="aside" />
    </summary>

    <div class="border-t border-slate-100">
      <slot />
    </div>
  </details>
</template>
