<script setup lang="ts">
/**
 * The Card Discovery Laboratory.
 *
 * One job: hold what the page shows (the scan, the list, the chosen candidate, the last
 * message) and ask the server when a person filters, chooses or decides. Drawing is the
 * components' job; every decision is made by the server, which checks the person's right.
 */
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { api, boot, number, why } from './api';
import CandidateDetail from './components/CandidateDetail.vue';
import CandidateList from './components/CandidateList.vue';
import EverydayWords from './components/EverydayWords.vue';
import RecommendedHierarchy from './components/RecommendedHierarchy.vue';
import type { Candidate, CandidateRow, DecisionAnswer, EverydayWord, Overview, Show, TickedAction, TickedAnswer } from './types';

const PER_PAGE = 25;
/** The most candidates, or words, one press of a "with the ticked" button takes (the server's limit). */
const MOST_TICKED = 25;

const overview = ref<Overview | null>(null);
const mayDecide = ref(boot.mayDecide);
const loadError = ref('');
const view = ref<'candidates' | 'everyday' | 'hierarchy'>('candidates');

const filters = reactive({ show: 'open' as Show, placement: '', search: '', page: 1 });
const rows = ref<CandidateRow[]>([]);
const total = ref(0);
const listLoading = ref(false);

const chosenId = ref(0);
const candidate = ref<Candidate | null>(null);
const candidateLoading = ref(false);

const words = ref<EverydayWord[]>([]);
const busy = ref(false);
/** The candidates ticked on the page of the list that is shown. */
const ticked = ref<number[]>([]);
const detailPanel = ref<HTMLElement | null>(null);
const listPanel = ref<HTMLElement | null>(null);
const message = ref<{ kind: 'done' | 'error' | 'wait'; text: string } | null>(null);

const shows = computed<{ value: Show; label: string }[]>(() => {
	const counts = overview.value?.counts;
	const count = (show: Show): string => (counts ? ` (${number(counts[show])})` : '');
	return [
		{ value: 'open', label: `Not decided yet${count('open')}` },
		{ value: 'approved', label: `Approved or sent on${count('approved')}` },
		{ value: 'rejected', label: `Rejected${count('rejected')}` },
		{ value: 'everyday', label: `Set aside as everyday words${count('everyday')}` },
		{ value: 'all', label: `All candidates${count('all')}` },
	];
});

async function loadOverview(): Promise<void> {
	const answer = await api.overview();
	if (!answer.ok) {
		loadError.value = why(answer);
		return;
	}
	loadError.value = '';
	overview.value = answer.overview;
	mayDecide.value = answer.may_decide;
}

async function loadList(): Promise<void> {
	listLoading.value = true;
	const answer = await api.candidates({ show: filters.show, placement: filters.placement, search: filters.search.trim(), page: filters.page, per_page: PER_PAGE });
	listLoading.value = false;
	if (!answer.ok) {
		message.value = { kind: 'error', text: why(answer) };
		return;
	}
	rows.value = answer.rows;
	total.value = answer.total;
	// Only what is on the page can be ticked.
	ticked.value = ticked.value.filter((id) => answer.rows.some((row) => row.recommendation_id === id));
}

async function loadCandidate(id: number): Promise<void> {
	if (id === 0) {
		candidate.value = null;
		return;
	}
	candidateLoading.value = true;
	const answer = await api.candidate(id);
	candidateLoading.value = false;
	if (!answer.ok) {
		candidate.value = null;
		chosenId.value = 0;
		message.value = { kind: 'error', text: why(answer) };
		return;
	}
	candidate.value = answer.candidate;
}

async function loadWords(): Promise<void> {
	const answer = await api.everydayWords();
	if (answer.ok) {
		words.value = answer.words;
	}
}

/** After anything changed: the counts, the list and the chosen candidate are read again. */
async function refresh(): Promise<void> {
	await Promise.all([loadOverview(), loadList(), loadCandidate(chosenId.value), loadWords()]);
}

/** True when the list and the chosen candidate are one under the other (a narrow window). */
function stacked(): boolean {
	return !window.matchMedia('(min-width: 1024px)').matches;
}

async function choose(id: number): Promise<void> {
	chosenId.value = id;
	message.value = null;
	await loadCandidate(id);
	// In a narrow window the candidate opens under the list, so the page moves to it.
	if (stacked()) {
		await nextTick();
		detailPanel.value?.scrollIntoView({ block: 'start' });
	}
}

function backToList(): void {
	listPanel.value?.scrollIntoView({ block: 'start' });
}

/** Said after a draft collection was made: the card text is what visitors read. */
const READ_CARD_TEXT = 'Open the draft collection from the card\'s line and write its "Card text" there before you publish it: visitors read that sentence on the card.';

/** Said while the server works; the answer replaces it. */
function working(what: string): void {
	busy.value = true;
	message.value = { kind: 'wait', text: `${what} Please wait…` };
}

function decided(answer: DecisionAnswer, decision: 'approved' | 'rejected' | 'new' | 'send'): void {
	if (!answer.ok && !answer.suggestion) {
		message.value = { kind: 'error', text: why(answer) };
		return;
	}
	const sending = answer.sending ?? null;
	// What the person still has to do about what was sent (a draft made without its subject).
	const notice = answer.suggestion?.notice ? ` ${answer.suggestion.notice}` : '';
	// A draft collection was made or found: its card text is read before anybody publishes it.
	const draft = answer.suggestion?.collection_state === 'draft' ? ` ${READ_CARD_TEXT}` : '';
	if (decision === 'rejected') {
		message.value = { kind: 'done', text: 'Rejected. It stays rejected on later scans until you take the decision back.' };
	} else if (decision === 'new') {
		message.value = { kind: 'done', text: 'The decision was taken back. It is not decided again.' };
	} else if (sending === null) {
		message.value = { kind: 'done', text: 'Approved. Nothing is made from a card until you press "Create draft discovery collection".' };
	} else if (!sending.ok) {
		// "invalid" is a fault of what was sent, shown as one; anything else waits for the person.
		message.value = { kind: sending.errors.some((one) => one.code === 'invalid') ? 'error' : 'wait', text: `${decision === 'send' ? 'Not sent' : 'Approved, but not sent on yet'}: ${why(sending)}` };
	} else if (sending.already_there) {
		message.value = { kind: notice ? 'wait' : 'done', text: `${decision === 'send' ? 'Nothing to send' : 'Approved'}. It is there already, so nothing was added. ${answer.suggestion?.sent_to ?? ''}${draft}${notice}` };
	} else {
		message.value = { kind: notice ? 'wait' : 'done', text: `${decision === 'send' ? 'Sent on' : 'Approved and sent on'}. ${answer.suggestion?.sent_to ?? ''} Nothing was published, and no memory was filed or changed.${draft}${notice}` };
	}
}

async function decide(id: number, decision: 'approved' | 'rejected' | 'new'): Promise<void> {
	working(decision === 'approved' ? 'Approving.' : decision === 'rejected' ? 'Rejecting.' : 'Taking the decision back.');
	const answer = await api.decide(id, decision);
	await refresh();
	decided(answer, decision);
	busy.value = false;
}

async function send(id: number): Promise<void> {
	working('Sending.');
	const answer = await api.send(id);
	await refresh();
	decided(answer, 'send');
	busy.value = false;
}

async function setAside(id: number, title: string): Promise<void> {
	working('Setting the word aside.');
	const answer = await api.setAside(id);
	await refresh();
	message.value = answer.ok
		? { kind: 'done', text: `"${title}" is set aside as an everyday word. It has left the list of candidates, and from the next scan on it is no longer offered. You can put it back under "Everyday words".` }
		: { kind: 'error', text: why(answer) };
	busy.value = false;
}

async function putBack(phrase: string): Promise<void> {
	working('Putting the word back.');
	const answer = await api.putBack(phrase);
	await refresh();
	message.value = answer.ok
		? { kind: 'done', text: `"${phrase}" was put back. It is offered as a candidate again from the next scan on.` }
		: { kind: 'error', text: why(answer) };
	busy.value = false;
}

function tick(id: number, on: boolean): void {
	ticked.value = on ? [...ticked.value.filter((one) => one !== id), id] : ticked.value.filter((one) => one !== id);
}

function tickAll(on: boolean): void {
	ticked.value = on ? rows.value.map((row) => row.recommendation_id) : [];
}

/** "1 candidate", "3 candidates". */
function count(howMany: number, one: string, many: string): string {
	return `${number(howMany)} ${howMany === 1 ? one : many}`;
}

/** What one press of a "with the ticked" button did, in the words a person reads. */
function tickedMessage(action: TickedAction, answer: TickedAnswer): { kind: 'done' | 'wait'; text: string } {
	const candidates = count(answer.candidates ?? 0, 'candidate', 'candidates');
	const changed = answer.changed ?? 0;
	const left = answer.left ?? 0;
	const notReached = answer.not_reached?.length ?? 0;
	let text = '';
	if (action === 'set_aside') {
		text = `${count(changed, 'candidate was', 'candidates were')} set aside as everyday words. They have left the list of candidates, and from the next scan on they are no longer offered. You can put them back under "Everyday words".`;
	} else if (action === 'reject') {
		text = `Rejected ${count(changed, 'suggestion', 'suggestions')} of ${candidates}. They stay rejected on later scans until you take the decisions back.`;
		if (left > 0) {
			text += ` ${count(left, 'suggestion was left as it was, because it was decided or sent on before.', 'suggestions were left as they were, because they were decided or sent on before.')}`;
		}
	} else if (action === 'take_back') {
		text = `Took back ${count(changed, 'decision', 'decisions')} of ${candidates}. They are not decided again.`;
		if (left > 0) {
			text += ` ${count(left, 'suggestion was sent on already and stays as it is.', 'suggestions were sent on already and stay as they are.')}`;
		}
	} else {
		const sent = answer.sent ?? 0;
		const waiting = answer.waiting ?? 0;
		text = `Approved ${count(changed, 'suggestion', 'suggestions')} of ${candidates}: ${number(sent)} sent on to the historical dictionary, ${number(Math.max(0, changed - sent - waiting))} cards marked as approved. Nothing was published, and no memory was filed or changed.`;
		if (waiting > 0) {
			const first = answer.reasons?.[0];
			text += ` ${count(waiting, 'is', 'are')} approved but not sent on yet${first ? `, for example "${first.title}": ${first.message}` : '.'}`;
		}
		if (left > 0) {
			text += ` ${count(left, 'suggestion was left as it was, because it was decided or sent on before.', 'suggestions were left as they were, because they were decided or sent on before.')}`;
		}
	}
	if (notReached > 0) {
		text += ` ${count(notReached, 'candidate was', 'candidates were')} not reached in 20 seconds and ${notReached === 1 ? 'is' : 'are'} still ticked: press the button again.`;
	}
	return { kind: notReached > 0 || (answer.waiting ?? 0) > 0 ? 'wait' : 'done', text };
}

async function withTicked(action: TickedAction): Promise<void> {
	const ids = ticked.value.slice(0, MOST_TICKED);
	if (!ids.length) {
		return;
	}
	const many = count(ids.length, 'ticked candidate', 'ticked candidates');
	if (action === 'approve' && !window.confirm(`Approve everything suggested for the ${many}? Each subject is sent to the historical dictionary as a candidate entry and each rule as a draft rule, and that cannot be taken back here. Nothing is published and no memory is filed.`)) {
		return;
	}
	working(`Working on the ${many}.`);
	const answer = await api.withTicked(ids, action);
	ticked.value = answer.ok ? (answer.not_reached ?? []) : ticked.value;
	await refresh();
	message.value = answer.ok ? tickedMessage(action, answer) : { kind: 'error', text: why(answer) };
	busy.value = false;
}

async function putBackTicked(phrases: string[]): Promise<void> {
	if (!phrases.length) {
		return;
	}
	working(`Putting ${count(phrases.length, 'word', 'words')} back.`);
	const answer = await api.putBackTicked(phrases);
	await refresh();
	message.value = answer.ok
		? { kind: 'done', text: `${count(answer.changed ?? 0, 'word was', 'words were')} put back. They are offered as candidates again from the next scan on.` }
		: { kind: 'error', text: why(answer) };
	busy.value = false;
}

// A change of filter starts at page 1; typing waits a moment before it asks.
let typing: ReturnType<typeof setTimeout> | undefined;
watch(
	() => [filters.show, filters.placement],
	() => {
		filters.page = 1;
		void loadList();
	},
);
watch(
	() => filters.search,
	() => {
		clearTimeout(typing);
		typing = setTimeout(() => {
			filters.page = 1;
			void loadList();
		}, 300);
	},
);

function toPage(page: number): void {
	filters.page = page;
	void loadList();
}

onMounted(async () => {
	await loadOverview();
	if (overview.value?.run) {
		await Promise.all([loadList(), loadWords()]);
	}
});
</script>

<template>
	<p v-if="loadError" class="sma-notice" data-kind="error" role="alert">{{ loadError }}</p>
	<p v-else-if="!overview" class="sma-quiet" role="status">Reading the newest finished scan…</p>

	<div v-else-if="!overview.run" class="sma-notice">
		No scan has finished yet, so there are no candidates. Open <a :href="boot.scanUrl">Archive Analysis</a>, start a scan, and come back when it has finished.
	</div>

	<div v-else class="flex flex-col gap-3">
		<div class="sma-panel flex flex-wrap items-baseline gap-x-6 gap-y-1 px-3 py-2">
			<span>
				<strong>Newest finished scan:</strong> {{ overview.run.mode_label }}, finished {{ overview.run.finished_at }} (UTC),
				{{ number(overview.run.public_documents) }} public memories.
				<a :href="boot.scanUrl">Run a new scan</a>
			</span>
			<span class="sma-quiet">{{ overview.taxonomy.message }}</span>
			<span class="sma-quiet">{{ overview.discovery.message }}</span>
		</div>

		<p v-if="overview.waiting" class="sma-notice" data-kind="wait" role="note">
			Scan {{ overview.waiting }} has not finished yet, so this page still shows the scan that finished before it. If nobody has the Scan tab of <a :href="boot.scanUrl">Archive Analysis</a> open, that scan is waiting: an Administrator or a Manager
			opens it and presses “Go on with this scan”.
		</p>

		<p v-if="!mayDecide" class="sma-notice">You may read this page. Approving, rejecting and setting a word aside need the role Administrator, Manager or Historian.</p>

		<p v-if="message && view !== 'hierarchy'" class="sma-notice" :data-kind="message.kind" role="status" aria-live="polite">{{ message.text }}</p>

		<TabsRoot v-model="view">
			<TabsList class="sma-tabs" aria-label="Parts of the Laboratory">
				<TabsTrigger value="candidates" class="sma-tab">Candidates</TabsTrigger>
				<TabsTrigger value="everyday" class="sma-tab">Everyday words ({{ number(words.length) }})</TabsTrigger>
				<TabsTrigger value="hierarchy" class="sma-tab">Recommended hierarchy</TabsTrigger>
			</TabsList>

			<TabsContent value="candidates" class="pt-3">
				<div class="grid grid-cols-1 items-start gap-3 lg:grid-cols-[minmax(300px,2fr)_3fr]">
					<section ref="listPanel" class="sma-panel min-w-0 scroll-mt-[40px]" aria-label="Candidates">
						<div class="flex flex-wrap items-end gap-2 border-b border-[#c3c4c7] p-3">
							<label class="flex max-w-full min-w-0 flex-col gap-1">
								<span class="font-semibold">Show</span>
								<select v-model="filters.show" class="max-w-full">
									<option v-for="one in shows" :key="one.value" :value="one.value">{{ one.label }}</option>
								</select>
							</label>
							<label class="flex max-w-full min-w-0 flex-col gap-1">
								<span class="font-semibold">Where it would go</span>
								<select v-model="filters.placement" class="max-w-full">
									<option value="">Anywhere</option>
									<option v-for="(label, key) in overview.placements" :key="key" :value="key">{{ label }}</option>
								</select>
							</label>
							<label class="flex min-w-[10rem] flex-1 flex-col gap-1">
								<span class="font-semibold">Search the names</span>
								<input v-model="filters.search" type="search" class="w-full" />
							</label>
						</div>
						<CandidateList
							:rows="rows"
							:total="total"
							:page="filters.page"
							:per-page="PER_PAGE"
							:chosen-id="chosenId"
							:loading="listLoading"
							:states="overview.states"
							:ticked="ticked"
							:may-decide="mayDecide"
							:busy="busy"
							@choose="choose"
							@page="toPage"
							@tick="tick"
							@tick-all="tickAll"
							@with-ticked="withTicked"
						/>
					</section>

					<section ref="detailPanel" class="sma-panel min-h-[12rem] min-w-0 scroll-mt-[40px]" aria-label="The chosen candidate">
						<p v-if="candidate" class="m-0 border-b border-[#e2e4e7] px-3 py-2 lg:hidden"><a href="#" @click.prevent="backToList">↑ Back to the list of candidates</a></p>
						<p v-if="candidateLoading && !candidate" class="sma-quiet p-3" role="status">Reading the candidate…</p>
						<p v-else-if="!candidate" class="sma-quiet p-3">Choose a candidate in the list to see what speaks for it, its memories, a preview of its card, and what is suggested for it.</p>
						<CandidateDetail v-else :key="candidate.recommendation_id" :candidate="candidate" :overview="overview" :may-decide="mayDecide" :busy="busy" @decide="decide" @send="send" @set-aside="setAside" @put-back="putBack" @choose="choose" />
					</section>
				</div>
			</TabsContent>

			<TabsContent value="everyday" class="pt-3">
				<EverydayWords :words="words" :may-decide="mayDecide" :busy="busy" :most="MOST_TICKED" @put-back="putBack" @put-back-ticked="putBackTicked" />
			</TabsContent>

			<TabsContent value="hierarchy" class="pt-3">
				<RecommendedHierarchy />
			</TabsContent>
		</TabsRoot>
	</div>
</template>
