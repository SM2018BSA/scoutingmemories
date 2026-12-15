<script setup lang="ts">
/*
 * The Collection Tree screen: every collection in its place, moved with buttons or by
 * dragging. Nothing is saved from here: the arrangement is kept in a hidden field of the
 * page's own form, and the "Save the tree" button sends that form the ordinary way.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref } from 'vue';
import TreeBranch from './TreeBranch.vue';
import { treeKey } from './store';
import { drop, flatten, moveDown, moveIn, moveOut, moveUp, serialize } from './tree';
import type { DropPlace, TreeData, TreeNode } from './types';

const props = defineProps<{ data: TreeData }>();

const t = props.data.text;
const nodes = ref<TreeNode[]>(flatten(props.data.nodes));
const first = serialize(nodes.value);
const dragId = ref(0);
const over = ref<{ id: number; place: DropPlace } | null>(null);
const root = ref<HTMLElement | null>(null);

const json = computed(() => serialize(nodes.value));
const changed = computed(() => json.value !== first);

/** After a move the same button is found again, so the keyboard stays where it was. */
function refocus(id: number, what: string): void {
  void nextTick(() => {
    const row = root.value?.querySelector<HTMLElement>(`[data-smd-id="${id}"]`);
    const same = row?.querySelector<HTMLButtonElement>(`[data-smd-act="${what}"]`);
    const any = row?.querySelector<HTMLButtonElement>('button:not(:disabled)');
    (same && !same.disabled ? same : any)?.focus();
  });
}

function act(what: 'up' | 'down' | 'in' | 'out', id: number): void {
  const moved =
    what === 'up'
      ? moveUp(nodes.value, id)
      : what === 'down'
        ? moveDown(nodes.value, id)
        : what === 'in'
          ? moveIn(nodes.value, id, props.data.maxDepth)
          : moveOut(nodes.value, id);
  if (moved) {
    nodes.value = moved;
    refocus(id, what);
  }
}

function canMoveIn(id: number): boolean {
  return moveIn(nodes.value, id, props.data.maxDepth) !== null;
}

function startDrag(id: number, event: DragEvent): void {
  dragId.value = id;
  event.dataTransfer?.setData('text/plain', String(id));
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = 'move';
  }
}

function endDrag(): void {
  dragId.value = 0;
  over.value = null;
}

/** While dragging over a row: its upper half means "before it", its lower half "under it". */
function dragOver(id: number, event: DragEvent): void {
  if (!dragId.value) {
    return;
  }
  let place: DropPlace = 'before';
  if (id !== 0) {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    place = event.clientY - box.top < box.height / 2 ? 'before' : 'inside';
  }
  if (drop(nodes.value, dragId.value, id, place, props.data.maxDepth)) {
    event.preventDefault();
    over.value = { id, place };
  } else if (over.value?.id === id) {
    over.value = null;
  }
}

function dropOn(id: number): void {
  const place = over.value && over.value.id === id ? over.value.place : 'before';
  const moved = dragId.value ? drop(nodes.value, dragId.value, id, place, props.data.maxDepth) : null;
  if (moved) {
    nodes.value = moved;
  }
  endDrag();
}

function reset(): void {
  nodes.value = flatten(props.data.nodes);
}

provide(treeKey, { nodes, text: t, maxDepth: props.data.maxDepth, dragId, over, act, canMoveIn, startDrag, endDrag, dragOver, dropOn });

// Leaving the page with moves not saved: the browser asks first. Saving is not "leaving".
let saving = false;
function warn(event: BeforeUnloadEvent): void {
  if (changed.value && !saving) {
    event.preventDefault();
  }
}
function onSubmit(): void {
  saving = true;
}
onMounted(() => {
  window.addEventListener('beforeunload', warn);
  root.value?.closest('form')?.addEventListener('submit', onSubmit);
});
onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', warn);
  root.value?.closest('form')?.removeEventListener('submit', onSubmit);
});
</script>

<template>
  <div ref="root" class="smd-app max-w-4xl text-sm text-slate-900">
    <input type="hidden" :name="data.field" :value="json" />

    <p v-if="!nodes.length">{{ t.empty }}</p>

    <template v-else>
      <h2 class="mb-3 text-base font-semibold">{{ t.topLevel }}</h2>

      <TreeBranch :parent="0" :depth="1" />

      <div
        v-if="dragId"
        class="mt-2 rounded-md border-2 border-dashed border-slate-400 px-3 py-2 text-slate-700"
        :class="over && over.id === 0 ? 'smd-row-inside' : ''"
        @dragover="dragOver(0, $event)"
        @drop.prevent="dropOn(0)"
      >
        {{ t.dropEnd }}
      </div>

      <div class="mt-6 flex flex-wrap items-center gap-3">
        <button type="submit" class="smd-btn smd-btn-primary" :disabled="!changed">{{ t.save }}</button>
        <button type="button" class="smd-btn" :disabled="!changed" @click="reset">{{ t.undo }}</button>
        <p role="status" aria-live="polite" class="m-0 text-sm text-slate-700">{{ changed ? t.unsaved : t.saved }}</p>
      </div>
    </template>
  </div>
</template>
