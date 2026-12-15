<script setup lang="ts">
/**
 * One line of the recommended hierarchy, in full.
 *
 * One job: show what the line would be, why it is (or is not) recommended, the memories
 * that support it and what it still needs, and hand a press of a button to the page.
 */
import { Check, Clock, PenLine, Send, Trash2, Undo2 } from 'lucide-vue-next';
import { computed } from 'vue';
import { number } from '../api';
import type { HierarchyLine, OtherPlugin, Part } from '../types';

const props = defineProps<{
	line: HierarchyLine;
	memories: { post_id: number; title: string; url: string }[] | null;
	parentTitle: string;
	mayDecide: boolean;
	busy: boolean;
	taxonomy: OtherPlugin | undefined;
}>();

const emit = defineEmits<{
	decide: [key: string, decision: 'approved' | 'rejected' | 'new'];
	propose: [key: string];
	makeAgain: [key: string];
	remove: [key: string];
	useIt: [line: HierarchyLine];
	choose: [key: string];
}>();

/** "History 165, Photographs 30, and 4 more". */
function parts(list: Part[], most = 8): string {
	const shown = list.slice(0, most).map((part) => `${part.label} ${number(part.memories)}`);
	return shown.join(', ') + (list.length > most ? `, and ${number(list.length - most)} more` : '');
}

const percent = (share: number): string => `${Math.round(share * 100)}%`;

const countWords = computed(() => {
	const line = props.line;
	if (line.verdict === 'missing' || line.verdict === 'waits') {
		return 'Cannot be counted yet';
	}
	return `The newest scan found ${number(line.memories)} ${line.memories === 1 ? 'public memory' : 'public memories'}`;
});
</script>

<template>
	<header class="border-b border-[#c3c4c7] p-3">
		<p class="sma-quiet m-0 text-[12px] uppercase tracking-wide">
			{{ line.placement_label }}<template v-if="parentTitle"> under “{{ parentTitle }}”</template> · {{ line.origin_label }}
		</p>
		<h2 class="m-0 text-[18px] font-semibold leading-snug" data-sma="line-title">{{ line.title }}</h2>
		<p class="mt-1 mb-0 flex flex-wrap items-center gap-2">
			<span class="sma-chip" :data-verdict="line.verdict">{{ line.verdict_label }}</span>
			<span v-if="line.status !== 'new' && line.status !== 'sent'" class="sma-chip" :data-state="line.status">{{ line.status_label }}</span>
			<span v-if="line.collection_state" class="sma-chip" :data-collection="line.collection_state">{{ line.collection_state === 'unknown' ? 'Collection made' : line.collection_label }}</span>
			<strong data-sma="line-count">{{ countWords }}</strong>
			<span v-if="line.passing > 0" class="sma-quiet">{{ number(line.passing) }} more only mention it in passing</span>
		</p>
	</header>

	<section class="border-b border-[#e2e4e7] p-3" aria-label="How it is shown">
		<h3 class="sma-heading">How it would be shown</h3>
		<p class="mt-1 mb-0"><strong>{{ line.presentation_label }}.</strong> {{ line.presentation_words }}</p>
		<p v-if="line.lists" class="mt-1 mb-0"><strong>What it lists:</strong> {{ line.lists }}</p>
		<p v-if="line.collection_state" class="sma-notice mt-2" :data-kind="line.collection_state === 'gone' ? 'wait' : undefined" role="note" data-sma="line-collection">
			<strong>{{ line.made_here ? 'A collection was made for it from here.' : `A collection with its name exists: “${line.exists_as?.title ?? line.title}”.` }}</strong>
			{{ line.collection_words }}
			<template v-if="line.collection_state === 'draft'"><a :href="line.collection_url">Open the draft collection</a> and read it before you publish it.</template>
			<template v-else-if="line.collection_state === 'gone'">Nothing shows it to visitors now. It can be made again.</template>
			<template v-else><template v-if="line.collection_url"><a :href="line.collection_url">Open the collection</a>.</template><template v-if="!line.made_here"> No second one is made; the collections under this line go inside that one.</template></template>
		</p>
		<p v-else-if="line.shown_inside" class="sma-notice mt-2" role="note" data-sma="line-shown-inside">{{ line.inside_words }}</p>
		<p v-if="line.numbers_words" class="mt-2 mb-0" data-sma="line-numbers"><strong>The numbers:</strong> {{ line.numbers_words }}</p>
		<p v-if="line.kept" class="sma-notice mt-2" data-kind="wait" role="note" data-sma="line-kept">{{ line.kept_words }}</p>
		<p v-if="line.sent_note" class="sma-notice mt-2" data-kind="wait" role="note"><strong>Still to do:</strong> {{ line.sent_note }}</p>
	</section>

	<section class="border-b border-[#e2e4e7] p-3" aria-label="Why">
		<h3 class="sma-heading">{{ line.verdict === 'recommended' ? 'Why it is recommended' : 'What was found' }}</h3>
		<ul class="mt-1 mb-0 list-disc pl-5">
			<li v-for="reason in line.reasons" :key="reason" class="m-0">{{ reason }}</li>
		</ul>
		<p v-if="line.registry" class="mt-2 mb-0"><strong>Names on record:</strong> {{ line.registry.sentence }} That number is never a reason for a collection.</p>
		<p v-if="line.pdf_once > 0" class="sma-quiet mt-1 mb-0">{{ number(line.pdf_once) }} more memories mention it once or twice in the PDF text only. They are not counted.</p>

		<template v-if="line.missing_data.length">
			<h3 class="sma-heading mt-3">Data that is missing</h3>
			<ul class="mt-1 mb-0 list-disc pl-5" data-sma="line-missing">
				<li v-for="missing in line.missing_data" :key="missing" class="m-0">{{ missing }}</li>
			</ul>
		</template>
	</section>

	<section v-if="line.verdict !== 'missing' && line.verdict !== 'waits'" class="border-b border-[#e2e4e7] p-3" aria-label="Supporting memories">
		<h3 class="sma-heading">Supporting memories</h3>
		<p v-if="memories === null" class="sma-quiet mt-1 mb-0" role="status">Reading the memories…</p>
		<p v-else-if="!memories.length" class="sma-quiet mt-1 mb-0">No public memory supports it.</p>
		<template v-else>
			<p class="sma-quiet mt-1 mb-0">The newest {{ number(memories.length) }} of its {{ number(line.memories) }}. A name opens the memory: its edit screen if you may change it, otherwise its page on the website.</p>
			<ol class="mt-1 mb-0 list-decimal pl-6" data-sma="line-memories">
				<li v-for="memory in memories" :key="memory.post_id" class="m-0">
					<a v-if="memory.url" :href="memory.url">{{ memory.title }}</a>
					<template v-else>{{ memory.title }}</template>
				</li>
			</ol>
		</template>

		<template v-if="line.found.length">
			<h3 class="sma-heading mt-3">The words it was counted from</h3>
			<p class="mt-1 mb-0">
				<template v-for="(found, at) in line.found.filter((one) => one.memories > 0)" :key="found.phrase">{{ at ? ', ' : '' }}{{ found.is_pattern ? found.phrase : `“${found.phrase}”` }} {{ number(found.memories) }}</template>
				<span class="sma-quiet"> (the memories counted here that have it in the title or the Subject field; a memory with two of them is counted once in the total)</span>
			</p>
		</template>

		<template v-if="line.groups.length">
			<h3 class="sma-heading mt-3">Its groups ({{ number(line.groups_total) }})</h3>
			<table class="sma-table mt-1">
				<thead>
					<tr>
						<th scope="col">Group</th>
						<th scope="col" class="sma-num">Names</th>
						<th scope="col" class="sma-num">Public memories</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="group in line.groups.slice(0, 12)" :key="group.key">
						<td>{{ group.label }}</td>
						<td class="sma-num">{{ number(group.names) }}</td>
						<td class="sma-num">{{ number(group.memories) }}</td>
					</tr>
				</tbody>
			</table>
			<p v-if="line.groups_total > 12" class="sma-quiet mt-1 mb-0">And {{ number(line.groups_total - 12) }} more groups.</p>
		</template>

		<template v-if="line.by_category.length">
			<h3 class="sma-heading mt-3">What its memories are</h3>
			<p class="mt-1 mb-0"><strong>By archival category:</strong> {{ parts(line.by_category) }}</p>
			<p v-if="line.by_decade.length" class="mt-1 mb-0"><strong>By decade:</strong> {{ parts(line.by_decade) }}</p>
			<p v-if="line.by_state.length" class="mt-1 mb-0"><strong>By state:</strong> {{ parts(line.by_state) }}</p>
			<p class="sma-quiet mt-1 mb-0">A memory with two categories is counted under both, so the parts can add up to more than the whole.</p>
		</template>
	</section>

	<section v-if="line.under || line.siblings.length || line.published.length" class="border-b border-[#e2e4e7] p-3" aria-label="Overlap">
		<h3 class="sma-heading">Overlap</h3>
		<p v-if="line.under" class="mt-1 mb-0">
			The {{ number(line.under.lines) }} recommended {{ line.under.lines === 1 ? 'line' : 'lines' }} under it hold <strong>{{ number(line.under.distinct) }} distinct public memories</strong>. Added up line by line they come to
			{{ number(line.under.added_up) }}, because a memory can be in more than one. No memory is counted twice in the first number.
		</p>
		<table v-if="line.siblings.length" class="sma-table mt-2">
			<thead>
				<tr>
					<th scope="col">Beside it</th>
					<th scope="col" class="sma-num">Shared memories</th>
					<th scope="col" class="sma-num">Share</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="sibling in line.siblings" :key="sibling.key">
					<td>
						<a href="#" @click.prevent="emit('choose', sibling.key)">{{ sibling.title }}</a>
						<strong v-if="sibling.much_the_same"> · much the same memories</strong>
					</td>
					<td class="sma-num">{{ number(sibling.shared) }}</td>
					<td class="sma-num">{{ percent(sibling.share) }}</td>
				</tr>
			</tbody>
		</table>
		<table v-if="line.published.length" class="sma-table mt-2">
			<thead>
				<tr>
					<th scope="col">Published collection</th>
					<th scope="col" class="sma-num">Shared memories</th>
					<th scope="col" class="sma-num">Share</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="collection in line.published" :key="collection.collection_id">
					<td>{{ collection.title }}</td>
					<td class="sma-num">{{ number(collection.shared) }}</td>
					<td class="sma-num">{{ percent(collection.share) }}</td>
				</tr>
			</tbody>
		</table>
	</section>

	<section class="border-b border-[#e2e4e7] p-3" aria-label="What it needs">
		<h3 class="sma-heading">Terms and rules it needs</h3>
		<p class="mt-1 mb-0" data-sma="line-needs">
			<span v-if="line.needs.state_label" class="sma-chip mr-1" :data-needs="line.needs.state">{{ line.needs.state_label }}</span>
			{{ line.needs.words }}
		</p>
		<template v-if="line.needs.kind === 'subject'">
			<p class="mt-1 mb-0"><strong>The rule would find:</strong> the words {{ line.needs.phrases.map((phrase) => `“${phrase}”`).join(', ') }}<template v-if="line.needs.patterns.length">, and {{ line.needs.patterns.join(', ') }}</template>, in the title or the Subject field.</p>
			<p v-if="line.needs.with.length" class="mt-1 mb-0"><strong>Only together with:</strong> {{ line.needs.with.map((phrase) => `“${phrase}”`).join(' or ') }}.</p>
			<p v-if="line.needs.exclude.length" class="mt-1 mb-0"><strong>And leave out:</strong> {{ line.needs.exclude.map((phrase) => `“${phrase}”`).join(', ') }}.</p>
			<p v-if="taxonomy && taxonomy.words" class="sma-quiet mt-1 mb-0">{{ taxonomy.words }}</p>
		</template>
	</section>

	<section v-if="mayDecide" class="p-3" aria-label="Your decision">
		<h3 class="sma-heading">Your decision</h3>
		<p v-if="line.verdict === 'seen'" class="mt-1">The scan does not recommend this. If it is a subject of Scouting history, make it a recommendation of your own; the title and the words are filled in for you.</p>
		<p v-else-if="line.kept && line.status === 'approved'" class="mt-1" data-sma="kept-approved">It is approved, and it stays approved. If you take the approval back, it cannot be approved again until a scan finds enough for it.</p>
		<p v-else-if="!line.may_decide && line.status !== 'sent'" class="mt-1">It cannot be approved: {{ line.verdict === 'missing' ? 'the site holds nothing to count it from.' : line.verdict === 'waits' ? 'Scouting Memories Discovery has not given the list of names it needs yet.' : 'the archive does not hold enough for it yet.' }} It is examined again at every scan.</p>
		<p v-else-if="line.may_make_again" class="mt-1">Its collection was removed. Set the line back to approved, and an administrator makes a new draft for it with “Create the draft collections”.</p>
		<p v-else-if="line.status === 'sent'" class="mt-1">Its collection was made, so the line can no longer be changed here. Change the collection in Scouting Memories Discovery.</p>

		<div class="mt-2 flex flex-wrap items-center gap-2">
			<button v-if="line.verdict === 'seen'" type="button" class="button inline-flex items-center gap-1" :disabled="busy" @click="emit('useIt', line)">
				<PenLine class="sma-icon" aria-hidden="true" /> Use it for a recommendation of my own
			</button>
			<template v-else-if="line.may_decide && line.status === 'new'">
				<button type="button" class="button button-primary inline-flex items-center gap-1" :disabled="busy" data-sma="approve" @click="emit('decide', line.key, 'approved')">
					<Check class="sma-icon" aria-hidden="true" /> Approve
				</button>
				<button type="button" class="button inline-flex items-center gap-1" :disabled="busy" data-sma="not-now" @click="emit('decide', line.key, 'rejected')">
					<Clock class="sma-icon" aria-hidden="true" /> Not now
				</button>
			</template>
			<template v-else-if="line.may_take_back && line.status === 'approved'">
				<button v-if="line.needs.may_propose && taxonomy?.can" type="button" class="button inline-flex items-center gap-1" :disabled="busy" data-sma="propose" @click="emit('propose', line.key)">
					<Send class="sma-icon" aria-hidden="true" /> Propose its subject and rule to the historical dictionary
				</button>
				<button type="button" class="button inline-flex items-center gap-1" :disabled="busy" data-sma="take-back" @click="emit('decide', line.key, 'new')">
					<Undo2 class="sma-icon" aria-hidden="true" /> Take the approval back
				</button>
			</template>
			<button v-else-if="line.may_take_back && line.status === 'rejected'" type="button" class="button inline-flex items-center gap-1" :disabled="busy" data-sma="take-back" @click="emit('decide', line.key, 'new')">
				<Undo2 class="sma-icon" aria-hidden="true" /> Take “Not now” back
			</button>
			<button v-if="line.may_make_again" type="button" class="button button-primary inline-flex items-center gap-1" :disabled="busy" data-sma="make-again" @click="emit('makeAgain', line.key)">
				<Undo2 class="sma-icon" aria-hidden="true" /> Make its collection again
			</button>
			<button v-if="line.may_remove" type="button" class="button inline-flex items-center gap-1" :disabled="busy" data-sma="remove" @click="emit('remove', line.key)">
				<Trash2 class="sma-icon" aria-hidden="true" /> Remove my recommendation
			</button>
		</div>
		<p v-if="line.status === 'approved' && !line.collection_state && !line.shown_inside" class="sma-quiet mt-2 mb-0" data-sma="approved-waits">It is approved and has no collection yet. An administrator makes its draft collection with “Create the draft collections” above the tree.</p>
	</section>
</template>
