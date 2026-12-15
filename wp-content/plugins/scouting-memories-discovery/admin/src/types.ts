/** One collection, as the dashboard page hands it over. */
export interface TreeNode {
  id: number;
  parent: number;
  title: string;
  live: boolean;
  status: string;
  kind: string;
  editUrl: string;
}

/** Everything the page hands over: the collections and every word the screen shows. */
export interface TreeData {
  field: string;
  maxDepth: number;
  nodes: TreeNode[];
  text: Record<string, string>;
}

/** Where a dragged collection would land on the row under the pointer. */
export type DropPlace = 'before' | 'inside';
