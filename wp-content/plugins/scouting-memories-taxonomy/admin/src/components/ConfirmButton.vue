<script setup lang="ts">
import {
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogOverlay,
  AlertDialogPortal,
  AlertDialogRoot,
  AlertDialogTitle,
  AlertDialogTrigger,
} from 'reka-ui';

// A button that asks "are you sure?" in plain words before it does anything.
defineProps<{ label: string; title: string; text: string; confirm: string; kind?: 'primary' | 'danger'; disabled?: boolean }>();
defineEmits<{ confirmed: [] }>();
</script>

<template>
  <AlertDialogRoot>
    <AlertDialogTrigger as-child>
      <button
        type="button"
        class="smt-btn"
        :class="{ 'smt-btn-primary': kind === 'primary', 'smt-btn-danger': kind === 'danger' }"
        :disabled="disabled"
      >
        <slot />{{ label }}
      </button>
    </AlertDialogTrigger>
    <AlertDialogPortal>
      <AlertDialogOverlay class="fixed inset-0 z-[100000] bg-black/40" />
      <AlertDialogContent
        class="smt-app fixed top-1/2 left-1/2 z-[100001] w-[min(92vw,28rem)] -translate-x-1/2 -translate-y-1/2 rounded-lg bg-white p-5 text-sm text-slate-900 shadow-xl"
      >
        <AlertDialogTitle class="mb-2 text-base font-semibold">{{ title }}</AlertDialogTitle>
        <AlertDialogDescription class="mb-4">{{ text }}</AlertDialogDescription>
        <div class="flex justify-end gap-2">
          <AlertDialogCancel class="smt-btn">Cancel</AlertDialogCancel>
          <AlertDialogAction class="smt-btn smt-btn-primary" @click="$emit('confirmed')">{{ confirm }}</AlertDialogAction>
        </div>
      </AlertDialogContent>
    </AlertDialogPortal>
  </AlertDialogRoot>
</template>
