<script setup lang="ts">
import type { Result } from '../types';
import { memoryStatusLabels, reasonLabels, relationshipLabels } from '../labels';
import EvidenceList from './EvidenceList.vue';

// One suggestion: the memory, the subject, how sure, why, and the evidence. Buttons go in the slot.
defineProps<{ result: Result }>();
</script>

<template>
  <article class="smt-card">
    <div class="flex flex-wrap items-start justify-between gap-2">
      <div>
        <h3 class="m-0 text-base font-semibold">
          <slot name="tick" />
          <a :href="result.memory.edit_url || result.memory.view_url" target="_blank" rel="noopener">{{
            result.memory.title || 'Memory ' + result.post_id
          }}</a>
        </h3>
        <p class="m-0 mt-1">
          Subject: <strong>{{ result.entry_name }}</strong> <code>{{ result.entry_key }}</code>
          <span v-if="!result.entry_approved" class="smt-chip ml-1 bg-amber-100">candidate</span>
        </p>
      </div>
      <div class="text-right">
        <div class="text-lg font-bold" :aria-label="'Score ' + result.score + ' out of 100'">{{ result.score }}<span class="text-xs font-normal"> / 100</span></div>
        <div>{{ relationshipLabels[result.relationship] ?? result.relationship }}</div>
      </div>
    </div>
    <p v-if="result.reasons.length" class="m-0 mt-2 flex flex-wrap gap-1">
      <span v-for="reason in result.reasons" :key="reason" class="smt-chip">{{ reasonLabels[reason] ?? reason }}</span>
    </p>
    <div class="mt-3">
      <EvidenceList :evidence="result.evidence" :hidden="result.evidence_hidden" :matches="result.matches" />
    </div>
    <p class="m-0 mt-2 text-xs text-slate-700">
      Rule <code>{{ result.rule_key }}</code> version {{ result.rule_version }} · memory {{ result.post_id }} ({{ memoryStatusLabels[result.memory.status] ?? result.memory.status }})
    </p>
    <div class="mt-3 flex flex-wrap gap-2"><slot /></div>
  </article>
</template>
