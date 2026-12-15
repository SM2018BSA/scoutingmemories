<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { Check, FlaskConical, Pencil, Plus, Save, Search, Trash2 } from 'lucide-vue-next';
import type { Condition, ConditionGroup, EntryChoice, Result, Rule } from '../types';
import { app, firstError, get, post } from '../api';
import { conditionTypeLabels, count, fieldChoiceLabels, scoringLabels } from '../labels';
import ConfirmButton from '../components/ConfirmButton.vue';
import NoticeBar from '../components/NoticeBar.vue';
import ResultCard from '../components/ResultCard.vue';

// Classification Rules: write a rule, try it on chosen memories (nothing is kept), save it
// as a draft, and validate it once it does what it should. Every save is a new version.

const groups: Array<{ key: ConditionGroup; label: string }> = [
  { key: 'any', label: 'At least one of these must be true' },
  { key: 'all', label: 'Every one of these must be true' },
  { key: 'none', label: 'None of these may be true' },
];
const textTypes = ['phrase', 'alias_of_entry', 'regex', 'near', 'fuzzy'];

const rules = ref<Rule[]>([]);
const entries = ref<EntryChoice[]>([]);
const scoring = ref<Record<string, number>>({});
const types = ref<string[]>([]);
const fields = ref<string[]>([]);
const filter = ref('');
const busy = ref(false);
const notice = reactive({ message: '', ok: true });

const editing = ref<Rule | null>(null);
const isNew = ref(false);
const name = ref('');

const search = ref('');
const memories = ref<Array<{ post_id: number; title: string }>>([]);
const chosen = ref<number[]>([]);
const preview = reactive({ ran: false, read: 0, results: [] as Result[] });
const ticked = ref<string[]>([]);
const mostAtOnce = 100;

const shown = computed(() => {
  const words = filter.value.trim().toLowerCase();
  return words ? rules.value.filter((rule) => rule.rule_key.includes(words) || rule.entry_key.includes(words)) : rules.value;
});
const shownDrafts = computed(() => shown.value.filter((rule) => rule.status === 'draft').map((rule) => rule.rule_key));
function tickDrafts(): void {
  ticked.value = shownDrafts.value.slice(0, mostAtOnce);
}
const entryName = (key: string): string => entries.value.find((entry) => entry.entry_key === key)?.canonical_name ?? key;

function say(message: string, ok = true): void {
  notice.message = message;
  notice.ok = ok;
}

async function load(): Promise<void> {
  const answer = await get('/rules');
  if (!answer.ok) {
    say(firstError(answer), false);
    return;
  }
  rules.value = answer.rules as Rule[];
  ticked.value = [];
  scoring.value = answer.scoring as Record<string, number>;
  types.value = answer.types as string[];
  fields.value = answer.fields as string[];
}

const blank = (type = 'phrase'): Condition => ({ type, field: 'any', value: [], with: [], distance: 5, max_edits: 1, from: 1900, to: 2100 });

function edit(rule: Rule): void {
  editing.value = JSON.parse(JSON.stringify(rule)) as Rule;
  isNew.value = false;
  preview.ran = false;
}

function startNew(): void {
  const first = entries.value[0]?.entry_key ?? '';
  editing.value = { rule_key: '', entry_key: first, version: 0, status: 'draft', auto_apply: false, conditions: { all: [], any: [blank('alias_of_entry')], none: [] }, scoring: { ...scoring.value }, review: 'always' };
  isNew.value = true;
  name.value = 'names';
  preview.ran = false;
}

// A condition's words are typed one on each line.
const lines = (values: string[] | undefined): string => (values ?? []).join('\n');
const fromLines = (text: string): string[] => text.split('\n').map((line) => line.trim()).filter((line) => line !== '');

function asSent(): Record<string, unknown> {
  const rule = editing.value as Rule;
  return { ...rule, rule_key: isNew.value ? `${rule.entry_key}/${name.value.trim().toLowerCase()}` : rule.rule_key };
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

async function save(): Promise<void> {
  if (await act('/rules', { rule: asSent() }, 'Saved as a draft: a new version. A draft is used by dry runs only, until it is validated.')) {
    editing.value = null;
  }
}

const validate = (rule: Rule) => act('/rules/validate', { rule_key: rule.rule_key }, `${rule.rule_key} is validated. Real jobs use it from now on.`);
async function validateTicked(): Promise<void> {
  busy.value = true;
  const answer = await post('/rules/validate-batch', { rule_keys: ticked.value });
  busy.value = false;
  if (!answer.ok) {
    say(firstError(answer), false);
    return;
  }
  const validated = (answer.validated as string[]).length;
  const refused = Object.entries(answer.refused as Record<string, string>);
  say(
    `${validated} ${validated === 1 ? 'rule was' : 'rules were'} validated. Real jobs use ${validated === 1 ? 'it' : 'them'} from now on.` +
      (refused.length ? ` Not validated: ${refused.length}. ${refused[0][0]}: ${refused[0][1]}` : ''),
    refused.length === 0,
  );
  await load();
}
const retire = (rule: Rule) => act('/rules/retire', { rule_key: rule.rule_key }, `${rule.rule_key} is retired. It is no longer used.`);
const autoFile = (rule: Rule, on: boolean) =>
  act('/rules/auto-apply', { rule_key: rule.rule_key, on }, on ? `${rule.rule_key} now files its clear matches by itself.` : `${rule.rule_key} no longer files by itself.`);

async function findMemories(): Promise<void> {
  const answer = await get('/memories', { search: search.value });
  if (answer.ok) {
    memories.value = answer.memories as Array<{ post_id: number; title: string }>;
  } else {
    say(firstError(answer), false);
  }
}

async function runPreview(): Promise<void> {
  busy.value = true;
  const answer = await post('/rules/preview', { rule: asSent(), post_ids: chosen.value });
  busy.value = false;
  if (!answer.ok) {
    say(firstError(answer), false);
    return;
  }
  preview.ran = true;
  preview.read = answer.read as number;
  preview.results = (answer.results as Result[]).map((result, index) => ({
    ...result,
    result_id: index,
    entry_name: entryName(result.entry_key),
    entry_approved: entries.value.find((entry) => entry.entry_key === result.entry_key)?.status === 'approved',
    memory: { title: memories.value.find((memory) => memory.post_id === result.post_id)?.title ?? '', status: 'not kept', edit_url: '', view_url: '' },
  }));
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

  <template v-if="!editing">
    <p class="mb-3">A rule says when a memory is about a subject. A <strong>draft</strong> rule is used by dry runs only. A <strong>validated</strong> rule is used by real jobs. Subjects are made on <a :href="app().pages.dictionaries">Historical Dictionaries</a>.</p>
    <div class="mb-3 flex flex-wrap items-end gap-2">
      <div>
        <label class="smt-label" for="smt-rule-filter">Show rules whose key has</label>
        <input id="smt-rule-filter" v-model="filter" type="search" class="smt-input w-72" />
      </div>
      <button type="button" class="smt-btn smt-btn-primary" :disabled="entries.length === 0" @click="startNew"><Plus class="size-4" aria-hidden="true" />Write a new rule</button>
    </div>
    <div class="mb-3 flex flex-wrap items-center gap-2">
      <button type="button" class="smt-btn" :disabled="shownDrafts.length === 0" @click="tickDrafts">Tick the {{ count(Math.min(shownDrafts.length, mostAtOnce), 'draft', 'drafts') }} shown</button>
      <button type="button" class="smt-btn" :disabled="ticked.length === 0" @click="ticked = []">Untick all</button>
      <button type="button" class="smt-btn smt-btn-primary" :disabled="busy || ticked.length === 0" @click="validateTicked"><Check class="size-4" aria-hidden="true" />Validate the {{ ticked.length }} ticked</button>
      <span class="text-slate-700">{{ count(shown.length, 'rule', 'rules') }} shown. A rule can be validated only when its subject is approved. At most {{ mostAtOnce }} at a time.</span>
    </div>
    <p v-if="shown.length === 0" class="smt-card">No rules to show.</p>
    <table v-else class="w-full border-collapse overflow-hidden rounded-lg border border-slate-300 bg-white">
      <thead class="bg-slate-100 text-left">
        <tr>
          <th scope="col" class="w-8 p-2"><span class="sr-only">Tick</span></th>
          <th scope="col" class="p-2">Rule</th>
          <th scope="col" class="p-2">Subject</th>
          <th scope="col" class="p-2">Version</th>
          <th scope="col" class="p-2">State</th>
          <th scope="col" class="p-2">Buttons</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="rule in shown" :key="rule.rule_key" class="border-t border-slate-200 align-top">
          <td class="p-2"><input v-if="rule.status === 'draft'" v-model="ticked" type="checkbox" :value="rule.rule_key" :aria-label="'Tick ' + rule.rule_key" /></td>
          <td class="p-2"><code>{{ rule.rule_key }}</code></td>
          <td class="p-2">{{ entryName(rule.entry_key) }}</td>
          <td class="p-2">{{ rule.version }}</td>
          <td class="p-2">
            <span class="smt-chip" :class="{ 'bg-green-100': rule.status === 'validated', 'bg-amber-100': rule.status === 'draft' }">{{ rule.status }}</span>
            <span v-if="rule.auto_apply" class="smt-chip ml-1 bg-amber-100">files by itself</span>
          </td>
          <td class="p-2">
            <div class="flex flex-wrap gap-1">
              <button type="button" class="smt-btn" @click="edit(rule)"><Pencil class="size-4" aria-hidden="true" />Open</button>
              <button v-if="rule.status === 'draft'" type="button" class="smt-btn" :disabled="busy" @click="validate(rule)"><Check class="size-4" aria-hidden="true" />Validate</button>
              <ConfirmButton
                v-if="rule.status === 'validated' && !rule.auto_apply"
                label="Let it file by itself"
                :title="`Let ${rule.rule_key} file by itself?`"
                text="From the next real job on, a match this rule finds as 'mainly about', with nothing odd about it, is filed without waiting for a historian. Every such link is logged and can be undone on the Rollback page."
                confirm="Switch it on"
                :disabled="busy"
                @confirmed="autoFile(rule, true)"
              />
              <button v-if="rule.auto_apply" type="button" class="smt-btn" :disabled="busy" @click="autoFile(rule, false)">Stop filing by itself</button>
              <ConfirmButton
                v-if="rule.status !== 'retired'"
                label="Retire"
                kind="danger"
                :title="`Retire ${rule.rule_key}?`"
                text="The rule is no longer used. What it found before stays as it is."
                confirm="Retire it"
                :disabled="busy"
                @confirmed="retire(rule)"
              />
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </template>

  <template v-else>
    <section class="smt-card mb-4">
      <h2 class="m-0 mb-3 text-base font-semibold">{{ isNew ? 'A new rule' : editing.rule_key + ' (version ' + editing.version + ', ' + editing.status + ')' }}</h2>
      <div class="mb-4 flex flex-wrap gap-3">
        <div>
          <label class="smt-label" for="smt-rule-entry">Subject</label>
          <select id="smt-rule-entry" v-model="editing.entry_key" class="smt-input" :disabled="!isNew">
            <option v-for="entry in entries" :key="entry.entry_key" :value="entry.entry_key">{{ entry.canonical_name }} ({{ entry.entry_key }})</option>
          </select>
        </div>
        <div v-if="isNew">
          <label class="smt-label" for="smt-rule-name">Short name (lower-case letters, digits, hyphens)</label>
          <input id="smt-rule-name" v-model="name" type="text" class="smt-input" />
          <span class="ml-2">Key: <code>{{ editing.entry_key }}/{{ name }}</code></span>
        </div>
        <div>
          <label class="smt-label" for="smt-rule-review">A historian looks at its results</label>
          <select id="smt-rule-review" v-model="editing.review" class="smt-input">
            <option value="always">Always</option>
            <option value="below_primary">Unless the memory is mainly about the subject</option>
            <option value="never">Never (only what must always be looked at)</option>
          </select>
        </div>
      </div>

      <fieldset v-for="group in groups" :key="group.key" class="mb-4 rounded-md border border-slate-300 p-3">
        <legend class="px-1 font-semibold">{{ group.label }}</legend>
        <p v-if="editing.conditions[group.key].length === 0" class="m-0 mb-2 text-slate-700">No condition.</p>
        <div v-for="(condition, index) in editing.conditions[group.key]" :key="index" class="mb-3 flex flex-wrap items-start gap-2 border-b border-slate-200 pb-3">
          <div>
            <label class="smt-label" :for="`smt-type-${group.key}-${index}`">Kind</label>
            <select :id="`smt-type-${group.key}-${index}`" v-model="condition.type" class="smt-input max-w-full">
              <option v-for="type in types" :key="type" :value="type">{{ conditionTypeLabels[type] ?? type }}</option>
            </select>
          </div>
          <div v-if="textTypes.includes(condition.type)">
            <label class="smt-label" :for="`smt-field-${group.key}-${index}`">Where</label>
            <select :id="`smt-field-${group.key}-${index}`" v-model="condition.field" class="smt-input">
              <option v-for="field in fields" :key="field" :value="field">{{ fieldChoiceLabels[field] ?? field }}</option>
            </select>
          </div>
          <div v-if="condition.type !== 'year_between'">
            <label class="smt-label" :for="`smt-value-${group.key}-${index}`">{{ condition.type === 'alias_of_entry' ? 'Subject key (empty: this subject)' : 'Words, one on each line' }}</label>
            <textarea :id="`smt-value-${group.key}-${index}`" :value="lines(condition.value)" rows="2" class="smt-input w-64" @change="condition.value = fromLines(($event.target as HTMLTextAreaElement).value)"></textarea>
          </div>
          <template v-if="condition.type === 'near'">
            <div>
              <label class="smt-label" :for="`smt-with-${group.key}-${index}`">Near these words, one on each line</label>
              <textarea :id="`smt-with-${group.key}-${index}`" :value="lines(condition.with)" rows="2" class="smt-input w-48" @change="condition.with = fromLines(($event.target as HTMLTextAreaElement).value)"></textarea>
            </div>
            <div>
              <label class="smt-label" :for="`smt-distance-${group.key}-${index}`">Words apart at most</label>
              <input :id="`smt-distance-${group.key}-${index}`" v-model.number="condition.distance" type="number" min="1" max="50" class="smt-input w-20" />
            </div>
          </template>
          <div v-if="condition.type === 'fuzzy'">
            <label class="smt-label" :for="`smt-edits-${group.key}-${index}`">Wrong letters allowed in a word</label>
            <select :id="`smt-edits-${group.key}-${index}`" v-model.number="condition.max_edits" class="smt-input"><option :value="1">1</option><option :value="2">2</option></select>
          </div>
          <template v-if="condition.type === 'year_between'">
            <div>
              <label class="smt-label" :for="`smt-from-${group.key}-${index}`">From year</label>
              <input :id="`smt-from-${group.key}-${index}`" v-model.number="condition.from" type="number" class="smt-input w-24" />
            </div>
            <div>
              <label class="smt-label" :for="`smt-to-${group.key}-${index}`">To year</label>
              <input :id="`smt-to-${group.key}-${index}`" v-model.number="condition.to" type="number" class="smt-input w-24" />
            </div>
          </template>
          <button type="button" class="smt-btn mt-5" :aria-label="'Remove this condition'" @click="editing.conditions[group.key].splice(index, 1)"><Trash2 class="size-4" aria-hidden="true" />Remove</button>
        </div>
        <button type="button" class="smt-btn" @click="editing.conditions[group.key].push(blank())"><Plus class="size-4" aria-hidden="true" />Add a condition</button>
      </fieldset>

      <fieldset class="mb-4 rounded-md border border-slate-300 p-3">
        <legend class="px-1 font-semibold">Score (0 to 100)</legend>
        <div class="flex flex-wrap gap-3">
          <div v-for="(label, key) in scoringLabels" :key="key">
            <label class="smt-label" :for="'smt-score-' + key">{{ label }}</label>
            <input :id="'smt-score-' + key" v-model.number="editing.scoring[key]" type="number" min="0" max="100" class="smt-input w-24" />
          </div>
        </div>
      </fieldset>

      <div class="flex flex-wrap gap-2">
        <button type="button" class="smt-btn smt-btn-primary" :disabled="busy" @click="save"><Save class="size-4" aria-hidden="true" />Save as a draft</button>
        <button type="button" class="smt-btn" @click="editing = null">Close without saving</button>
      </div>
    </section>

    <section class="smt-card">
      <h2 class="m-0 mb-2 text-base font-semibold">Try the rule (nothing is kept)</h2>
      <div class="mb-2 flex flex-wrap items-end gap-2">
        <div>
          <label class="smt-label" for="smt-memory-search">Find memories whose title has</label>
          <input id="smt-memory-search" v-model="search" type="search" class="smt-input w-72" @keyup.enter="findMemories" />
        </div>
        <button type="button" class="smt-btn" @click="findMemories"><Search class="size-4" aria-hidden="true" />Find</button>
        <button type="button" class="smt-btn" :disabled="memories.length === 0" @click="chosen = memories.map((memory) => memory.post_id)">Tick all</button>
        <button type="button" class="smt-btn smt-btn-primary" :disabled="busy || chosen.length === 0" @click="runPreview"><FlaskConical class="size-4" aria-hidden="true" />Try on the {{ chosen.length }} ticked</button>
      </div>
      <ul class="m-0 mb-3 max-h-56 list-none overflow-auto p-0">
        <li v-for="memory in memories" :key="memory.post_id">
          <label class="flex items-center gap-2"><input v-model="chosen" type="checkbox" :value="memory.post_id" />{{ memory.title }} <span class="text-slate-700">({{ memory.post_id }})</span></label>
        </li>
      </ul>
      <p v-if="preview.ran" role="status">Read {{ count(preview.read, 'memory', 'memories') }}. The rule matched {{ preview.results.length }}.</p>
      <div class="space-y-3">
        <ResultCard v-for="result in preview.results" :key="result.result_id" :result="result" />
      </div>
    </section>
  </template>
</template>
