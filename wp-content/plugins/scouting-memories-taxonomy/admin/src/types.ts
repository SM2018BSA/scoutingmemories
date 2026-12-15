// The shapes the screens work with. They mirror contract 1.3.0 (sections 5.3, 5.4, 5.7).

export interface AnswerError {
  code: string;
  message: string;
}

export interface Answer {
  ok: boolean;
  errors: AnswerError[];
  [extra: string]: unknown;
}

export interface Evidence {
  field: string;
  page: number | null;
  offset: number;
  length: number;
  matched: string;
  snippet: string;
  role?: string;
  kind?: string;
  document?: number;
  // 'other_number': found through the plural or the singular of a name.
  form?: string;
}

export type Relationship = 'primary' | 'secondary' | 'incidental' | 'ambiguous';

export interface Result {
  result_id: number;
  job_id: number;
  post_id: number;
  entry_key: string;
  entry_name: string;
  entry_approved: boolean;
  rule_key: string;
  rule_version: number;
  score: number;
  relationship: Relationship;
  needs_review: boolean;
  reasons: string[];
  evidence: Evidence[];
  evidence_hidden?: boolean;
  matches: number;
  dry_run: boolean;
  review_status: string;
  batch_id: string;
  memory: { title: string; status: string; edit_url: string; view_url: string };
}

export interface EntryChoice {
  entry_key: string;
  canonical_name: string;
  domain: string;
  parent_entry_key: string;
  status: string;
  aliases: string[];
}

export interface Condition {
  type: string;
  field: string;
  value: string[];
  with?: string[];
  distance?: number;
  max_edits?: number;
  from?: number;
  to?: number;
}

export type ConditionGroup = 'all' | 'any' | 'none';

export interface Rule {
  rule_key: string;
  entry_key: string;
  version: number;
  status: 'draft' | 'validated' | 'retired';
  auto_apply: boolean;
  conditions: Record<ConditionGroup, Condition[]>;
  scoring: Record<string, number>;
  review: string;
}

export interface Job {
  job_id: number;
  mode: string;
  mode_label: string;
  dry_run: boolean;
  status: string;
  paused: boolean;
  total: number;
  done: number;
  failed: number;
  found: Record<string, number>;
  pending_results: number;
  problem: string;
  retrying: number;
  failed_posts: Record<string, string>;
  created_at: string;
  finished_at: string;
}

export interface AppSettings {
  rest: string;
  nonce: string;
  rights: Record<string, boolean>;
  modes: Record<string, string>;
  limits: { batch_size: number; preview_memories: number };
  pages: Record<string, string>;
}

declare global {
  interface Window {
    smtApp: AppSettings;
  }
}
