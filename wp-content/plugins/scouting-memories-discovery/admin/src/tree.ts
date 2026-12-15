import type { DropPlace, TreeNode } from './types';

/*
 * The collection tree as a flat list. A collection's parent says where it sits; the order of
 * the list says in what order collections with the same parent show. Every function here
 * gives back a new list (or null when the move cannot be made) and changes nothing it was given.
 */

export function childrenOf(nodes: TreeNode[], parent: number): TreeNode[] {
  return nodes.filter((node) => node.parent === parent);
}

/** The list in the order the tree shows it: each collection followed by what sits under it. */
export function flatten(nodes: TreeNode[], parent = 0, out: TreeNode[] = [], level = 0): TreeNode[] {
  if (level > nodes.length) {
    return out;
  }
  for (const node of childrenOf(nodes, parent)) {
    out.push(node);
    flatten(nodes, node.id, out, level + 1);
  }
  return out;
}

function find(nodes: TreeNode[], id: number): TreeNode | undefined {
  return nodes.find((node) => node.id === id);
}

/** 1 for a collection on the top level, 2 for one under it, and so on. */
export function depthOf(nodes: TreeNode[], id: number): number {
  let depth = 0;
  let node = find(nodes, id);
  while (node && depth <= nodes.length) {
    depth++;
    node = node.parent ? find(nodes, node.parent) : undefined;
  }
  return depth;
}

/** 1 for a collection with nothing under it, 2 when collections sit under it, and so on. */
export function heightOf(nodes: TreeNode[], id: number, level = 0): number {
  if (level > nodes.length) {
    return 1;
  }
  return 1 + Math.max(0, ...childrenOf(nodes, id).map((child) => heightOf(nodes, child.id, level + 1)));
}

/** True when the collection is the other one, or sits somewhere under it. */
export function isInside(nodes: TreeNode[], id: number, other: number): boolean {
  let node = find(nodes, id);
  let steps = 0;
  while (node && steps <= nodes.length) {
    if (node.id === other) {
      return true;
    }
    node = node.parent ? find(nodes, node.parent) : undefined;
    steps++;
  }
  return false;
}

function without(nodes: TreeNode[], id: number): TreeNode[] {
  return nodes.filter((node) => node.id !== id);
}

/** Swaps a collection with the one before it (step -1) or after it (step 1) in the same place. */
function swap(nodes: TreeNode[], id: number, step: -1 | 1): TreeNode[] | null {
  const node = find(nodes, id);
  if (!node) {
    return null;
  }
  const siblings = childrenOf(nodes, node.parent);
  const other = siblings[siblings.indexOf(node) + step];
  if (!other) {
    return null;
  }
  const list = [...nodes];
  const a = list.indexOf(node);
  const b = list.indexOf(other);
  [list[a], list[b]] = [list[b], list[a]];
  return flatten(list);
}

export function moveUp(nodes: TreeNode[], id: number): TreeNode[] | null {
  return swap(nodes, id, -1);
}

export function moveDown(nodes: TreeNode[], id: number): TreeNode[] | null {
  return swap(nodes, id, 1);
}

/** Places a collection under the one just above it, as the last one there. */
export function moveIn(nodes: TreeNode[], id: number, maxDepth: number): TreeNode[] | null {
  const node = find(nodes, id);
  if (!node) {
    return null;
  }
  const siblings = childrenOf(nodes, node.parent);
  const above = siblings[siblings.indexOf(node) - 1];
  if (!above || depthOf(nodes, above.id) + heightOf(nodes, id) > maxDepth) {
    return null;
  }
  return flatten([...without(nodes, id), { ...node, parent: above.id }]);
}

/** Places a collection one level out, straight after the collection it sat under. */
export function moveOut(nodes: TreeNode[], id: number): TreeNode[] | null {
  const node = find(nodes, id);
  const parent = node && node.parent ? find(nodes, node.parent) : undefined;
  if (!node || !parent) {
    return null;
  }
  const list = without(nodes, id);
  list.splice(list.indexOf(parent) + 1, 0, { ...node, parent: parent.parent });
  return flatten(list);
}

/**
 * Drops a collection on another: before it (same place, just ahead of it) or inside it (under
 * it, as the last one there). A target of 0 means the end of the top level.
 */
export function drop(nodes: TreeNode[], id: number, target: number, place: DropPlace, maxDepth: number): TreeNode[] | null {
  const node = find(nodes, id);
  if (!node) {
    return null;
  }
  if (target === 0) {
    return flatten([...without(nodes, id), { ...node, parent: 0 }]);
  }
  const onto = find(nodes, target);
  // A collection cannot be put on itself or under something that sits under it.
  if (!onto || isInside(nodes, target, id)) {
    return null;
  }
  const height = heightOf(nodes, id);
  if (place === 'inside') {
    if (depthOf(nodes, target) + height > maxDepth) {
      return null;
    }
    return flatten([...without(nodes, id), { ...node, parent: target }]);
  }
  if (depthOf(nodes, target) - 1 + height > maxDepth) {
    return null;
  }
  const list = without(nodes, id);
  list.splice(list.indexOf(onto), 0, { ...node, parent: onto.parent });
  return flatten(list);
}

/** What is sent when the tree is saved: every collection, in order, with its parent. */
export function serialize(nodes: TreeNode[]): string {
  return JSON.stringify(flatten(nodes).map((node) => ({ id: node.id, parent: node.parent })));
}
