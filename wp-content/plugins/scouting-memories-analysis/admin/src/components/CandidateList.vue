<script setup lang="ts">
/**
 * The list of candidates.
 *
 * One job: draw one page of candidates, highest score first, with a tick box on each, and
 * say which one a person chose, which they ticked, which page they asked for, and which
 * button "with the ticked" they pressed. It decides nothing itself.
 */
import { Check, Undo2, X } from 'lucide-vue-next';
import { computed } from 'vue';
import { number } from '../api';
import type { CandidateRow, Status, TickedAction } from '../types';
import PageNav from './PageNav.vue';

const props = defineProps<{
	rows: CandidateRow[];
	total: number;
	page: number;
	perPage: number;
	chosenId: number;
	loading: boolean;
	states: Record<Status, string>;
	ticked: number[];
	mayDecide: boolean;
	busy: boolean;
}>();

const emit = defineEmits<{ choose: [id: number]; page: [page: number]; tick: [id: number, on: boolean]; tickAll: [on: boolean]; withTicked: [action: TickedAction] }>();

const pages = computed(() => Math.max(1, Math.ceil(props.total / props.perPage)));
const allTicked = computed(() => props.rows.length > 0 && props.rows.every((row) => props.ticked.includes(row.recommendation_id)));

const KINDS: Record<string, string> = {
	subject: 'Subject',
	taxonomy_term: 'Narrower subject',
	classification_rule: 'Rule',
	discovery_card: 'Card',
};

/** The decided suggestions of a row, as short chips: "Subject: Sent on". */
function chips(row: CandidateRow): { text: string; state: Status }[] {
	return row.suggestions.filter((one) => one.status !== 'new').map((one) => ({ text: `${KINDS[one.type] ?? one.type}: ${props.states[one.status] ?? one.status}`, state: one.status }));
}

function checked(event: Event): boolean {
	return (event.target as HTMLInputElement).checked;
}
</script>

<template>
	<p class="sma-quiet m-0 px-3 py-2" role="status" aria-live="polite">
		<template v-if="loading">Reading the candidates…</template>
		<template v-else-if="total === 0">No candidate fits what you chose.</template>
		<template v-else>{{ number(total) }} {{ total === 1 ? 'candidate' : 'candidates' }}, highest score first. Page {{ page }} of {{ pages }}.</template>
	</p>

	<div v-if="mayDecide && rows.length" class="sma-ticked flex flex-col gap-2 border-y border-[#e2e4e7] bg-[#f6f7f7] px-3 py-2" role="group" aria-label="With the ticked candidates">
		<label class="flex items-center gap-2">
			<input type="checkbox" class="!m-0" :checked="allTicked" :disabled="busy" @change="emit('tickAll', checked($event))" />
			<span>Tick all {{ rows.length }} on this page</span>
			<span class="sma-quiet" aria-live="polite">· {{ ticked.length }} ticked</span>
		</label>
		<div class="flex flex-wrap items-center gap-1">
			<span class="font-semibold">With the ticked:</span>
			<button type="button" class="button inline-flex items-center gap-1" :disabled="busy || !ticked.length" @click="emit('withTicked', 'approve')"><Check class="sma-icon" aria-hidden="true" /> Approve all</button>
			<button type="button" class="button inline-flex items-center gap-1" :disabled="busy || !ticked.length" @click="emit('withTicked', 'reject')"><X class="sma-icon" aria-hidden="true" /> Reject all</button>
			<button type="button" class="button inline-flex items-center gap-1" :disabled="busy || !ticked.length" @click="emit('withTicked', 'take_back')"><Undo2 class="sma-icon" aria-hidden="true" /> Take decisions back</button>
			<button type="button" class="button inline-flex items-center gap-1" :disabled="busy || !ticked.length" @click="emit('withTicked', 'set_aside')"><X class="sma-icon" aria-hidden="true" /> Set aside as everyday words</button>
		</div>
	</div>

	<ul class="m-0 list-none p-0">
		<li v-for="row in rows" :key="row.recommendation_id" class="m-0 flex items-stretch border-b border-[#e2e4e7]">
			<label v-if="mayDecide" class="flex flex-none items-start bg-white pt-[13px] pr-1 pl-3">
				<input type="checkbox" class="!m-0" :checked="ticked.includes(row.recommendation_id)" :disabled="busy" :aria-label="`Tick ${row.title}`" @change="emit('tick', row.recommendation_id, checked($event))" />
			</label>
			<button type="button" class="sma-row !border-b-0" :aria-current="row.recommendation_id === chosenId ? 'true' : undefined" @click="emit('choose', row.recommendation_id)">
				<span class="flex items-start gap-3">
					<span class="sma-score" :title="`Score ${row.score} of 100`">{{ row.score }}</span>
					<span class="min-w-0 flex-1">
						<span class="block text-[14px] font-semibold">{{ row.title }}</span>
						<span class="sma-quiet block">
							{{ row.placement_label }} · {{ number(row.public_memories) }} public {{ row.public_memories === 1 ? 'memory' : 'memories' }} ({{ number(row.named) }} {{ row.named === 1 ? 'names' : 'name' }} it)
							<template v-if="row.inside"> · inside “{{ row.inside }}”</template>
							<template v-else-if="row.goes_with"> · goes with “{{ row.goes_with }}”</template>
						</span>
						<span v-if="chips(row).length || row.everyday || row.is_subject_value" class="mt-1 flex flex-wrap gap-1">
							<span v-if="row.everyday" class="sma-chip">Everyday word</span>
							<span v-if="row.is_subject_value" class="sma-chip">Typed in the Subject field</span>
							<span v-for="chip in chips(row)" :key="chip.text" class="sma-chip" :data-state="chip.state">{{ chip.text }}</span>
						</span>
					</span>
				</span>
			</button>
		</li>
	</ul>

	<PageNav class="p-3" :page="page" :pages="pages" :disabled="loading" label="Pages of candidates" @go="emit('page', $event)" />
</template>
