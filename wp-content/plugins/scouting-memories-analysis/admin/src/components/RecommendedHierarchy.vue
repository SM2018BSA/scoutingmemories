<script setup lang="ts">
/**
 * The tab "Recommended hierarchy".
 *
 * One job: hold what the tab shows (the tree, the chosen line, the last message) and ask
 * the server when a person chooses, decides, adds a line or asks for the drafts. Every
 * rule is the server's; this only draws what it answers.
 */
import { FolderPlus, PenLine } from 'lucide-vue-next';
import { computed, nextTick, onMounted, ref } from 'vue';
import { api, boot, number, why } from '../api';
import type { Answer, HierarchyLine, HierarchyTree, LineAnswer, ManualInput } from '../types';
import HierarchyLineDetail from './HierarchyLineDetail.vue';
import ManualForm from './ManualForm.vue';

const tree = ref<HierarchyTree | null>(null);
const loadError = ref('');
const chosenKey = ref('');
const memories = ref<{ post_id: number; title: string; url: string }[] | null>(null);
const busy = ref(false);
const message = ref<{ kind: 'done' | 'error' | 'wait'; text: string } | null>(null);
const adding = ref(false);
const start = ref<{ title: string; phrases: string } | null>(null);
const detailPanel = ref<HTMLElement | null>(null);
const treePanel = ref<HTMLElement | null>(null);
const formPanel = ref<HTMLElement | null>(null);

const lines = computed(() => tree.value?.lines ?? []);
const byKey = computed(() => new Map(lines.value.map((line) => [line.key, line])));
const chosen = computed(() => byKey.value.get(chosenKey.value) ?? null);
const mayDecide = computed(() => tree.value?.may_decide ?? boot.mayDecide);
/** Historians approve; a person who may manage discovery collections makes the drafts. */
const mayMakeDrafts = computed(() => mayDecide.value && (tree.value?.may_make_drafts ?? false));
const counts = computed(() => tree.value?.counts ?? {});

/**
 * A line is drawn in the tree when it is recommended or written by hand and the line above
 * it is drawn too. A line a person approved, or that has a collection, is always drawn.
 */
const inTree = computed(() => {
	const drawn = new Set<string>();
	for (const line of lines.value) {
		if (line.kept || ((line.verdict === 'recommended' || line.origin === 'manual') && (line.parent_key === '' || drawn.has(line.parent_key)))) {
			drawn.add(line.key);
		}
	}
	return lines.value.filter((line) => drawn.has(line.key));
});
const notInTree = (verdict: string) => lines.value.filter((line) => line.verdict === verdict && !inTree.value.includes(line));
const notEnough = computed(() => notInTree('not_enough'));
const missing = computed(() => notInTree('missing'));
const seen = computed(() => notInTree('seen'));
const waits = computed(() => notInTree('waits'));

const titleOf = (key: string): string => byKey.value.get(key)?.title ?? '';

async function load(): Promise<void> {
	const answer = await api.hierarchy();
	if (!answer.ok) {
		loadError.value = why(answer);
		return;
	}
	loadError.value = '';
	tree.value = answer;
	if (chosenKey.value !== '' && !byKey.value.has(chosenKey.value)) {
		chosenKey.value = '';
	}
}

async function loadMemories(key: string): Promise<void> {
	memories.value = null;
	if (key === '') {
		return;
	}
	const answer = await api.hierarchyLine(key);
	if (chosenKey.value === key) {
		memories.value = answer.ok ? (answer.line.memories_shown ?? []) : [];
	}
}

/** True when the tree and the chosen line are one under the other (a narrow window). */
const stacked = (): boolean => !window.matchMedia('(min-width: 1024px)').matches;

async function choose(key: string): Promise<void> {
	if (!byKey.value.has(key)) {
		return;
	}
	chosenKey.value = key;
	void loadMemories(key);
	if (stacked()) {
		await nextTick();
		detailPanel.value?.scrollIntoView({ block: 'start' });
	}
}

function working(what: string): void {
	busy.value = true;
	message.value = { kind: 'wait', text: `${what} Please wait…` };
}

/** What the historical dictionary said about a line's subject and rule, in one sentence. */
function proposalWords(proposal: LineAnswer['proposal'] | LineAnswer, key: string): { ok: boolean; text: string } {
	if (!proposal) {
		return { ok: true, text: '' };
	}
	if (!proposal.ok && proposal.entry?.ok) {
		return { ok: false, text: ` Its subject “${key}” was proposed to the historical dictionary as a candidate entry. The rule that finds its memories was not: a historian may add subjects, not rules. An administrator or a manager makes the rule on Historical Dictionaries.` };
	}
	if (!proposal.ok) {
		return { ok: false, text: ` Its subject “${key}” was not proposed to the historical dictionary: ${why(proposal as Answer)}` };
	}
	const there = proposal.entry?.already_there && proposal.rule?.already_there;
	return {
		ok: true,
		text: there
			? ` Its subject “${key}” and its rule are in the historical dictionary already, so nothing was added there.`
			: ` Its subject “${key}” was proposed to the historical dictionary as a candidate entry, with a draft rule that finds its memories. People approve both there; until then the collection lists nothing.`,
	};
}

async function decide(key: string, decision: 'approved' | 'rejected' | 'new'): Promise<void> {
	const title = titleOf(key);
	working(decision === 'approved' ? 'Approving.' : decision === 'rejected' ? 'Marking it “Not now”.' : 'Taking the decision back.');
	const answer = await api.decideLine(key, decision);
	await load();
	if (!answer.ok) {
		message.value = { kind: 'error', text: why(answer) };
	} else if (decision === 'approved') {
		const proposal = proposalWords(answer.proposal, answer.line?.needs.entry_key ?? '');
		const line = answer.line;
		const next = line?.collection_state && line.collection_state !== 'gone'
			? `${line.collection_words} No second one is made.`
			: line?.shown_inside || shownInside(key)
				? `No collection is made for it: “${line?.shown_inside || shownInside(key)}” shows it already.`
				: 'Nothing is made until an administrator presses “Create the draft collections”.';
		message.value = { kind: proposal.ok ? 'done' : 'wait', text: `Approved: “${title}”. ${next}${proposal.text}` };
	} else if (decision === 'rejected') {
		message.value = { kind: 'done', text: `Not now: “${title}”. It stays that way on later scans until you take it back.` };
	} else {
		message.value = { kind: 'done', text: `The decision about “${title}” was taken back. It is not decided again.` };
	}
	busy.value = false;
}

/** The series' collection that shows this line as an edition, as the tree last said. */
const shownInside = (key: string): string => byKey.value.get(key)?.shown_inside ?? '';

async function makeAgain(key: string): Promise<void> {
	const title = titleOf(key);
	working('Setting it back to approved.');
	const answer = await api.makeLineAgain(key);
	await load();
	message.value = answer.ok
		? { kind: 'done', text: `“${title}” is approved again and has no collection. An administrator makes a new draft for it with “Create the draft collections”.` }
		: { kind: 'error', text: why(answer) };
	busy.value = false;
}

async function propose(key: string): Promise<void> {
	working('Proposing the subject and its rule.');
	const answer = await api.proposeLine(key);
	await load();
	const words = proposalWords(answer, byKey.value.get(key)?.needs.entry_key ?? '');
	message.value = { kind: words.ok ? 'done' : 'error', text: words.text.trim() };
	busy.value = false;
}

async function createDrafts(): Promise<void> {
	const waiting = counts.value.to_draft ?? 0;
	if (!window.confirm(`Make a draft collection for each of the ${number(waiting)} approved ${waiting === 1 ? 'line' : 'lines'} that has none yet? Scouting Memories Discovery makes them, parents first. Nothing is published.`)) {
		return;
	}
	working('Creating the draft collections, parents first.');
	const answer = await api.createDrafts();
	await load();
	void loadMemories(chosenKey.value);
	const refused = (answer.refused?.length ?? 0) > 0 || (answer.waiting?.length ?? 0) > 0;
	message.value = answer.ok ? { kind: refused ? 'wait' : 'done', text: answer.message ?? '' } : { kind: 'error', text: answer.message && answer.message !== '' ? answer.message : why(answer) };
	busy.value = false;
}

async function openForm(from: HierarchyLine | null): Promise<void> {
	start.value = from ? { title: from.title, phrases: from.found.filter((found) => !found.is_pattern).map((found) => found.phrase).join(', ') } : null;
	adding.value = true;
	message.value = null;
	await nextTick();
	formPanel.value?.scrollIntoView({ block: 'start' });
}

async function add(input: ManualInput): Promise<void> {
	working('Adding your recommendation and counting its memories.');
	const answer = await api.addLine(input);
	if (!answer.ok) {
		message.value = { kind: 'error', text: why(answer) };
		busy.value = false;
		return;
	}
	adding.value = false;
	await load();
	const line = byKey.value.get(answer.key ?? '');
	message.value = {
		kind: 'done',
		text: line
			? `Added “${line.title}” as a recommendation of your own. ${line.verdict === 'missing' ? 'It cannot be counted yet.' : `${number(line.memories)} public ${line.memories === 1 ? 'memory is' : 'memories are'} about it.`} ${line.verdict === 'recommended' ? 'It is not approved yet: open it and press “Approve”.' : `It cannot be approved yet and is listed under “${line.verdict_label}”: the line says what it lacks.`}`
			: 'Added.',
	};
	busy.value = false;
	if (line) {
		await choose(line.key);
	}
}

async function remove(key: string): Promise<void> {
	const title = titleOf(key);
	if (!window.confirm(`Remove your recommendation “${title}”? The lines you wrote under it stay, at the top of the tree.`)) {
		return;
	}
	working('Removing your recommendation.');
	const answer = await api.removeLine(key);
	await load();
	message.value = answer.ok ? { kind: 'done', text: `Removed your recommendation “${title}”. Nothing on the website was changed.` } : { kind: 'error', text: why(answer) };
	busy.value = false;
}

function backToTree(): void {
	treePanel.value?.scrollIntoView({ block: 'start' });
}

onMounted(load);
</script>

<template>
	<p v-if="loadError" class="sma-notice" data-kind="error" role="alert">{{ loadError }}</p>
	<p v-else-if="!tree" class="sma-quiet" role="status">Working out the hierarchy from the newest finished scan…</p>
	<p v-else-if="!tree.run" class="sma-notice">No scan has finished yet. Open <a :href="boot.scanUrl">Archive Analysis</a>, start a scan, and come back when it has finished.</p>
	<p v-else-if="!tree.built" class="sma-notice" data-kind="wait">The newest finished scan was made before this tab existed, so it holds no hierarchy. Open <a :href="boot.scanUrl">Archive Analysis</a> and run a new scan.</p>

	<div v-else class="flex flex-col gap-3" data-sma="hierarchy">
		<div class="sma-panel p-3">
			<p class="m-0">
				Which collections and sub-collections the archive's own content supports, worked out from {{ number(tree.run.public) }} public memories. Every number is a number of distinct public memories. This tab puts nothing on the website by itself: an approved line becomes a <strong>draft</strong> collection only when an administrator asks for it, and a person publishes it. The mark on a line says what its collection is now. The number on the right of a line is what the newest scan found; under the name of a published line stands what visitors see.
			</p>
			<p v-if="!tree.run.with_pdf" class="sma-notice mt-2" data-kind="wait" role="note">The newest scan was a quick one, without the PDF text. Passing mentions in PDFs are not counted in it. Run a full scan for complete numbers.</p>
			<details class="mt-2">
				<summary class="cursor-pointer font-semibold">How a recommendation is reached</summary>
				<ol class="mt-2 mb-0 list-decimal pl-6" data-sma="rules">
					<li v-for="rule in tree.rules" :key="rule" class="m-0">{{ rule }}</li>
				</ol>
			</details>
		</div>

		<p v-if="message" class="sma-notice" :data-kind="message.kind" role="status" aria-live="polite" data-sma="hierarchy-message">{{ message.text }}</p>

		<div class="sma-panel flex flex-wrap items-center gap-x-4 gap-y-2 p-3">
			<span data-sma="hierarchy-counts">
				<strong>{{ number(counts.recommended ?? 0) }}</strong> recommended · <template v-if="counts.kept"><strong data-sma="kept-count">{{ number(counts.kept) }}</strong> kept, though the newest scan found too little for {{ counts.kept === 1 ? 'it' : 'them' }} · </template><strong>{{ number(counts.not_enough ?? 0) }}</strong> not enough yet · <strong>{{ number(counts.waits ?? 0) }}</strong> waiting for the list of names · <strong>{{ number(counts.missing ?? 0) }}</strong> with data that is missing ·
				<strong>{{ number(counts.approved ?? 0) }}</strong> approved · <span data-sma="made-words">{{ tree.made_words }}</span>
			</span>
			<span v-if="mayDecide" class="ml-auto flex flex-wrap items-center gap-2">
				<button type="button" class="button inline-flex items-center gap-1" :disabled="busy" data-sma="add-own" @click="openForm(null)"><PenLine class="sma-icon" aria-hidden="true" /> Add a recommendation of my own</button>
				<button v-if="mayMakeDrafts" type="button" class="button button-primary inline-flex items-center gap-1" :disabled="busy || !(counts.to_draft ?? 0) || !tree.discovery?.can" data-sma="create-drafts" @click="createDrafts">
					<FolderPlus class="sma-icon" aria-hidden="true" /> Create the draft collections
				</button>
			</span>
			<span v-if="mayDecide && !mayMakeDrafts" class="sma-quiet basis-full" data-sma="drafts-wait">{{ (counts.to_draft ?? 0) ? 'The approved lines wait for an administrator, who makes the draft collections here.' : 'No approved line waits for a draft collection now. An administrator makes the draft collections here.' }}</span>
			<span v-else-if="mayDecide && tree.discovery && !tree.discovery.can" class="sma-quiet basis-full">“Create the draft collections” is not offered: {{ tree.discovery.words }}</span>
			<span v-else-if="mayDecide && !(counts.to_draft ?? 0)" class="sma-quiet basis-full">“Create the draft collections” makes a draft for every approved line that has no collection. No approved line waits for one now.</span>
			<span v-else-if="mayDecide" class="sma-quiet basis-full">{{ number(counts.to_draft ?? 0) }} approved {{ (counts.to_draft ?? 0) === 1 ? 'line waits' : 'lines wait' }} for a draft collection.</span>
		</div>

		<p v-if="!mayDecide" class="sma-notice">You may read this tab. Approving, “Not now”, adding a recommendation and creating drafts need the role Administrator, Manager or Historian.</p>

		<div v-if="adding" ref="formPanel" class="scroll-mt-[40px]">
			<ManualForm :modes="tree.modes ?? []" :parents="tree.parents ?? []" :kinds="tree.kinds ?? []" :busy="busy" :start="start" @add="add" @cancel="adding = false" />
		</div>

		<div class="grid grid-cols-1 items-start gap-3 lg:grid-cols-[minmax(320px,5fr)_6fr]">
			<div ref="treePanel" class="flex min-w-0 scroll-mt-[40px] flex-col gap-3">
				<section class="sma-panel min-w-0" aria-label="The recommended hierarchy">
					<h3 class="sma-heading border-b border-[#c3c4c7] px-3 py-2">The recommended hierarchy</h3>
					<ul class="m-0 list-none p-0" data-sma="tree">
						<li v-for="line in inTree" :key="line.key" class="m-0">
							<button type="button" class="sma-row" :aria-current="line.key === chosenKey" :data-key="line.key" :data-depth="line.depth" @click="choose(line.key)">
								<span class="flex items-baseline gap-2" :style="{ paddingLeft: `${line.depth * 20}px` }">
									<span v-if="line.depth" class="sma-quiet flex-none" aria-hidden="true">└</span>
									<span class="min-w-0 flex-1">
										<span :class="line.depth === 0 ? 'text-[14px] font-semibold' : 'font-semibold'">{{ line.title }}</span>
										<span class="sma-quiet block text-[12px]">
											{{ line.placement_label }} · {{ line.presentation_label }}<template v-if="line.origin === 'manual'"> · added by a historian</template><template v-if="line.shown_inside"> · {{ line.visitors === 0 ? `not listed in “${line.shown_inside}” now: it holds no public memory` : `shown inside “${line.shown_inside}”, no collection of its own` }}</template>
										</span>
										<span v-if="line.numbers_short" class="sma-quiet block text-[12px]" data-sma="row-numbers">{{ line.numbers_short }}</span>
									</span>
									<span v-if="line.status !== 'new' && line.status !== 'sent'" class="sma-chip flex-none" :data-state="line.status">{{ line.status_label }}</span>
									<span v-if="line.collection_state" class="sma-chip flex-none" :data-collection="line.collection_state">{{ line.collection_state === 'unknown' ? 'Collection made' : line.collection_label }}</span>
									<span v-if="line.verdict !== 'recommended'" class="sma-chip flex-none" :data-verdict="line.verdict">{{ line.verdict_label }}</span>
									<span class="sma-num flex-none font-semibold">{{ line.verdict === 'missing' || line.verdict === 'waits' ? '–' : number(line.memories) }}</span>
								</span>
							</button>
						</li>
					</ul>
				</section>

				<section v-if="notEnough.length" class="sma-panel min-w-0" aria-label="Not enough yet">
					<h3 class="sma-heading border-b border-[#c3c4c7] px-3 py-2">Not enough yet</h3>
					<p class="sma-quiet m-0 px-3 pt-2">Fewer than {{ number(tree.smallest ?? 0) }} public memories (the setting “Smallest sub-collection”), or the same memories as the collection above. Examined again at every scan.</p>
					<ul class="m-0 list-none p-0" data-sma="not-enough">
						<li v-for="line in notEnough" :key="line.key" class="m-0">
							<button type="button" class="sma-row" :aria-current="line.key === chosenKey" :data-key="line.key" @click="choose(line.key)">
								<span class="flex items-baseline gap-2">
									<span class="min-w-0 flex-1">
										<span class="font-semibold">{{ line.title }}</span>
										<span v-if="line.parent_key" class="sma-quiet block text-[12px]">would sit under “{{ titleOf(line.parent_key) }}”</span>
									</span>
									<span class="sma-num flex-none font-semibold">{{ number(line.memories) }}</span>
								</span>
							</button>
						</li>
					</ul>
				</section>

				<section v-if="waits.length" class="sma-panel min-w-0" aria-label="Waits for the list of names">
					<h3 class="sma-heading border-b border-[#c3c4c7] px-3 py-2">Waits for the list of names</h3>
					<p class="sma-quiet m-0 px-3 pt-2">The index of names holds what these need (active or not, the start and end year). Scouting Memories Discovery has not said yet for how many names with memories it is filled in. They are examined at the first scan after it does.</p>
					<ul class="m-0 list-none p-0" data-sma="waits">
						<li v-for="line in waits" :key="line.key" class="m-0">
							<button type="button" class="sma-row" :aria-current="line.key === chosenKey" :data-key="line.key" @click="choose(line.key)">
								<span class="font-semibold">{{ line.title }}</span>
								<span v-if="line.parent_key" class="sma-quiet"> · would sit under “{{ titleOf(line.parent_key) }}”</span>
								<span class="block">{{ line.reasons[0] ?? '' }}</span>
							</button>
						</li>
					</ul>
				</section>

				<section v-if="missing.length" class="sma-panel min-w-0" aria-label="Data that is missing">
					<h3 class="sma-heading border-b border-[#c3c4c7] px-3 py-2">Data that is missing</h3>
					<p class="sma-quiet m-0 px-3 pt-2">The site holds nothing to count these from. Each says what is missing.</p>
					<ul class="m-0 list-none p-0" data-sma="missing">
						<li v-for="line in missing" :key="line.key" class="m-0">
							<button type="button" class="sma-row" :aria-current="line.key === chosenKey" :data-key="line.key" @click="choose(line.key)">
								<span class="font-semibold">{{ line.title }}</span>
								<span v-if="line.parent_key" class="sma-quiet"> · would sit under “{{ titleOf(line.parent_key) }}”</span>
								<span class="block">{{ line.missing_data[0] ?? '' }}</span>
							</button>
						</li>
					</ul>
				</section>

				<section v-if="seen.length" class="sma-panel min-w-0" aria-label="Seen often, not recommended">
					<h3 class="sma-heading border-b border-[#c3c4c7] px-3 py-2">Seen often by the scan, not recommended</h3>
					<p class="sma-quiet m-0 px-3 pt-2">Words met often in titles and Subject fields that no line above covers. How often a word is met is no reason for a collection, so none of them is recommended. A historian can make one a recommendation of their own.</p>
					<ul class="m-0 list-none p-0" data-sma="seen">
						<li v-for="line in seen" :key="line.key" class="m-0">
							<button type="button" class="sma-row" :aria-current="line.key === chosenKey" :data-key="line.key" @click="choose(line.key)">
								<span class="flex items-baseline gap-2">
									<span class="min-w-0 flex-1 font-semibold">{{ line.title }}</span>
									<span class="sma-num flex-none">{{ number(line.memories) }}</span>
								</span>
							</button>
						</li>
					</ul>
				</section>

				<section v-if="tree.account" class="sma-panel min-w-0 p-3" aria-label="Memories with no council, camp or lodge" data-sma="account">
					<h3 class="sma-heading">{{ tree.account.title }}</h3>
					<p class="mt-1 mb-0">
						<strong>{{ number(tree.account.unplaced) }}</strong> of the {{ number(tree.account.public) }} public memories carry no council, no camp and no lodge.
						<strong>{{ number(tree.account.unplaced - tree.account.nowhere) }}</strong> of them would be found under a recommended line; <strong>{{ number(tree.account.nowhere) }}</strong> under none.
					</p>
					<p v-if="tree.account.found_in.length" class="mt-2 mb-0">
						<strong>Found under:</strong>
						<template v-for="(found, at) in tree.account.found_in" :key="found.key">{{ at ? ', ' : ' ' }}<a href="#" @click.prevent="choose(found.key)">{{ found.title }}</a> {{ number(found.shared) }}</template>
					</p>
					<p v-if="tree.account.by_category.length" class="mt-2 mb-0"><strong>By archival category:</strong> {{ tree.account.by_category.map((part) => `${part.label} ${number(part.memories)}`).join(', ') }}</p>
					<p v-if="tree.account.phrases.length" class="mt-2 mb-0">
						<strong>What their titles and Subject fields name most:</strong>
						{{ tree.account.phrases.slice(0, 14).map((phrase) => `“${phrase.phrase}” ${number(phrase.memories)}`).join(', ') }}
					</p>
					<details class="mt-2">
						<summary class="cursor-pointer font-semibold">The newest {{ number(tree.account.memories.length) }} of them</summary>
						<ol class="mt-1 mb-0 list-decimal pl-6">
							<li v-for="memory in tree.account.memories" :key="memory.post_id" class="m-0">
								<a v-if="memory.url" :href="memory.url">{{ memory.title }}</a>
								<template v-else>{{ memory.title }}</template>
							</li>
						</ol>
					</details>
					<p class="sma-quiet mt-2 mb-0">The report “Data to look at” lists them with the other oddities of filing. <a :href="boot.reportsUrl">Open the reports</a></p>
				</section>
			</div>

			<section ref="detailPanel" class="sma-panel min-h-[12rem] min-w-0 scroll-mt-[40px]" aria-label="The chosen line">
				<p v-if="chosen" class="m-0 border-b border-[#e2e4e7] px-3 py-2 lg:hidden"><a href="#" @click.prevent="backToTree">↑ Back to the hierarchy</a></p>
				<p v-if="!chosen" class="sma-quiet p-3">Choose a line to see how it would be shown, why it is recommended, the memories that support it, what it overlaps with and what it still needs.</p>
				<HierarchyLineDetail
					v-else
					:key="chosen.key"
					:line="chosen"
					:memories="memories"
					:parent-title="titleOf(chosen.parent_key)"
					:may-decide="mayDecide"
					:busy="busy"
					:taxonomy="tree.taxonomy"
					@decide="decide"
					@propose="propose"
					@make-again="makeAgain"
					@remove="remove"
					@use-it="openForm"
					@choose="choose"
				/>
			</section>
		</div>
	</div>
</template>
