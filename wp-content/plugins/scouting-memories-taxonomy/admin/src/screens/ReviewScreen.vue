<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import { Check, FolderInput, Pencil, RefreshCw, Tag, Undo2, X } from 'lucide-vue-next';
import type { EntryChoice, Relationship, Result } from '../types';
import { app, firstError, get, may, post } from '../api';
import { count as howMany, relationshipLabels } from '../labels';
import ConfirmButton from '../components/ConfirmButton.vue';
import NoticeBar from '../components/NoticeBar.vue';
import ResultCard from '../components/ResultCard.vue';

// Historian Review: the suggestions that wait, queue by queue. Approving files nothing;
// filing is its own button, for a person with the right to file. That button is there
// whichever queue is open and says how many approved results wait, so that a person who
// opens the page (it opens on "Suggested") finds it without knowing which queue to click.

const queues: Array<{ key: string; label: string; help: string }> = [
  { key: 'suggested', label: 'Suggested', help: 'Clear matches with nothing odd about them.' },
  { key: 'unknown', label: 'Unknown year', help: 'The memory names a year that has no entry in the dictionary.' },
  { key: 'ambiguous', label: 'Unclear', help: 'The same words fit more than one subject. Correct the result to say which.' },
  { key: 'date_conflict', label: 'Date conflicts', help: "The memory's own dates do not fit the subject's dates." },
  { key: 'fuzzy', label: 'Near-spelling', help: 'Found by allowing a misspelling, as PDF text often has. Check each one.' },
  { key: 'incidental', label: 'Passing mentions', help: 'The subject is only mentioned. These are never filed unless you correct them.' },
  { key: 'approved', label: 'Approved, not filed', help: 'A historian said yes. No memory is changed until these are filed.' },
];

const queue = ref('suggested');
const page = ref(1);
const perPage = 20;
const items = ref<Result[]>([]);
const total = ref(0);
const counts = ref<Record<string, number>>({});
const loading = ref(false);
const loaded = ref(false);
const busy = ref(false);
const ticked = ref<number[]>([]);
const notice = reactive({ message: '', ok: true });
const entries = ref<EntryChoice[]>([]);

const correcting = ref<Result | null>(null);
const correction = reactive({ entry_key: '', relationship: 'primary' as Relationship });
const naming = ref<Result | null>(null);
const word = reactive({ kind: 'alias', value: '' });

const pages = computed(() => Math.max(1, Math.ceil(total.value / perPage)));
const help = computed(() => queues.find((one) => one.key === queue.value)?.help ?? '');
const count = (key: string): number => (key === 'approved' ? counts.value.approved_unfiled : counts.value[key]) ?? 0;

// Filing: who may, how many approved results wait, and the words for both.
const mayFile = may('smt_apply_classifications');
const waiting = computed(() => count('approved'));
const fileLabel = computed(() => {
  if (waiting.value === 0) {
    return 'File the approved results';
  }
  return waiting.value === 1 ? 'File the 1 approved result' : `File the ${waiting.value} approved results`;
});
const nothingToFile = 'No approved result waits, so there is nothing to file.';
// What an empty queue says. When approved results wait it says what happens next, and who does it.
const empty = computed(() => {
  const nothing = 'Nothing waits in this queue.';
  if (queue.value === 'approved' || waiting.value === 0) {
    return nothing;
  }
  const wait = waiting.value === 1 ? '1 approved result waits to be filed' : `${waiting.value} approved results wait to be filed`;
  return mayFile
    ? `${nothing} ${wait}. To file them, click "${fileLabel.value}" above.`
    : `${nothing} ${wait}. An administrator or a manager files them: there is nothing more for you to do with them here.`;
});

function say(message: string, ok = true): void {
  notice.message = message;
  notice.ok = ok;
}

async function load(): Promise<void> {
  loading.value = true;
  const approved = queue.value === 'approved';
  const answer = await get('/results', {
    queue: approved ? 'all' : queue.value,
    review_status: approved ? 'approved' : 'pending',
    page: page.value,
    per_page: perPage,
  });
  loading.value = false;
  if (!answer.ok) {
    say(firstError(answer), false);
    return;
  }
  items.value = answer.items as Result[];
  total.value = answer.total as number;
  counts.value = answer.counts as Record<string, number>;
  ticked.value = [];
  loaded.value = true;
}

function show(key: string | number): void {
  queue.value = String(key);
  page.value = 1;
  void load();
}

async function act(path: string, body: Record<string, unknown>, done: string): Promise<boolean> {
  busy.value = true;
  const answer = await post(path, body);
  busy.value = false;
  say(answer.ok ? done : firstError(answer), answer.ok);
  if (answer.ok) {
    await load();
  }
  return answer.ok;
}

const approve = (result: Result) => act(`/results/${result.result_id}/approve`, {}, `Approved: "${result.memory.title}" under ${result.entry_name}. Nothing is filed yet.`);
const reject = (result: Result) => act(`/results/${result.result_id}/reject`, {}, `Rejected: "${result.memory.title}" is not about ${result.entry_name}.`);
const takeBack = (result: Result) => act(`/results/${result.result_id}/reopen`, {}, 'The decision was taken back. The result waits for review again.');
const rerun = (result: Result) => act('/results/rerun', { post_ids: [result.post_id] }, `Memory ${result.post_id} will be read again. Its new results will appear here in a minute.`);

async function approveTicked(): Promise<void> {
  busy.value = true;
  const answer = await post('/results/approve-batch', { ids: ticked.value });
  busy.value = false;
  if (!answer.ok) {
    say(firstError(answer), false);
    return;
  }
  const refused = Object.values(answer.refused as Record<string, string>);
  say(`Approved ${answer.approved as number}.` + (refused.length ? ` Not approved: ${refused.length}. ${refused[0]}` : ''), refused.length === 0);
  await load();
}

async function fileApproved(): Promise<void> {
  busy.value = true;
  const answer = await post('/results/file', {});
  busy.value = false;
  say(
    answer.ok
      ? `Filed ${howMany(answer.filed as number, 'result', 'results')}: ${howMany(answer.links_added as number, 'new link', 'new links')}, ${howMany(answer.already_there as number, 'was', 'were')} already there. ${howMany(answer.remaining as number, 'more waits', 'more wait')}. To undo this, open Rollback.`
      : firstError(answer),
    answer.ok,
  );
  await load();
}

function startCorrecting(result: Result): void {
  correcting.value = result;
  correction.entry_key = result.entry_key;
  correction.relationship = result.relationship === 'ambiguous' ? 'primary' : result.relationship;
}

async function saveCorrection(): Promise<void> {
  if (correcting.value && (await act(`/results/${correcting.value.result_id}/correct`, { ...correction }, 'The result was corrected. It still waits for Approve or Reject.'))) {
    correcting.value = null;
  }
}

function startNaming(result: Result): void {
  naming.value = result;
  word.kind = 'alias';
  word.value = '';
}

async function saveWord(): Promise<void> {
  if (naming.value && (await act(`/entries/${naming.value.entry_key}/words`, { ...word }, `Added to ${naming.value.entry_name}. It is used the next time memories are read.`))) {
    naming.value = null;
  }
}

onMounted(async () => {
  await load();
  const answer = await get('/entries');
  if (answer.ok) {
    entries.value = answer.entries as EntryChoice[];
  }
});
</script>

<template>
  <NoticeBar :message="notice.message" :ok="notice.ok" @close="notice.message = ''" />

  <TabsRoot :model-value="queue" @update:model-value="show">
    <TabsList class="mb-3 flex flex-wrap gap-1 border-b border-slate-300" aria-label="Review queues">
      <TabsTrigger
        v-for="one in queues"
        :key="one.key"
        :value="one.key"
        class="-mb-px cursor-pointer rounded-t-md border border-transparent px-3 py-2 font-medium text-slate-700 data-[state=active]:border-slate-300 data-[state=active]:border-b-white data-[state=active]:bg-white data-[state=active]:text-slate-900"
      >
        {{ one.label }} <span class="smt-chip ml-1">{{ count(one.key) }}</span>
      </TabsTrigger>
    </TabsList>
  </TabsRoot>

  <p class="mb-3">{{ help }}</p>

  <div class="mb-3 flex flex-wrap items-center gap-2">
    <button v-if="queue !== 'approved'" type="button" class="smt-btn" :disabled="items.length === 0" @click="ticked = ticked.length === items.length ? [] : items.map((result) => result.result_id)">
      {{ items.length > 0 && ticked.length === items.length ? 'Untick all' : 'Tick all on this page' }}
    </button>
    <button v-if="queue !== 'approved'" type="button" class="smt-btn" :disabled="busy || ticked.length === 0" @click="approveTicked">
      <Check class="size-4" aria-hidden="true" />Approve the {{ ticked.length }} ticked
    </button>
    <ConfirmButton
      v-if="mayFile"
      :label="fileLabel"
      kind="primary"
      title="File the approved results?"
      :text="`This files up to 100 approved results at a time: each memory gets a link to its subject. Nothing else about a memory changes. You can undo the whole batch on the Rollback page.`"
      confirm="File them"
      :disabled="busy || waiting === 0"
      @confirmed="fileApproved"
    >
      <FolderInput class="size-4" aria-hidden="true" />
    </ConfirmButton>
    <a v-if="mayFile" class="smt-btn" :href="app().pages.rollback"><Undo2 class="size-4" aria-hidden="true" />Rollback</a>
    <button type="button" class="smt-btn" :disabled="loading" @click="load"><RefreshCw class="size-4" aria-hidden="true" />Refresh</button>
  </div>

  <p v-if="mayFile && loaded && waiting === 0" class="mb-3 text-slate-600" data-smt="nothing-to-file">{{ nothingToFile }}</p>

  <p v-if="loading">Loading…</p>
  <p v-else-if="items.length === 0" class="smt-card" data-smt="empty-queue">{{ empty }}</p>

  <div class="space-y-3">
    <ResultCard v-for="result in items" :key="result.result_id" :result="result">
      <template v-if="queue !== 'approved'" #tick>
        <input v-model="ticked" type="checkbox" :value="result.result_id" class="mr-1" :aria-label="'Tick ' + result.memory.title" />
      </template>
      <template v-if="queue === 'approved'">
        <button type="button" class="smt-btn" :disabled="busy" @click="takeBack(result)"><Undo2 class="size-4" aria-hidden="true" />Take back</button>
        <button type="button" class="smt-btn smt-btn-danger" :disabled="busy" @click="reject(result)"><X class="size-4" aria-hidden="true" />Reject</button>
      </template>
      <template v-else>
        <button type="button" class="smt-btn smt-btn-primary" :disabled="busy" @click="approve(result)"><Check class="size-4" aria-hidden="true" />Approve</button>
        <button type="button" class="smt-btn smt-btn-danger" :disabled="busy" @click="reject(result)"><X class="size-4" aria-hidden="true" />Reject</button>
        <button type="button" class="smt-btn" :disabled="busy" @click="startCorrecting(result)"><Pencil class="size-4" aria-hidden="true" />Correct</button>
        <button v-if="may('smt_manage_vocabulary')" type="button" class="smt-btn" :disabled="busy" @click="startNaming(result)"><Tag class="size-4" aria-hidden="true" />Add another name</button>
        <button v-if="may('smt_run_queue')" type="button" class="smt-btn" :disabled="busy" @click="rerun(result)"><RefreshCw class="size-4" aria-hidden="true" />Read this memory again</button>
      </template>
    </ResultCard>
  </div>

  <nav v-if="pages > 1" class="mt-4 flex items-center gap-2" aria-label="Pages">
    <button type="button" class="smt-btn" :disabled="page <= 1" @click="page--, load()">Previous</button>
    <span>Page {{ page }} of {{ pages }} ({{ howMany(total, 'result', 'results') }})</span>
    <button type="button" class="smt-btn" :disabled="page >= pages" @click="page++, load()">Next</button>
  </nav>

  <DialogRoot :open="correcting !== null" @update:open="(open: boolean) => { if (!open) correcting = null; }">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-[100000] bg-black/40" />
      <DialogContent class="smt-app fixed top-1/2 left-1/2 z-[100001] w-[min(92vw,32rem)] -translate-x-1/2 -translate-y-1/2 rounded-lg bg-white p-5 text-sm text-slate-900 shadow-xl">
        <DialogTitle class="mb-1 text-base font-semibold">Correct this result</DialogTitle>
        <DialogDescription class="mb-3">“{{ correcting?.memory.title }}”. Choose the right subject and say how much the memory is about it. The result then waits for Approve or Reject.</DialogDescription>
        <label class="smt-label" for="smt-correct-entry">Subject</label>
        <select id="smt-correct-entry" v-model="correction.entry_key" class="smt-input mb-3 w-full">
          <option v-for="entry in entries" :key="entry.entry_key" :value="entry.entry_key">
            {{ entry.canonical_name }} ({{ entry.entry_key }}){{ entry.status === 'candidate' ? ' — candidate' : '' }}
          </option>
        </select>
        <fieldset class="mb-4">
          <legend class="smt-label">The memory is</legend>
          <label v-for="value in ['primary', 'secondary', 'incidental']" :key="value" class="mb-1 flex items-center gap-2">
            <input v-model="correction.relationship" type="radio" name="smt-relationship" :value="value" />{{ relationshipLabels[value] }}
          </label>
        </fieldset>
        <div class="flex justify-end gap-2">
          <DialogClose class="smt-btn">Cancel</DialogClose>
          <button type="button" class="smt-btn smt-btn-primary" :disabled="busy" @click="saveCorrection">Save the correction</button>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>

  <DialogRoot :open="naming !== null" @update:open="(open: boolean) => { if (!open) naming = null; }">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-[100000] bg-black/40" />
      <DialogContent class="smt-app fixed top-1/2 left-1/2 z-[100001] w-[min(92vw,32rem)] -translate-x-1/2 -translate-y-1/2 rounded-lg bg-white p-5 text-sm text-slate-900 shadow-xl">
        <DialogTitle class="mb-1 text-base font-semibold">Add a name or word to {{ naming?.entry_name }}</DialogTitle>
        <DialogDescription class="mb-3">Use this when the memory calls the subject by a name the dictionary does not have yet, or when PDF text keeps misreading it.</DialogDescription>
        <label class="smt-label" for="smt-word-kind">What it is</label>
        <select id="smt-word-kind" v-model="word.kind" class="smt-input mb-3 w-full">
          <option value="alias">Another name</option>
          <option value="ocr_variant">A misspelling seen in PDF text</option>
          <option value="supporting">A supporting word (raises the score)</option>
          <option value="exclusion">A ruling-out word (a match near it does not count)</option>
        </select>
        <label class="smt-label" for="smt-word-value">The name or word</label>
        <input id="smt-word-value" v-model="word.value" type="text" class="smt-input mb-4 w-full" />
        <div class="flex justify-end gap-2">
          <DialogClose class="smt-btn">Cancel</DialogClose>
          <button type="button" class="smt-btn smt-btn-primary" :disabled="busy || word.value.trim() === ''" @click="saveWord">Add</button>
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
