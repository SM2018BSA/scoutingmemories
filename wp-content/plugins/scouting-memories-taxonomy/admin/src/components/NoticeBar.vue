<script setup lang="ts">
import { CircleAlert, CircleCheck, X } from 'lucide-vue-next';

// One line that says what just happened. role="status" has a screen reader read it out.
defineProps<{ message: string; ok: boolean }>();
defineEmits<{ close: [] }>();
</script>

<template>
  <div
    v-if="message"
    role="status"
    class="mb-3 flex items-start gap-2 rounded-md border px-3 py-2"
    :class="ok ? 'border-green-700 bg-green-50 text-green-900' : 'border-red-700 bg-red-50 text-red-900'"
  >
    <CircleCheck v-if="ok" class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
    <CircleAlert v-else class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
    <span class="grow">{{ message }}</span>
    <button type="button" class="cursor-pointer" aria-label="Close this message" @click="$emit('close')">
      <X class="size-4" aria-hidden="true" />
    </button>
  </div>
</template>
