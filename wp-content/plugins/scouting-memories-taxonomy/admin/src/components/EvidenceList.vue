<script setup lang="ts">
import { computed } from 'vue';
import type { Evidence } from '../types';
import { fieldLabels } from '../labels';

// The words that matched, and where: the reason a result exists.
const props = defineProps<{ evidence: Evidence[]; hidden?: boolean; matches?: number }>();

// The pieces of evidence that are a place in the text where the subject itself was found.
const places = computed(() => props.evidence.filter((item) => item.role === 'match' && item.kind !== 'fact').length);

function where(item: Evidence): string {
  const label = fieldLabels[item.field] ?? item.field;
  if (item.field !== 'ocr') {
    return label;
  }
  return label + (item.document && item.document > 1 ? `, PDF ${item.document}` : '') + (item.page ? `, page ${item.page}` : '');
}

// The snippet cut in three, so the matched words can be marked without building HTML from text.
function parts(item: Evidence): [string, string, string] {
  const at = item.matched ? item.snippet.toLowerCase().indexOf(item.matched.toLowerCase()) : -1;
  if (at < 0) {
    return [item.snippet, '', ''];
  }
  return [item.snippet.slice(0, at), item.snippet.slice(at, at + item.matched.length), item.snippet.slice(at + item.matched.length)];
}
</script>

<template>
  <p v-if="hidden" class="text-slate-700">The evidence is shown only to people who may edit this memory.</p>
  <ul v-else class="m-0 list-none space-y-1 p-0">
    <li v-for="(item, index) in evidence" :key="index" class="flex gap-2">
      <span class="smt-chip shrink-0 self-start" :class="{ 'bg-amber-100': item.role === 'supporting' }">
        {{ where(item) }}<template v-if="item.role === 'supporting'"> · supporting word</template
        ><template v-if="item.kind === 'fuzzy'"> · near-spelling</template
        ><template v-if="item.form === 'other_number'"> · plural or singular of a name</template>
      </span>
      <span v-if="item.field === 'counts'" class="font-semibold text-slate-800" data-smt="counts">{{ item.snippet }}</span>
      <span v-else class="text-slate-800">
        {{ parts(item)[0] }}<mark v-if="parts(item)[1]" class="rounded bg-yellow-200 px-0.5 font-semibold">{{ parts(item)[1] }}</mark
        >{{ parts(item)[2] }}
      </span>
    </li>
    <li v-if="matches && matches > places" class="text-slate-700">
      {{ matches }} matches in all; {{ places === 1 ? 'the first one is shown' : 'the first ' + places + ' are shown' }}.
    </li>
  </ul>
</template>
