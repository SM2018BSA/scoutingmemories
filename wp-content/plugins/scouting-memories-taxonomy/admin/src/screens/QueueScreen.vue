<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { FileSearch, Pause, Play, RefreshCw, RotateCcw, Square } from 'lucide-vue-next';
import type { Job, Result } from '../types';
import { app, firstError, get, post } from '../api';
import { foundLabels, foundOneLabels, statusLabels } from '../labels';
import ConfirmButton from '../components/ConfirmButton.vue';
import NoticeBar from '../components/NoticeBar.vue';
import ResultCard from '../components/ResultCard.vue';

// Processing Queue: start a job, watch it, pause, resume, cancel or retry it, and read a
// dry run's report. A job is a dry run unless the box is unticked.

const working = ['pending', 'extracting', 'normalizing', 'matching', 'validating', 'applying'];

const jobs = ref<Job[]>([]);
const busy = ref(false);
const notice = reactive({ message: '', ok: true });
const start = reactive({ mode: 'full', dry_run: true, post_ids: '', collection_id: '' });

const report = reactive({ job_id: 0, page: 1, total: 0, items: [] as Result[], loading: false });
const reportPages = computed(() => Math.max(1, Math.ceil(report.total / 20)));
let timer = 0;
let stepping = false;
let open = true;

function say(message: string, ok = true): void {
  notice.message = message;
  notice.ok = ok;
}

async function load(): Promise<void> {
  const answer = await get('/jobs');
  if (answer.ok) {
    jobs.value = answer.jobs as Job[];
  } else {
    say(firstError(answer), false);
  }
}

const isWorking = (job: Job): boolean => working.includes(job.status);
const percent = (job: Job): number => (job.total > 0 ? Math.min(100, Math.round((100 * (job.done + job.failed)) / job.total)) : 0);
const found = (job: Job): string => {
  const parts = Object.entries(job.found).map(([kind, count]) => `${count} ${(count === 1 ? foundOneLabels[kind] : undefined) ?? foundLabels[kind] ?? kind}`);
  return parts.length ? parts.join(', ') : 'nothing yet';
};
const state = (job: Job): string => (job.paused && isWorking(job) ? 'Paused' : (statusLabels[job.status] ?? job.status));

async function startJob(): Promise<void> {
  busy.value = true;
  const answer = await post('/jobs', {
    mode: start.mode,
    dry_run: start.dry_run,
    post_ids: start.post_ids.split(/[\s,;]+/).map(Number).filter((id) => Number.isInteger(id) && id > 0),
    collection_id: start.mode === 'collection' ? Number(start.collection_id) || 0 : 0,
  });
  busy.value = false;
  say(answer.ok ? `Job ${answer.job_id as number} was queued. It starts now, and this page shows how far it is.` : firstError(answer), answer.ok);
  await load();
  void keepMoving();
}
// While this page is open it keeps the oldest working job moving, one step after another:
// it asks the website to run the job's next step now. The website's own background queue
// runs the same steps under the same lock, so nothing is read twice.
async function keepMoving(): Promise<void> {
  if (stepping) {
    return;
  }
  const job = [...jobs.value].reverse().find((one) => isWorking(one) && !one.paused);
  if (!job) {
    return;
  }
  stepping = true;
  const answer = await post(`/jobs/${job.job_id}/step`);
  if (answer.ok) {
    await load();
  }
  stepping = false;
  // Straight on to the next step; if the request failed, the timer below tries again in a moment.
  if (answer.ok && open) {
    void keepMoving();
  }
}

async function change(job: Job, verb: 'pause' | 'resume' | 'cancel' | 'retry', done: string): Promise<void> {
  busy.value = true;
  const answer = await post(`/jobs/${job.job_id}/${verb}`);
  busy.value = false;
  say(answer.ok ? done : firstError(answer), answer.ok);
  await load();
}

async function showReport(job_id: number, page = 1): Promise<void> {
  report.job_id = job_id;
  report.page = page;
  report.loading = true;
  const answer = await get(`/jobs/${job_id}/results`, { page, per_page: 20 });
  report.loading = false;
  if (!answer.ok) {
    say(firstError(answer), false);
    return;
  }
  report.items = answer.items as Result[];
  report.total = answer.total as number;
}

onMounted(() => {
  void load();
  // While a job is working, the table keeps itself up to date.
  timer = window.setInterval(() => {
    if (jobs.value.some((job) => isWorking(job) && !job.paused)) {
      void keepMoving();
    }
  }, 2000);
});
onUnmounted(() => {
  open = false;
  window.clearInterval(timer);
});
</script>

<template>
  <NoticeBar :message="notice.message" :ok="notice.ok" @close="notice.message = ''" />

  <section class="smt-card mb-4" aria-labelledby="smt-start-title">
    <h2 id="smt-start-title" class="m-0 mb-2 text-base font-semibold">Start a job</h2>
    <div class="flex flex-wrap items-end gap-3">
      <div>
        <label class="smt-label" for="smt-mode">What to read</label>
        <select id="smt-mode" v-model="start.mode" class="smt-input">
          <option v-for="(label, mode) in app().modes" :key="mode" :value="mode">{{ label }}</option>
        </select>
      </div>
      <div v-if="start.mode === 'collection'">
        <label class="smt-label" for="smt-collection">Collection number</label>
        <input id="smt-collection" v-model="start.collection_id" type="number" min="1" class="smt-input w-32" />
      </div>
      <div v-if="start.mode === 'posts' || start.mode === 'collection'">
        <label class="smt-label" for="smt-posts">{{ start.mode === 'collection' ? 'Memory numbers (only needed when the collection cannot be looked up)' : 'Memory numbers, separated by spaces or commas' }}</label>
        <input id="smt-posts" v-model="start.post_ids" type="text" class="smt-input w-80" />
      </div>
      <label class="flex items-center gap-2 pb-1.5"><input v-model="start.dry_run" type="checkbox" />Dry run: only report, change nothing</label>
      <button v-if="start.dry_run" type="button" class="smt-btn smt-btn-primary" :disabled="busy" @click="startJob">
        <Play class="size-4" aria-hidden="true" />Start the dry run
      </button>
      <ConfirmButton
        v-else
        label="Start the real job"
        kind="primary"
        title="Start a real job?"
        text="A real job uses approved subjects and validated rules only. Its results go to Historian Review. A rule with automatic filing switched on files its clear matches by itself; every such link is logged and can be undone on the Rollback page."
        confirm="Start it"
        :disabled="busy"
        @confirmed="startJob"
      >
        <Play class="size-4" aria-hidden="true" />
      </ConfirmButton>
    </div>
    <p class="m-0 mt-2 text-slate-700">A job reads {{ app().limits.batch_size === 1 ? '1 memory' : app().limits.batch_size + ' memories' }} at a time. While this page is open, the page keeps the job moving and shows how far it is. You can close this page: the job then goes on in the background whenever anyone uses the website, and starts again within about a minute. If nobody opens any page of the website, it waits until somebody does.</p>
  </section>

  <div class="mb-2 flex items-center justify-between">
    <h2 class="m-0 text-base font-semibold">Jobs</h2>
    <button type="button" class="smt-btn" @click="load"><RefreshCw class="size-4" aria-hidden="true" />Refresh</button>
  </div>
  <p v-if="jobs.length === 0" class="smt-card">No job has run yet.</p>
  <table v-else class="w-full border-collapse overflow-hidden rounded-lg border border-slate-300 bg-white">
    <thead class="bg-slate-100 text-left">
      <tr>
        <th scope="col" class="p-2">Job</th>
        <th scope="col" class="p-2">What it reads</th>
        <th scope="col" class="p-2">State</th>
        <th scope="col" class="p-2">Progress</th>
        <th scope="col" class="p-2">Found</th>
        <th scope="col" class="p-2">Buttons</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="job in jobs" :key="job.job_id" class="border-t border-slate-200 align-top">
        <td class="p-2">
          {{ job.job_id }}<br /><span class="smt-chip" :class="job.dry_run ? '' : 'bg-amber-100'">{{ job.dry_run ? 'Dry run' : 'Real' }}</span>
        </td>
        <td class="p-2">{{ job.mode_label }}<br /><span class="text-xs text-slate-700">Started {{ job.created_at }} UTC</span></td>
        <td class="p-2">
          {{ state(job) }}
          <div v-if="job.problem" class="text-red-800">{{ job.problem }}</div>
          <div v-if="job.pending_results > 0">{{ job.pending_results === 1 ? '1 result waits' : job.pending_results + ' results wait' }} in <a :href="app().pages.review">Historian Review</a></div>
        </td>
        <td class="p-2">
          <div class="h-2 w-40 overflow-hidden rounded bg-slate-200" role="progressbar" :aria-valuenow="percent(job)" aria-valuemin="0" aria-valuemax="100" :aria-label="'Job ' + job.job_id + ' progress'">
            <div class="h-full bg-scout-green" :style="{ width: percent(job) + '%' }"></div>
          </div>
          {{ job.done }} of {{ job.total }} read<template v-if="job.failed">, {{ job.failed }} could not be read</template>
          <details v-if="job.failed" class="mt-1">
            <summary class="cursor-pointer">Which ones</summary>
            <ul class="m-0 list-none p-0">
              <li v-for="(why, post_id) in job.failed_posts" :key="post_id">Memory {{ post_id }}: {{ why }}</li>
            </ul>
          </details>
        </td>
        <td class="p-2">{{ found(job) }}</td>
        <td class="p-2">
          <div class="flex flex-wrap gap-1">
            <button v-if="isWorking(job) && !job.paused" type="button" class="smt-btn" :disabled="busy" @click="change(job, 'pause', `Job ${job.job_id} is paused.`)">
              <Pause class="size-4" aria-hidden="true" />Pause
            </button>
            <button v-if="isWorking(job) && job.paused" type="button" class="smt-btn" :disabled="busy" @click="change(job, 'resume', `Job ${job.job_id} goes on.`)">
              <Play class="size-4" aria-hidden="true" />Resume
            </button>
            <ConfirmButton
              v-if="isWorking(job)"
              label="Cancel"
              kind="danger"
              :title="`Cancel job ${job.job_id}?`"
              text="The job stops for good. What it already found stays. Nothing is filed by cancelling."
              confirm="Cancel the job"
              :disabled="busy"
              @confirmed="change(job, 'cancel', `Job ${job.job_id} was cancelled.`)"
            >
              <Square class="size-4" aria-hidden="true" />
            </ConfirmButton>
            <button
              v-if="job.status === 'failed' || (job.failed > 0 && ['completed', 'awaiting_review'].includes(job.status))"
              type="button"
              class="smt-btn"
              :disabled="busy"
              @click="change(job, 'retry', `Job ${job.job_id} tries again.`)"
            >
              <RotateCcw class="size-4" aria-hidden="true" />Retry
            </button>
            <button type="button" class="smt-btn" @click="showReport(job.job_id)"><FileSearch class="size-4" aria-hidden="true" />Show what it found</button>
          </div>
        </td>
      </tr>
    </tbody>
  </table>

  <section v-if="report.job_id" class="mt-6" aria-live="polite">
    <h2 class="m-0 mb-2 text-base font-semibold">What job {{ report.job_id }} found ({{ report.total === 1 ? '1 result' : report.total + ' results' }})</h2>
    <p v-if="report.loading">Loading…</p>
    <p v-else-if="report.items.length === 0" class="smt-card">This job kept no results.</p>
    <div class="space-y-3">
      <ResultCard v-for="result in report.items" :key="result.result_id" :result="result" />
    </div>
    <nav v-if="reportPages > 1" class="mt-4 flex items-center gap-2" aria-label="Report pages">
      <button type="button" class="smt-btn" :disabled="report.page <= 1" @click="showReport(report.job_id, report.page - 1)">Previous</button>
      <span>Page {{ report.page }} of {{ reportPages }}</span>
      <button type="button" class="smt-btn" :disabled="report.page >= reportPages" @click="showReport(report.job_id, report.page + 1)">Next</button>
    </nav>
  </section>
</template>
