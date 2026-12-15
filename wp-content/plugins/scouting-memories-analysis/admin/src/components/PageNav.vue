<script setup lang="ts">
/**
 * The page links under a list.
 *
 * One job: First, Previous, "Page 2 of 16", Next and Last, and say which page was asked for.
 */
import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-vue-next';

defineProps<{ page: number; pages: number; disabled: boolean; label: string }>();
const emit = defineEmits<{ go: [page: number] }>();
</script>

<template>
	<nav v-if="pages > 1" class="flex flex-wrap items-center justify-between gap-2" :aria-label="label">
		<span class="flex flex-wrap gap-1">
			<button type="button" class="button inline-flex items-center gap-1" :disabled="page <= 1 || disabled" @click="emit('go', 1)"><ChevronsLeft class="sma-icon" aria-hidden="true" /> First</button>
			<button type="button" class="button inline-flex items-center gap-1" :disabled="page <= 1 || disabled" @click="emit('go', page - 1)"><ChevronLeft class="sma-icon" aria-hidden="true" /> Previous</button>
		</span>
		<span class="sma-quiet">Page {{ page }} of {{ pages }}</span>
		<span class="flex flex-wrap gap-1">
			<button type="button" class="button inline-flex items-center gap-1" :disabled="page >= pages || disabled" @click="emit('go', page + 1)">Next <ChevronRight class="sma-icon" aria-hidden="true" /></button>
			<button type="button" class="button inline-flex items-center gap-1" :disabled="page >= pages || disabled" @click="emit('go', pages)">Last <ChevronsRight class="sma-icon" aria-hidden="true" /></button>
		</span>
	</nav>
</template>
