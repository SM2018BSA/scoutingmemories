import type { InjectionKey, Ref } from 'vue';
import type { DropPlace, TreeNode } from './types';

/** What the tree hands to each of its branches. */
export interface TreeStore {
  nodes: Ref<TreeNode[]>;
  text: Record<string, string>;
  maxDepth: number;
  dragId: Ref<number>;
  over: Ref<{ id: number; place: DropPlace } | null>;
  act: (what: 'up' | 'down' | 'in' | 'out', id: number) => void;
  canMoveIn: (id: number) => boolean;
  startDrag: (id: number, event: DragEvent) => void;
  endDrag: () => void;
  dragOver: (id: number, event: DragEvent) => void;
  dropOn: (id: number) => void;
}

export const treeKey: InjectionKey<TreeStore> = Symbol('smd-tree');
