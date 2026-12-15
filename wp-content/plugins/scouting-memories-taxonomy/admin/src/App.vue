<script setup lang="ts">
import ReviewScreen from './screens/ReviewScreen.vue';
import RulesScreen from './screens/RulesScreen.vue';
import QueueScreen from './screens/QueueScreen.vue';

defineProps<{ screen: string }>();
</script>

<template>
  <div class="smt-app mt-4 max-w-6xl text-sm text-slate-900">
    <RulesScreen v-if="screen === 'rules'" />
    <QueueScreen v-else-if="screen === 'queue'" />
    <ReviewScreen v-else />
  </div>
</template>
