<script setup lang="ts">
/**
 * The words set aside as "an everyday word, not a subject".
 *
 * One job: list them with a tick box on each, and let a person put one back, or the ticked
 * ones back (25 at a time).
 */
import { Undo2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import type { EverydayWord } from '../types';

const props = defineProps<{ words: EverydayWord[]; mayDecide: boolean; busy: boolean; most: number }>();
const emit = defineEmits<{ putBack: [phrase: string]; putBackTicked: [phrases: string[]] }>();

const ticked = ref<string[]>([]);
const allTicked = computed(() => props.words.length > 0 && props.words.every((word) => ticked.value.includes(word.phrase)));

// A word that was put back is no longer ticked.
watch(
	() => props.words,
	(now) => {
		ticked.value = ticked.value.filter((phrase) => now.some((word) => word.phrase === phrase));
	},
);

function tick(phrase: string, event: Event): void {
	const on = (event.target as HTMLInputElement).checked;
	ticked.value = on ? [...ticked.value.filter((one) => one !== phrase), phrase] : ticked.value.filter((one) => one !== phrase);
}

function tickAll(event: Event): void {
	ticked.value = (event.target as HTMLInputElement).checked ? props.words.map((word) => word.phrase) : [];
}
</script>

<template>
	<section class="sma-panel p-3" aria-label="Everyday words">
		<h2 class="sma-heading">Everyday words</h2>
		<p class="sma-quiet mt-1 max-w-[60em]">
			Words a historian set aside here as “an everyday word, not a subject”, such as “Meeting” or “Book”. A scan does not offer them as candidates, and the reports mark them as everyday words. They are kept in this plugin's own data;
			no memory is changed. Putting a word back shows after the next scan.
		</p>

		<p v-if="words.length === 0" class="m-0">No word has been set aside yet. To set one aside, choose it under “Candidates” and press “Set aside as an everyday word”.</p>

		<template v-else>
			<div v-if="mayDecide" class="mb-2 flex max-w-[60em] flex-wrap items-center gap-2" role="group" aria-label="With the ticked words">
				<label class="flex items-center gap-2">
					<input type="checkbox" class="!m-0" :checked="allTicked" :disabled="busy" @change="tickAll" />
					<span>Tick all {{ words.length }}</span>
				</label>
				<span class="sma-quiet" aria-live="polite">· {{ ticked.length }} ticked</span>
				<button type="button" class="button inline-flex items-center gap-1" :disabled="busy || !ticked.length" @click="emit('putBackTicked', ticked.slice(0, most))">
					<Undo2 class="sma-icon" aria-hidden="true" /> Put the ticked back
				</button>
				<span v-if="ticked.length > most" class="sma-quiet">{{ most }} at a time: the first {{ most }} ticked are put back, the others stay ticked.</span>
			</div>
			<table class="sma-table max-w-[60em]">
				<thead>
					<tr>
						<th v-if="mayDecide" scope="col" class="w-[2em]"><span class="screen-reader-text">Tick</span></th>
						<th scope="col">Word</th>
						<th scope="col">Set aside (UTC)</th>
						<th v-if="mayDecide" scope="col"><span class="screen-reader-text">Put back</span></th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="word in words" :key="word.phrase">
						<td v-if="mayDecide"><input type="checkbox" class="!m-0" :checked="ticked.includes(word.phrase)" :disabled="busy" :aria-label="`Tick ${word.title}`" @change="tick(word.phrase, $event)" /></td>
						<th scope="row" class="!text-[#1d2327]">{{ word.title }}</th>
						<td>{{ word.added_at }}</td>
						<td v-if="mayDecide">
							<button type="button" class="button inline-flex items-center gap-1" :disabled="busy" @click="emit('putBack', word.phrase)">
								<Undo2 class="sma-icon" aria-hidden="true" /> Put “{{ word.title }}” back
							</button>
						</td>
					</tr>
				</tbody>
			</table>
		</template>
	</section>
</template>
