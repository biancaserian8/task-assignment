<script setup lang="ts">
import type { RequestError } from '~/utils/requestError'

const props = defineProps<{ error: RequestError, retryable?: boolean }>()
defineEmits<{ retry: [] }>()

const title = computed(() => ({
  unreachable: 'The backend is unreachable',
  invalid: 'The dataset is invalid',
  other: 'Something went wrong',
})[props.error.kind])
</script>

<template>
  <section role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">
    <div class="flex items-start justify-between gap-4">
      <div>
        <h2 class="font-semibold">{{ title }}</h2>
        <ul class="mt-1 list-inside list-disc space-y-0.5 font-mono text-xs">
          <li v-for="message in error.messages" :key="message">{{ message }}</li>
        </ul>
      </div>
      <button
        v-if="retryable"
        type="button"
        class="shrink-0 rounded-md bg-rose-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-rose-700"
        @click="$emit('retry')"
      >
        Retry
      </button>
    </div>
  </section>
</template>
