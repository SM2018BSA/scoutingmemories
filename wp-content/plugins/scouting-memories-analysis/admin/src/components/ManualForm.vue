<script setup lang="ts">
/**
 * "Add a recommendation of my own".
 *
 * One job: let a historian write a line of the hierarchy (its title, where it sits, how it
 * is shown and what it lists) and hand it to the page. The server checks every box again
 * and examines the line like any other, so its number of memories shows at once.
 */
import { Plus, X } from 'lucide-vue-next';
import { computed, reactive, watch } from 'vue';
import { number } from '../api';
import type { ConditionKind, ManualInput } from '../types';

const props = defineProps<{
	modes: { value: string; label: string }[];
	parents: { value: string; label: string }[];
	kinds: ConditionKind[];
	busy: boolean;
	/** A title and words to start from (a word the scan saw often). */
	start: { title: string; phrases: string } | null;
}>();

const emit = defineEmits<{ add: [input: ManualInput]; cancel: [] }>();

const blank = (): ManualInput => ({
	title: '',
	parent_key: '',
	presentation: 'content_listing',
	lists: 'terms',
	conditions: [{ taxonomy: '', slug: '', has: true }],
	phrases: '',
	inherit: false,
});

const form = reactive<ManualInput>(blank());

watch(
	() => props.start,
	(start) => {
		Object.assign(form, blank());
		if (start) {
			form.title = start.title;
			form.phrases = start.phrases;
			form.lists = 'phrases';
		}
	},
	{ immediate: true },
);

// What it lists decides the usual way of showing it; the person can still change it.
watch(
	() => form.lists,
	(lists) => {
		form.presentation = lists === 'collections' ? 'navigation_grid' : 'content_listing';
	},
);

// A line under another usually narrows it: the box is ticked when a place under a line is chosen.
watch(
	() => form.parent_key,
	(parent) => {
		form.inherit = parent !== '';
	},
);

const termsOf = (taxonomy: string) => props.kinds.find((kind) => kind.taxonomy === taxonomy)?.terms ?? [];
const canAddCondition = computed(() => form.conditions.length < 3);

function addCondition(): void {
	if (canAddCondition.value) {
		form.conditions.push({ taxonomy: '', slug: '', has: true });
	}
}

function removeCondition(at: number): void {
	form.conditions.splice(at, 1);
}

function submit(): void {
	emit('add', {
		...form,
		conditions: form.lists === 'terms' ? form.conditions.filter((condition) => condition.taxonomy !== '') : [],
		phrases: form.lists === 'phrases' ? form.phrases : '',
	});
}
</script>

<template>
	<form class="sma-panel flex flex-col gap-3 p-3" aria-label="Add a recommendation of my own" data-sma="manual-form" @submit.prevent="submit">
		<h3 class="sma-heading">Add a recommendation of my own</h3>
		<p class="sma-quiet m-0">It is kept with your name on it and examined like every other line: after “Add it”, the tree shows how many public memories it would list. Nothing is made on the website.</p>

		<div class="grid grid-cols-1 gap-3 md:grid-cols-3">
			<label class="flex min-w-0 flex-col gap-1">
				<span class="font-semibold">Title</span>
				<input v-model="form.title" type="text" maxlength="120" class="w-full" data-sma="manual-title" />
			</label>
			<label class="flex min-w-0 flex-col gap-1">
				<span class="font-semibold">Where it sits</span>
				<select v-model="form.parent_key" class="w-full max-w-full" data-sma="manual-parent">
					<option value="">At the top, as a main card</option>
					<option v-for="parent in parents" :key="parent.value" :value="parent.value">Under: {{ parent.label }}</option>
				</select>
			</label>
			<label class="flex min-w-0 flex-col gap-1">
				<span class="font-semibold">How it is shown</span>
				<select v-model="form.presentation" class="w-full max-w-full" data-sma="manual-mode">
					<option v-for="mode in modes" :key="mode.value" :value="mode.value">{{ mode.label }}</option>
				</select>
			</label>
		</div>

		<fieldset class="m-0 border-0 p-0">
			<legend class="font-semibold">What it lists</legend>
			<label class="mt-1 flex items-start gap-2"><input v-model="form.lists" type="radio" value="terms" class="mt-[3px]" /> Memories that carry certain terms (a category, a state, a council, a camp, a lodge or an approved subject). It needs no new tagging.</label>
			<label class="mt-1 flex items-start gap-2"><input v-model="form.lists" type="radio" value="phrases" class="mt-[3px]" data-sma="manual-lists-phrases" /> Memories that name certain words in the title or the Subject field. It needs a new subject in the historical dictionary.</label>
			<label class="mt-1 flex items-start gap-2"><input v-model="form.lists" type="radio" value="collections" class="mt-[3px]" /> Nothing of its own: it only leads to the collections under it.</label>
		</fieldset>

		<div v-if="form.lists === 'terms'" class="flex flex-col gap-2">
			<p class="m-0 font-semibold">Conditions (three at most; a memory must meet all of them)</p>
			<div v-for="(condition, at) in form.conditions" :key="at" class="flex flex-wrap items-center gap-2" data-sma="manual-condition">
				<select v-model="condition.has" :aria-label="`Condition ${at + 1}: has or has not`">
					<option :value="true">The memory has</option>
					<option :value="false">The memory does not have</option>
				</select>
				<select v-model="condition.taxonomy" :aria-label="`Condition ${at + 1}: kind of term`" data-sma="manual-kind" @change="condition.slug = '*'">
					<option value="">Choose a kind of term</option>
					<option v-for="kind in kinds" :key="kind.taxonomy" :value="kind.taxonomy">{{ kind.label }}</option>
				</select>
				<select v-if="condition.taxonomy" v-model="condition.slug" class="max-w-[22rem]" :aria-label="`Condition ${at + 1}: term`" data-sma="manual-term">
					<option value="*">any {{ kinds.find((kind) => kind.taxonomy === condition.taxonomy)?.label.toLowerCase() }}</option>
					<option v-for="term in termsOf(condition.taxonomy)" :key="term.slug" :value="term.slug">{{ term.label }} ({{ number(term.memories) }})</option>
				</select>
				<button v-if="form.conditions.length > 1" type="button" class="button inline-flex items-center gap-1" @click="removeCondition(at)"><X class="sma-icon" aria-hidden="true" /> Remove this condition</button>
			</div>
			<p><button v-if="canAddCondition" type="button" class="button inline-flex items-center gap-1" @click="addCondition"><Plus class="sma-icon" aria-hidden="true" /> Add a condition</button></p>
		</div>

		<label v-if="form.lists === 'phrases'" class="flex flex-col gap-1">
			<span class="font-semibold">The words that name the subject, separated by commas</span>
			<input v-model="form.phrases" type="text" class="w-full" placeholder="wood badge, woodbadge" data-sma="manual-phrases" />
			<span class="sma-quiet">Give the singular and the plural. Twenty at most.</span>
		</label>

		<label v-if="form.parent_key !== '' && form.lists !== 'collections'" class="flex items-start gap-2">
			<input v-model="form.inherit" type="checkbox" class="mt-[3px]" /> Only among the memories of the collection above it
		</label>

		<div class="flex flex-wrap items-center gap-2">
			<button type="submit" class="button button-primary inline-flex items-center gap-1" :disabled="busy" data-sma="manual-add"><Plus class="sma-icon" aria-hidden="true" /> Add it</button>
			<button type="button" class="button" :disabled="busy" data-sma="manual-cancel" @click="emit('cancel')">Cancel</button>
		</div>
	</form>
</template>
