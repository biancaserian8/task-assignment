<script setup lang="ts">
const employeesText = defineModel<string>('employeesText', { required: true })
const tasksText = defineModel<string>('tasksText', { required: true })

defineProps<{
  mock: boolean
  running: boolean
  edited: boolean
  parseErrors: string[]
}>()

defineEmits<{ run: [], reset: [] }>()

type Field = 'employees' | 'tasks'
const fields: { key: Field, label: string }[] = [
  { key: 'employees', label: 'Employees' },
  { key: 'tasks', label: 'Tasks' },
]

function textOf(field: Field): string {
  return field === 'employees' ? employeesText.value : tasksText.value
}

function setText(field: Field, text: string): void {
  if (field === 'employees') {
    employeesText.value = text
  }
  else {
    tasksText.value = text
  }
}

async function loadFile(event: Event, field: Field): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (file) {
    setText(field, await file.text())
  }
  input.value = ''
}
</script>

<template>
  <CollapsibleSection title="Dataset">
    <template #badge>
      <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="edited ? 'bg-sky-100 text-sky-800' : 'bg-slate-100 text-slate-600'">
        {{ edited ? 'Edited dataset' : 'Sample dataset' }}
      </span>
    </template>
    <template #aside>
      <span class="text-xs text-slate-500 group-open/section:hidden">Show the employees and tasks</span>
      <span class="hidden text-xs text-slate-500 group-open/section:inline">Hide</span>
    </template>

    <div class="space-y-4 p-4">
      <p v-if="mock" class="rounded-md bg-amber-50 p-3 text-sm text-amber-900">
        Mock mode: results are fixed to the sample dataset, so editing is disabled.
      </p>

      <div class="grid gap-4 lg:grid-cols-2">
        <div v-for="field in fields" :key="field.key" class="space-y-1">
          <span class="flex items-center justify-between text-sm font-medium text-slate-700">
            {{ field.label }} (JSON)
            <label v-if="!mock" class="cursor-pointer text-xs font-normal text-sky-700 hover:underline">
              <input type="file" accept="application/json,.json" class="sr-only" @change="loadFile($event, field.key)">
              Upload file
            </label>
          </span>
          <textarea
            :value="textOf(field.key)"
            :readonly="mock"
            :aria-label="`${field.label} (JSON)`"
            spellcheck="false"
            rows="12"
            class="w-full rounded-md border border-slate-300 p-2 font-mono text-xs text-slate-800 read-only:bg-slate-50 read-only:text-slate-500"
            @input="setText(field.key, ($event.target as HTMLTextAreaElement).value)"
          />
        </div>
      </div>

      <ul v-if="parseErrors.length > 0" class="space-y-0.5 text-sm text-rose-700">
        <li v-for="error in parseErrors" :key="error">{{ error }}</li>
      </ul>

      <div class="flex gap-3">
        <button
          type="button"
          :disabled="mock || running"
          class="rounded-md bg-slate-900 px-4 py-1.5 text-sm font-medium text-white hover:bg-slate-700 disabled:cursor-not-allowed disabled:opacity-40"
          @click="$emit('run')"
        >
          {{ running ? 'Running…' : 'Run' }}
        </button>
        <button
          type="button"
          :disabled="mock || running"
          class="rounded-md px-4 py-1.5 text-sm font-medium text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
          @click="$emit('reset')"
        >
          Reset to sample
        </button>
      </div>
    </div>
  </CollapsibleSection>
</template>
