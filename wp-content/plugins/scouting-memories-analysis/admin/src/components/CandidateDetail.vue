<script setup lang="ts">
/**
 * One candidate.
 *
 * One job: show what speaks for the candidate, its memories, a preview of its card and what
 * is suggested for it, and say which button a person pressed. It decides nothing itself.
 */
import { Check, FolderPlus, Send, Undo2, X } from 'lucide-vue-next';
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { api, number, why } from '../api';
import type { Candidate, MemoryRow, Overview, Suggestion } from '../types';
import PageNav from './PageNav.vue';

const props = defineProps<{ candidate: Candidate; overview: Overview; mayDecide: boolean; busy: boolean }>();

const emit = defineEmits<{
	decide: [id: number, decision: 'approved' | 'rejected' | 'new'];
	send: [id: number];
	setAside: [id: number, title: string];
	putBack: [phrase: string];
	choose: [id: number];
}>();

const tab = ref<'evidence' | 'memories' | 'preview'>('evidence');

// The memories are read a page at a time, the first time the tab is opened.
const memories = ref<MemoryRow[]>([]);
const memoriesTotal = ref(0);
const memoriesPage = ref(1);
const memoriesPerPage = ref(20);
const memoriesState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');
const memoriesError = ref('');
const memoriesPages = computed(() => Math.max(1, Math.ceil(memoriesTotal.value / memoriesPerPage.value)));

async function loadMemories(page: number): Promise<void> {
	memoriesState.value = 'loading';
	const answer = await api.memories(props.candidate.recommendation_id, page);
	if (!answer.ok) {
		memoriesState.value = 'error';
		memoriesError.value = why(answer);
		return;
	}
	memories.value = answer.rows;
	memoriesTotal.value = answer.total;
	memoriesPerPage.value = answer.per_page;
	memoriesPage.value = page;
	memoriesState.value = 'ready';
}

watch(tab, (now) => {
	if (now === 'memories' && memoriesState.value === 'idle') {
		void loadMemories(1);
	}
});

const largestKind = computed(() => Math.max(1, ...props.candidate.preview.kinds.map((kind) => kind.count)));

function goesToDictionary(suggestion: Suggestion): boolean {
	return suggestion.type !== 'discovery_card';
}
</script>

<template>
	<header class="flex flex-wrap items-start gap-3 border-b border-[#c3c4c7] p-3">
		<span class="sma-score" :title="`Score ${candidate.score} of 100`">{{ candidate.score }}</span>
		<div class="min-w-0 flex-1">
			<h2 class="sma-heading !text-[18px]">{{ candidate.title }}</h2>
			<p class="sma-quiet m-0">
				{{ candidate.placement_label }} · {{ number(candidate.public_memories) }} public {{ candidate.public_memories === 1 ? 'memory' : 'memories' }}: {{ number(candidate.named) }} {{ candidate.named === 1 ? 'names' : 'name' }} it in the title or the Subject field, {{ number(candidate.repeated) }} more {{ candidate.repeated === 1 ? 'repeats' : 'repeat' }} it
				<template v-if="candidate.passing > 0"> · {{ number(candidate.passing) }} only {{ candidate.passing === 1 ? 'mentions' : 'mention' }} it in passing (not counted)</template>
			</p>
			<p v-if="candidate.inside" class="m-0">
				Sits inside the wider subject
				<a v-if="candidate.inside_id" href="#" @click.prevent="emit('choose', candidate.inside_id)">“{{ candidate.inside }}”</a>
				<template v-else>“{{ candidate.inside }}”</template>.
			</p>
			<p v-else-if="candidate.goes_with" class="m-0">Belongs with the stronger candidate “{{ candidate.goes_with }}”.</p>
		</div>
	</header>

	<TabsRoot v-model="tab">
		<TabsList class="sma-tabs px-1" aria-label="About this candidate">
			<TabsTrigger value="evidence" class="sma-tab">What speaks for it</TabsTrigger>
			<TabsTrigger value="memories" class="sma-tab">Its memories ({{ number(candidate.named + candidate.repeated) }})</TabsTrigger>
			<TabsTrigger value="preview" class="sma-tab">Preview of the card</TabsTrigger>
		</TabsList>

		<TabsContent value="evidence" class="flex flex-col gap-4 p-3">
			<div>
				<h3 class="sma-heading">How the score of {{ candidate.score }} is made up</h3>
				<table class="sma-table mt-1">
					<tbody>
						<tr v-for="part in candidate.score_parts" :key="part.why">
							<td class="sma-num w-[4em] font-semibold">{{ part.points > 0 ? '+' : '' }}{{ part.points }}</td>
							<td>{{ part.why }}</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div>
				<h3 class="sma-heading">Its phrases</h3>
				<table class="sma-table mt-1">
					<thead>
						<tr>
							<th scope="col">Phrase</th>
							<th scope="col" class="sma-num">Memories</th>
							<th scope="col" class="sma-num">Weight</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="phrase in candidate.phrases" :key="phrase.term">
							<td>{{ phrase.term }}</td>
							<td class="sma-num">{{ number(phrase.document_frequency) }}</td>
							<td class="sma-num">{{ phrase.tfidf.toFixed(2) }}</td>
						</tr>
					</tbody>
				</table>
				<p v-if="candidate.other_spellings.length" class="mt-2 mb-0"><strong>Counted with it (plural or singular):</strong> {{ candidate.other_spellings.join(', ') }}</p>
				<p v-if="candidate.narrower.length" class="mt-2 mb-0"><strong>Narrower subjects inside it:</strong> {{ candidate.narrower.join(', ') }}</p>
				<p v-if="candidate.pieces.length" class="mt-2 mb-0"><strong>Shorter phrases that are only pieces of it:</strong> {{ candidate.pieces.join(', ') }}</p>
				<p v-if="candidate.found_with.length" class="mt-2 mb-0"><strong>Often typed in the same memories:</strong> {{ candidate.found_with.join(', ') }}</p>
			</div>

			<div>
				<h3 class="sma-heading">What it overlaps with</h3>
				<p v-if="candidate.approved_subject" class="mt-1 mb-0">It is an approved subject of the historical dictionary already (key {{ candidate.approved_subject }}).</p>
				<p v-if="candidate.listed_by.length" class="mt-1 mb-0" data-sma="listed-by">{{ candidate.listed_by.length === 1 ? 'A published collection lists this subject' : 'Published collections list this subject' }} already: {{ candidate.listed_by.map((title) => `“${title}”`).join(' and ') }}.</p>
				<p v-if="candidate.in_index" class="mt-1 mb-0">It is in the lodge, camp and council index already: {{ candidate.in_index }}.</p>
				<p v-if="candidate.is_subject_value" class="mt-1 mb-0">People typed it in the Subject field as it stands.</p>
				<p v-if="!candidate.overlap_terms.length && !candidate.overlap_collections.length" class="sma-quiet mt-1 mb-0">Its memories share no term and no published collection to speak of.</p>
				<table v-if="candidate.overlap_terms.length" class="sma-table mt-1">
					<thead>
						<tr>
							<th scope="col">Its memories are also filed under</th>
							<th scope="col" class="sma-num">Shared</th>
							<th scope="col" class="sma-num">Filed there in all</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="term in candidate.overlap_terms" :key="term.taxonomy + term.name">
							<td>{{ term.taxonomy }}: {{ term.name }}</td>
							<td class="sma-num">{{ number(term.shared) }}</td>
							<td class="sma-num">{{ number(term.memories) }}</td>
						</tr>
					</tbody>
				</table>
				<table v-if="candidate.overlap_collections.length" class="sma-table mt-1">
					<thead>
						<tr>
							<th scope="col">Published collection</th>
							<th scope="col" class="sma-num">Shared memories</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="collection in candidate.overlap_collections" :key="collection.collection_id">
							<td>{{ collection.title }}</td>
							<td class="sma-num">{{ number(collection.shared) }}</td>
						</tr>
					</tbody>
				</table>
			</div>
		</TabsContent>

		<TabsContent value="memories" class="p-3">
			<p v-if="memoriesState === 'loading' && !memories.length" class="sma-quiet m-0" role="status">Reading the memories…</p>
			<p v-else-if="memoriesState === 'error'" class="sma-notice" data-kind="error" role="alert">{{ memoriesError }}</p>
			<template v-else>
				<p class="sma-quiet mt-0">The {{ number(memoriesTotal) }} public memories that are about it, those that name it in the title or the Subject field first. A memory that only mentions it in passing is not listed. A name opens the memory: its edit screen if you may change it, otherwise its page on the website.</p>
				<table class="sma-table">
					<thead>
						<tr>
							<th scope="col">Memory</th>
							<th scope="col">Where it is found</th>
							<th scope="col" class="sma-num">Times</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="memory in memories" :key="memory.post_id">
							<td>
								<a v-if="memory.url" :href="memory.url">{{ memory.title }}</a>
								<template v-else>{{ memory.title }}</template>
							</td>
							<td>{{ memory.where }}</td>
							<td class="sma-num">{{ number(memory.times) }}</td>
						</tr>
					</tbody>
				</table>
				<PageNav class="mt-3" :page="memoriesPage" :pages="memoriesPages" :disabled="memoriesState === 'loading'" label="Pages of memories" @go="loadMemories" />
			</template>
		</TabsContent>

		<TabsContent value="preview" class="flex flex-wrap items-start gap-6 p-3">
			<div class="sma-card">
				<p class="sma-quiet m-0 text-[12px] uppercase tracking-wide">{{ candidate.placement_label }}</p>
				<p class="m-0 text-[20px] font-semibold leading-snug">{{ candidate.preview.title }}</p>
				<p class="mt-2 mb-0 text-[28px] font-semibold leading-none">{{ number(candidate.preview.expected_count) }}</p>
				<p class="sma-quiet m-0">public memories expected</p>
				<p v-if="candidate.preview.description" class="mt-2 mb-0">{{ candidate.preview.description }}</p>
				<p class="sma-quiet mt-2 mb-0" data-sma="card-text-note">No card text is sent. A historian writes the sentence a visitor reads on the card, in the draft collection under “Card text”, before it is published.</p>
			</div>
			<div class="min-w-[16rem] flex-1">
				<h3 class="sma-heading">Preview count by kind of memory</h3>
				<p v-if="!candidate.preview.kinds.length" class="sma-quiet mt-1">Its memories are in no category.</p>
				<ul class="m-0 mt-1 list-none p-0">
					<li v-for="kind in candidate.preview.kinds" :key="kind.name" class="m-0 flex items-center gap-2 py-1">
						<span class="w-[9em] flex-none">{{ kind.name }}</span>
						<span class="h-[10px] rounded-sm bg-[#2271b1]" :style="{ width: `${Math.max(2, Math.round((kind.count / largestKind) * 100) * 0.5)}%` }" aria-hidden="true"></span>
						<span class="sma-num">{{ number(kind.count) }}</span>
					</li>
				</ul>
				<p class="sma-quiet mt-2 mb-0">A memory can be of more than one kind, so the kinds can add up to more than the card holds.</p>
				<p class="mt-2 mb-0">
					<template v-if="candidate.preview.listed_now === null">How many the public would see today cannot be counted: {{ overview.discovery.state === 'on' ? 'Discovery did not answer for this card.' : 'Scouting Memories Discovery is not switched on.' }}</template>
					<template v-else>Listed for the public today under the subject “{{ candidate.preview.entry_key }}”: {{ number(candidate.preview.listed_now) }}. The rest show once their memories are filed under the subject.</template>
				</p>
			</div>
		</TabsContent>
	</TabsRoot>

	<section class="border-t border-[#c3c4c7] p-3" aria-label="What is suggested">
		<h3 class="sma-heading">What is suggested</h3>
		<p class="sma-quiet mt-1">Each line is decided by itself. Approve the subject before its rule, and a wider subject before a narrower one.</p>

		<ul class="m-0 list-none p-0">
			<li v-for="suggestion in candidate.suggestions" :key="suggestion.recommendation_id" class="m-0 border-t border-[#e2e4e7] py-3">
				<div class="flex flex-wrap items-baseline gap-2">
					<strong>{{ suggestion.label }}</strong>
					<span class="sma-chip" :data-state="suggestion.status">{{ suggestion.status_label }}</span>
					<span v-if="suggestion.decided_at" class="sma-quiet">{{ suggestion.decided_at }} (UTC)</span>
				</div>
				<p class="mt-1 mb-0">{{ suggestion.summary }}</p>
				<p v-if="suggestion.reason" class="mt-1 mb-0"><strong>Why it is suggested:</strong> {{ suggestion.reason }}</p>
				<p v-if="suggestion.sent_to" class="mt-1 mb-0">
					<strong>Where it went:</strong> {{ suggestion.sent_to }}
					<template v-if="suggestion.edit_url && suggestion.collection_state === 'draft'"><a :href="suggestion.edit_url">Open the draft collection</a> and write its “Card text” there before you publish it.</template>
					<a v-else-if="suggestion.edit_url" :href="suggestion.edit_url">Open the collection</a>
				</p>
				<p v-if="suggestion.notice" class="sma-notice mt-2 mb-0" data-kind="wait" role="note">
					<strong>Still to do:</strong> {{ suggestion.notice }}
				</p>

				<div v-if="mayDecide" class="mt-2 flex flex-wrap items-center gap-2">
					<template v-if="suggestion.status === 'new'">
						<button type="button" class="button button-primary inline-flex items-center gap-1" :disabled="busy" @click="emit('decide', suggestion.recommendation_id, 'approved')">
							<Check class="sma-icon" aria-hidden="true" /> Approve
						</button>
						<button type="button" class="button inline-flex items-center gap-1" :disabled="busy" @click="emit('decide', suggestion.recommendation_id, 'rejected')">
							<X class="sma-icon" aria-hidden="true" /> Reject
						</button>
					</template>

					<template v-else-if="suggestion.status === 'approved'">
						<button v-if="goesToDictionary(suggestion)" type="button" class="button button-primary inline-flex items-center gap-1" :disabled="busy" @click="emit('send', suggestion.recommendation_id)">
							<Send class="sma-icon" aria-hidden="true" /> Send to the historical dictionary
						</button>
						<button v-else-if="overview.discovery.ready" type="button" class="button button-primary inline-flex items-center gap-1" :disabled="busy" @click="emit('send', suggestion.recommendation_id)">
							<FolderPlus class="sma-icon" aria-hidden="true" /> Create draft discovery collection
						</button>
						<button type="button" class="button inline-flex items-center gap-1" :disabled="busy" @click="emit('decide', suggestion.recommendation_id, 'new')">
							<Undo2 class="sma-icon" aria-hidden="true" /> Take the approval back
						</button>
						<span v-if="!goesToDictionary(suggestion) && !overview.discovery.ready" class="sma-quiet basis-full">“Create draft discovery collection” is not offered: {{ overview.discovery.message }}</span>
					</template>

					<button v-else-if="suggestion.status === 'rejected'" type="button" class="button inline-flex items-center gap-1" :disabled="busy" @click="emit('decide', suggestion.recommendation_id, 'new')">
						<Undo2 class="sma-icon" aria-hidden="true" /> Take the rejection back
					</button>

					<span v-else class="sma-quiet">It was sent on, so it can no longer be changed here. Change it where it went.</span>
				</div>
			</li>
		</ul>
	</section>

	<section v-if="mayDecide" class="border-t border-[#c3c4c7] p-3" aria-label="Everyday word">
		<h3 class="sma-heading">Not a subject at all?</h3>
		<template v-if="candidate.everyday">
			<p class="mt-1">“{{ candidate.title }}” is set aside as an everyday word. The next scan does not offer it.</p>
			<button type="button" class="button inline-flex items-center gap-1" :disabled="busy" @click="emit('putBack', candidate.phrase)">
				<Undo2 class="sma-icon" aria-hidden="true" /> Put “{{ candidate.title }}” back
			</button>
		</template>
		<template v-else>
			<p class="mt-1">If “{{ candidate.title }}” is an everyday word and not a subject (like “Meeting” or “Book”), set it aside. It leaves this list now and is not offered again. No memory is changed, and you can put it back.</p>
			<button type="button" class="button inline-flex items-center gap-1" :disabled="busy" @click="emit('setAside', candidate.recommendation_id, candidate.title)">
				<X class="sma-icon" aria-hidden="true" /> Set aside as an everyday word
			</button>
		</template>
	</section>
</template>
