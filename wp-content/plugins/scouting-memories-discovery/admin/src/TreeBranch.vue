<script setup lang="ts">
/*
 * One level of the tree: the collections that share a parent, each with its buttons, and
 * under each the same again for what sits under it.
 */
import { computed, inject } from 'vue';
import { treeKey } from './store';
import { childrenOf } from './tree';
import type { TreeNode } from './types';

const props = defineProps<{ parent: number; depth: number }>();

const tree = inject(treeKey)!;
const t = tree.text;

const items = computed(() => childrenOf(tree.nodes.value, props.parent));

function hasChildren(id: number): boolean {
  return tree.nodes.value.some((node) => node.parent === id);
}

/**
 * What a screen reader says for a button: the words on the button, then which collection it
 * moves ("Up: Summer Camp Memories"). The spoken name begins with the words that show, so
 * someone who speaks to their computer can say what they see.
 */
function label(key: string, node: TreeNode): string {
  return `${t[key] ?? ''}: ${node.title}`;
}

function rowClass(node: TreeNode): string {
  const over = tree.over.value;
  if (!over || over.id !== node.id) {
    return tree.dragId.value === node.id ? 'opacity-50' : '';
  }
  return over.place === 'before' ? 'smd-row-before' : 'smd-row-inside';
}
</script>

<template>
  <ul class="m-0 flex list-none flex-col gap-2 p-0" :class="depth > 1 ? 'mt-2 ml-4 border-l-2 border-slate-200 pl-4' : ''">
    <li v-for="(node, i) in items" :key="node.id" :data-smd-id="node.id">
      <div
        class="smd-row"
        :class="rowClass(node)"
        draggable="true"
        :title="tree.dragId.value && tree.over.value?.id === node.id ? (tree.over.value.place === 'before' ? t.dropBefore : t.dropInside) : undefined"
        @dragstart="tree.startDrag(node.id, $event)"
        @dragend="tree.endDrag()"
        @dragover="tree.dragOver(node.id, $event)"
        @drop.prevent="tree.dropOn(node.id)"
      >
        <svg aria-hidden="true" class="size-4 shrink-0 cursor-grab text-slate-400" viewBox="0 0 16 16" fill="currentColor">
          <circle cx="5" cy="3" r="1.5" /><circle cx="11" cy="3" r="1.5" />
          <circle cx="5" cy="8" r="1.5" /><circle cx="11" cy="8" r="1.5" />
          <circle cx="5" cy="13" r="1.5" /><circle cx="11" cy="13" r="1.5" />
        </svg>

        <span class="min-w-40 flex-1">
          <span class="block text-sm font-semibold" data-smd-title>{{ node.title }}</span>
          <span class="block text-xs text-slate-600">{{ node.kind }}</span>
        </span>

        <span v-if="!node.live" class="smd-badge">{{ node.status }}</span>

        <span class="flex flex-wrap gap-1.5">
          <button type="button" class="smd-btn" data-smd-act="up" :disabled="i === 0" :aria-label="label('up', node)" @click="tree.act('up', node.id)">{{ t.up }}</button>
          <button type="button" class="smd-btn" data-smd-act="down" :disabled="i === items.length - 1" :aria-label="label('down', node)" @click="tree.act('down', node.id)">{{ t.down }}</button>
          <button type="button" class="smd-btn" data-smd-act="in" :disabled="!tree.canMoveIn(node.id)" :aria-label="label('in', node)" @click="tree.act('in', node.id)">{{ t.in }}</button>
          <button type="button" class="smd-btn" data-smd-act="out" :disabled="node.parent === 0" :aria-label="label('out', node)" @click="tree.act('out', node.id)">{{ t.out }}</button>
          <a class="smd-btn" :href="node.editUrl" :aria-label="label('edit', node)">{{ t.edit }}</a>
        </span>
      </div>

      <TreeBranch v-if="hasChildren(node.id)" :parent="node.id" :depth="depth + 1" />
    </li>
  </ul>
</template>
