# Scouting Memories Taxonomy

A WordPress plugin for the Scouting Memories Forms website. It keeps a dictionary of historical
subjects (for example the 1937 National Jamboree), finds which memories are about each subject
by rules a person wrote, shows a historian the evidence, and files a memory under a subject
only after a person approved it. Every link it adds is logged and can be undone.

It uses no AI and makes no request to any other computer.

| | |
|---|---|
| Version | 0.2.0 |
| Contract | Historical Discovery System contract 1.3.0 (`E:\WEB\docs\historical-discovery-system\03-SHARED-INTEGRATION-CONTRACTS.md`) |
| Namespace | `ScoutingMemories\Taxonomy` |
| Prefix | `smt_` (tables `wp_smt_*`, rights `smt_*`, option `smt_*`) |
| Needs | PHP 8.1 or newer, WordPress 6.5 or newer |
| Part | Priority 4 of the Historical Discovery System (roadmap steps T1 to T9) and priority 7 (steps F1 to F3) |

## What it adds, and what it never touches

It adds:

- one taxonomy, `sm_subject`, on memories (posts). A term is made only when a person approves a dictionary entry;
- nine tables of its own (see below);
- pages in the dashboard under the menu **Scouting Memories**;
- a queue on Action Scheduler, in its own group `sm-taxonomy`;
- a box titled **Suggested subjects** in the form that adds a memory (see "New memories" below).

It never changes a memory's title, text, summary, state, author, dates or meta. It never
writes a term or a link in any taxonomy but `sm_subject`. It never changes a PDF, the PDF text,
a form, an entry, a user or a role. It never unschedules, delays or shares the PDF text queue,
and it only reads that queue's two tables.
It removes only links that its own log shows it added.

## The pages

All under **Scouting Memories** in the left menu of the dashboard.

| Page | What it is for | Who sees it |
|---|---|---|
| Dashboard | One card per plugin of the system | Anyone who may edit posts |
| Historical Dictionaries | The entries: add, approve, verify, add names, merge, deprecate | Administrator, Manager, Historian |
| Taxonomy Manager | The approved subjects as a tree, with the number of memories under each | Administrator, Manager, Historian |
| Classification Rules | Write, try, validate and retire rules | Administrator, Manager |
| Processing Queue | Start a job (a dry run unless unticked), pause, resume, cancel, retry | Administrator, Manager |
| Historian Review | Approve, reject or correct what a real job found; file the approved | Administrator, Manager, Historian (filing: Administrator, Manager) |
| Processing History | Every job that ran | Administrator, Manager, Historian |
| Rollback | Every batch of filed links; undo a batch | Administrator, Manager |
| Diagnostics | Shared by the plugins of the system. This plugin's section: what it found on the site, and its tables | Administrator, Manager, Historian |
| Settings | Shared by the plugins of the system. This plugin's section: two queue settings | Administrator |

The menu, the Dashboard, Diagnostics and Settings are shared (contract section 14): each is
added only when no other plugin of the system added it, and each plugin prints its own part.

The owner's click-by-click guide is `E:\WEB\guides\src\content\docs\scouting-forms\historical-subjects.md`.

## How a memory gets a subject

1. A person adds a dictionary entry. It starts as a **candidate**, **unverified**.
2. A person writes one or more rules for it. A rule starts as a **draft**.
3. A **dry run** reads memories and reports what the rules would find. It files nothing, and its results cannot be approved.
4. A person approves the entry (this makes its `sm_subject` term) and validates the rule.
5. A **real job** uses approved entries and validated rules only. What it finds goes to **Historian Review**.
6. A historian approves, rejects or corrects each result.
7. An administrator or manager presses **File the N approved results** on Historian Review (the button is there whichever queue is open; N is how many wait). Each link is written to the log before it is added.
8. **Rollback** undoes a batch: it removes exactly the links that batch added, and leaves alone any link that was there before.

A rule files by itself only when a person switched that on for a validated rule, and only for a
result that is "mainly about" an approved subject with nothing odd about it.

Two rules of the dictionary:

- **A name is held by one entry only.** Adding an entry is refused when its name, or one of
  its other names, is already the name or another name of an entry that is not deprecated.
  The message names that entry and its key. This holds for a person on **Historical
  Dictionaries** and for another plugin calling `propose_entry`. A deprecated entry holds
  no name, but its key stays taken: a key is never used twice.
- **Merging a duplicate.** The duplicate's names and words become other names and words of
  the entry that stays. A candidate duplicate is then removed, with every version of its
  rules and every result for it. An approved duplicate stays as a deprecated entry without a
  subject: its rules are retired and kept, and its undecided results are removed. A merge is refused while
  memories are filed under the duplicate.

Three things that hold on every page:

- **Several at once.** **Approve the ticked** on Historical Dictionaries approves the ticked
  candidates with one press, a wider entry before the entries under it
  (`DictionaryService::approve_many`). **Validate the … ticked** on Classification Rules
  validates the ticked drafts (`RuleService::validate_many`, REST
  `POST rules/validate-batch`). Each entry and each rule goes through the same single
  approve or validate: the same rights, the same refusals, the same actions fired. At most
  100 at a time; what could not be done is named with its reason.
- **A job moves while its page is open.** A job's steps are queued on Action Scheduler, which
  the website runs as people use it. While **Processing Queue** is open, the page also asks
  for the next step itself, one after another (REST `POST jobs/<number>/step`,
  `JobService::step_now`, right `smt_run_queue`). It is the very step the background queue
  runs, under the same lock, and a step reads the job again once it holds the lock, so
  nothing is read twice. On the test site a dry run of 2,050
  memories ends in under a minute either way; with no page open and no visitor at all it
  waits for the next visit to any page of the website.
- **Messages are the plugin's own.** The line a page shows after a button is not a WordPress
  "notice": on this website the PublishPress Capabilities plugin takes every notice off the
  page into a panel in the top bar. The plain pages print `<div class="smt-note">`
  (`role="status"`, or `role="alert"` for a refusal); the built screens show their own line.

## New memories

Two things happen for a memory that is new, both only with approved subjects and validated rules.

**The "Suggested subjects" box.** Scouting Forms offers one filter where a form is drawn,
`sm_forms_form_extra_html`, just above the form's button. This plugin answers it on the form
that adds a memory, for a new entry only, and only while at least one approved subject has a
validated rule. The box is hidden until there is something to suggest. As the title, the text,
the Subject field, the years and the places are filled in, its script
(`assets/js/form-suggestions.js`, plain JavaScript, no library) asks
`POST /wp-json/sm-taxonomy/v1/form-suggestions` and lists the subjects that fit, each with a
tick box. When the form has made the memory, the ticked subjects are filed on that memory
only: each as a result with no job and the reason `chosen_in_form`, in one batch, logged like
every other link, so **Rollback** can undo it. If the site does not answer within six
seconds, or answers with an error, the box stays hidden and the form works as it always has.
Scouting Forms does not name this plugin; with this plugin switched off the form is drawn and
sent exactly as before.

**PDF text.** The plugin listens to the PDF plugin's action
`scouting_pdf_document_text_changed`. When every page of every PDF of a memory is read, it
starts one real job for that one memory. A page the PDF queue itself gave up on counts as
finished; a page that failed for a reader does not, because the PDF queue tries it once more.
What the job finds goes to **Historian Review**. The table `wp_smt_pdf_text_jobs` remembers
which state of the text the memory was queued for, so the same text never queues it twice.
No PDF is read, queued or delayed because of this.

## For other plugins

```php
add_action( 'init', static function () {
	$taxonomy = apply_filters( 'sm_taxonomy_api', null );
	if ( ! $taxonomy ) {
		return; // The plugin is switched off.
	}
	$entry = $taxonomy->find_entry( 'national-jamboree-1937' );
}, 20 );
```

The eight methods are those of contract section 6.1:

| Method | What it gives |
|---|---|
| `contract_version()` | `'1.3.0'` |
| `vocabulary( array $args )` | Dictionary entries, in the shape of contract 5.2 |
| `find_entry( string $entry_key )` | One entry, or nothing |
| `build_document( int $post_id )` | A memory in the shape of contract 5.1; each `ocr_pages` entry has `doc_key`, `page`, `text` |
| `classify( array $document, array $args )` | What the rules find in a document (contract 5.4). It stores nothing. |
| `propose_entry( array $entry )` | Adds a candidate, unverified entry, and answers with its `entry_key`. A name is held by one entry only: when the name, or one of the other names, is already the name or another name of an entry that is not deprecated (capitals ignored), nothing is added. The answer is then `conflict`, and its `entry_key` is the key of the entry that holds the name. A key that is already there is answered the same way. |
| `propose_rule( array $rule )` | Adds a draft rule |
| `enqueue_scan( array $args )` | Starts a job; a dry run unless `dry_run` is `false` |

Every answer that can be refused has `ok`; a refusal has `errors`, each with a `code` and a
`message`.

Actions it fires (contract section 7): `sm_taxonomy_entry_approved`,
`sm_taxonomy_entry_deprecated`, `sm_taxonomy_entry_returned_to_candidate`,
`sm_taxonomy_rule_validated`, `sm_taxonomy_assignments_changed`,
`sm_taxonomy_job_status_changed`.

Filters it offers: `sm_taxonomy_document`, `sm_taxonomy_results`,
`sm_taxonomy_auto_apply_allowed`, and `sm_taxonomy_collection_post_ids( null, int $collection_id )`,
which Scouting Memories Discovery answers with the memory numbers of a collection. This plugin
never calls Discovery.

It adds itself to `sm_hds_contract_versions` and prints on `sm_hds_dashboard`,
`sm_hds_diagnostics` and `sm_hds_settings`.

It answers Scouting Forms' filter `sm_forms_form_extra_html` and listens to the PDF plugin's
action `scouting_pdf_document_text_changed` (see "New memories").

REST: `/wp-json/sm-taxonomy/v1/…`, for a logged-in person with the right only. The one
exception is `POST form-suggestions`, which the box in the form asks: it needs the code the
box was drawn with instead of a right, reads only what is sent, changes nothing, and answers
only with the names of approved subjects.

## What it stores

| Table | Holds |
|---|---|
| `wp_smt_entries` | Dictionary entries |
| `wp_smt_entry_terms` | Each entry's other names, misspellings, supporting and ruling-out words |
| `wp_smt_rules` | Every version of every rule |
| `wp_smt_jobs` | Jobs and their progress |
| `wp_smt_results` | What jobs found, with the evidence and the historian's decision; and what a contributor ticked in the form (job 0) |
| `wp_smt_assignment_log` | Every link added, left alone or removed, by batch |
| `wp_smt_documents` | For each memory a real job read: the fingerprint of its words, so unchanged memories are skipped |
| `wp_smt_locks` | Short locks so two steps never do the same work |
| `wp_smt_pdf_text_jobs` | For each memory queued because its PDF text was complete: which state of the text, and the job |

### The columns

Every table has the site's own character set. Dates are stored in UTC. Lists are stored as JSON.

`wp_smt_entries`

| Column | Holds |
|---|---|
| `id` | Number of the entry |
| `entry_key` | The key, at most 100 characters, unique, never changed |
| `domain` | The kind, for example `national-jamborees`. One of the eighteen in `config/taxonomy-configuration.php`; `general` ("Other subjects") is for a subject that fits none of the others. Never empty |
| `canonical_name` | The name |
| `parent_id` | The entry it sits under, or 0 |
| `date_start`, `date_end` | A year or a day (`1937` or `1937-06-30`), or empty |
| `places` | JSON list of places |
| `source_refs` | JSON list of sources |
| `verification_status` | `unverified` or `verified` |
| `status` | `candidate`, `approved` or `deprecated` |
| `term_id` | Its `sm_subject` term, or 0 while it is not approved |
| `created_by`, `created_at`, `updated_at` | Who and when |

`wp_smt_entry_terms`

| Column | Holds |
|---|---|
| `id` | Number of the row |
| `entry_id` | The entry |
| `kind` | `alias`, `ocr_variant` (a misspelling seen in PDF text), `supporting` or `exclusion` |
| `value` | The name or word, at most 190 characters |
| `created_by`, `created_at` | Who and when |

`wp_smt_rules` (one row for each version of a rule)

| Column | Holds |
|---|---|
| `id` | Number of the row |
| `rule_key` | `<entry key>/<short name>`; unique together with `version` |
| `entry_id` | The entry the rule is for |
| `version` | 1, 2, 3 … |
| `status` | `draft`, `validated` or `retired` |
| `auto_apply` | 1 when a person switched "file by itself" on |
| `definition` | JSON: conditions, scoring, review; at most 9,000 characters |
| `created_by`, `created_at` | Who and when |

`wp_smt_jobs`

| Column | Holds |
|---|---|
| `id` | Number of the job |
| `mode` | `full`, `metadata_only`, `ocr`, `uncategorized`, `collection`, `posts`, `incremental` or `reclassify` |
| `scope` | JSON: `post_ids` (at most 1,000) or `collection_id` |
| `dry_run` | 1 for a dry run (the default) |
| `status` | The state of contract section 9 |
| `batch_size` | Memories in one step |
| `total`, `done`, `failed` | Memories to read, read, and unreadable |
| `rule_set_hash` | Fingerprint of the entries and rules the job began with |
| `cursor_post_id` | The last memory number it finished |
| `paused` | 1 while a person paused it |
| `failed_posts` | JSON: memory number and why it could not be read |
| `created_by`, `created_at`, `started_at`, `finished_at` | Who and when |

`wp_smt_results`

| Column | Holds |
|---|---|
| `id` | Number of the result |
| `job_id`, `post_id`, `entry_id` | The job, the memory, the subject |
| `rule_id`, `rule_version` | The rule that spoke |
| `score` | 0 to 100 |
| `relationship` | `primary`, `secondary`, `incidental` or `ambiguous` |
| `needs_review` | 1 when a historian must look |
| `reasons` | JSON list of why |
| `evidence` | JSON: the words found, where, and a little text around them; at most 10,000 characters |
| `content_hash` | Fingerprint of the memory's words when it was read |
| `review_status` | `pending`, `approved` or `rejected` |
| `reviewed_by`, `reviewed_at` | Who decided, and when |
| `batch_id` | The filing batch, once filed; empty until then |

`wp_smt_assignment_log`

| Column | Holds |
|---|---|
| `id` | Number of the row |
| `batch_id` | The filing batch |
| `post_id`, `term_taxonomy_id` | The memory and the subject |
| `action` | `added`, `removed`, or `kept` (the link was already there, so it is not this plugin's to remove) |
| `was_present_before` | 1 when the link was there before the batch |
| `result_id` | The result it came from |
| `user_id`, `created_at` | Who and when |

`wp_smt_documents`

| Column | Holds |
|---|---|
| `post_id` | The memory |
| `content_hash` | Fingerprint of its words. Private to this plugin. |
| `rule_set_hash` | Fingerprint of the entries and rules it was read with |
| `classified_at` | When |

`wp_smt_locks`

| Column | Holds |
|---|---|
| `name` | What is locked: one job's step, or filing |
| `owner` | Which run holds it |
| `expires_at` | When it lapses by itself |

`wp_smt_pdf_text_jobs`

| Column | Holds |
|---|---|
| `post_id` | The memory |
| `signature` | Fingerprint of its PDFs as they were read: each PDF's key, page count and pages read |
| `job_id` | The job that was started for it |
| `queued_at` | When |

Options: `smt_db_version` (2 since the ninth table); `smt_settings` once a person saves the queue settings. WordPress keeps
`sm_subject_children` for the taxonomy. Action Scheduler keeps its own tables and the option
`action_scheduler_migration_status`.

Switching the plugin off removes its waiting queue steps and marks working jobs as paused.
It deletes nothing: the tables, the terms and the links stay.

## Folders

| Folder | Holds |
|---|---|
| `config/` | Names, limits, rights, and the National Jamborees example |
| `src/Domain/` | The rules of the subject: entries, rules, text, matching, the classifier. No WordPress call. |
| `src/Application/` | What the plugin does: dictionary, rules, classification, queue, review, filing, Rollback, the API, the form's suggestions, the PDF text signal |
| `src/Infrastructure/WordPress/` | Tables, the taxonomy, rights, Action Scheduler, REST, reading a memory |
| `src/Infrastructure/Integration/` | The only code that speaks to another plugin: PDF text and the PDF queue's state, place names, the council, camp and lodge index, the form that adds a memory |
| `src/Presentation/Admin/` | The dashboard pages |
| `src/Presentation/Forms/` | The "Suggested subjects" box, and the hand-over of what was ticked |
| `assets/js/` | The box's script. Plain JavaScript; no build step. |
| `admin/` | Source of the three built screens (Vue 3, TypeScript, Tailwind 4, Vite) |
| `assets/admin/` | The built screen file. It is committed; the website needs no build step. |
| `vendor/` | Action Scheduler 3.9. It is committed. Loaded only when no other plugin loaded a copy. |
| `tests/` | Unit tests and checks on the test site |
| `docs/` | Plan, status, decisions |

## For a developer

Every command is run from `E:\WEB\worktrees\sm-forms`.

Build the screens after changing anything in `admin/src/`:

```powershell
cd wp-content\plugins\scouting-memories-taxonomy\admin; npm install; npm run build
```

Run the unit tests (no WordPress needed; first time, install PHPUnit into `tests/vendor`):

```powershell
ddev exec "cd wp-content/plugins/scouting-memories-taxonomy/tests && composer install && vendor/bin/phpunit"
```

Click through every screen in a real, signed-in browser (Edge, driven by the Playwright in
`E:\WEB\guides`, signed in as `smtest_historian` and `smtest_admin` with no password through
`E:\WEB\docs\historical-discovery-system\tests\browser\signed-in.mjs`). It presses every
button the pages have, sends the real **Add a Post** form once, takes a picture of every screen
at 1440 and 1024 pixels wide into `tests/browser/shots/`, and removes what it made at its end.
It works beside whatever the site holds and leaves that as it was: it makes entries, rules and
draft memories of its own (names beginning "SMT test click"), decides, files and undoes only
those, and compares a fingerprint of everything else taken at its start and at its end. It
takes about twenty-five minutes. When a button's request
is lost on the test's own road to the site (the screen then says "The website did not
answer."), the test presses the button again, as a person would, and prints a NOTE. `--only=dictionary,rules`
runs some parts (dictionary, rules, queue, review, filing, pages, form); `--keep` leaves what
it made:

```powershell
node wp-content\plugins\scouting-memories-taxonomy\tests\browser\click-through.mjs
```

Click only the parts that are new for subjects with no year (about two minutes; it works beside
whatever the site holds, with entries of its own whose keys begin `smt-test-b-`, and removes them):

```powershell
node wp-content\plugins\scouting-memories-taxonomy\tests\browser\topical.mjs
```

Run the checks on the test site. Each prints `ALL CHECKS PASSED` at the end. Each works with
entries (keys beginning `smt-test-`), rules, draft memories and jobs of its own, removes them,
and checks at its end that the site holds what it held at its start. None needs the site in a
particular state and none resets it. `topical.php` is the check for a subject with no year, from
proposal to filed links and back; `many.php` gives sixty entries their rules at once and times
a dry run over every memory (about a minute and a half in all).

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/topical.php
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/many.php
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/contract.php
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/queue.php
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/filing.php
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/pages.php
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/dictionary.php
```

`queue.php` starts dry runs only. `filing.php` approves entries of its own, files a few links
for draft memories of its own, undoes them and removes everything it made.
The checks refuse to run on any address that does not end in `.ddev.site`.

See what a check that was stopped half way left behind, and (with the word `yes` at the end)
put it back: Rollback of every batch not undone, the example's entries back to candidates, every
validated rule back to a draft (the example's own rules, and a rule another plugin proposed for
one of its entries), and the tables of jobs, results, notes and locks emptied:

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/reset.php
```

`dictionary.php` adds entries of its own (keys beginning `smt-test-`), merges them, approves
and validates several at once, and removes them again.

The check of the form box and of the PDF text signal runs in parts, because a form is sent in
a request of its own. The parts are one sequence: `start` notes what it approved and
validated, `pdf` and `finish` run only inside the sequence (outside it they print `NOT RUN`),
and `finish` puts back only what `start` approved and validated. Run `pdf` on a memory that
was sent with no subject ticked; on a memory with ticked subjects it expects that those
subjects are not suggested a second time, and says so. `send-form.php` SAVES a test memory and a test entry and prints their
numbers; put those numbers where `6970`, `19636` and `1116,1117` stand below.

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/forms.php start
```

```powershell
ddev wp --user=smtest_historian eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/send-form.php "Our troop at the 1937 National Jamboree" '{\"smt_form_subjects\":[\"national-jamboree-1937\"]}'
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/forms.php sent 6970 national-jamboree-1937
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/forms.php pdf 6970
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/forms.php finish 6970
```

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/remove-sent.php entries=19636 memories=6970 terms=1116,1117
```

Watch the box in a real browser, between `start` and `finish`. The first command writes a
test page into the plugin folder; delete `tests/forms/box-page.html` afterwards. The second
uses the Playwright in `E:\WEB\guides` and the Edge this PC has:

```powershell
ddev wp --user=smtest_historian eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/box-page.php > wp-content\plugins\scouting-memories-taxonomy\tests\forms\box-page.html
```

```powershell
node wp-content\plugins\scouting-memories-taxonomy\tests\forms\box-browser.mjs box.png
```

Draw every form as four kinds of visitor, to compare two runs (this plugin off, then on):

```powershell
ddev wp --skip-plugins=scouting-memories-taxonomy eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/draw-forms.php
```

Check that everything stored fits the length limits:

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/check-stored-lengths.php
```

Bring a National Jamborees example that was entered from an older version of
`config/national-jamborees.php` in step. It changes only entries that are still candidate and
unverified and rules that are still drafts, and approves nothing:

```powershell
ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/update-example.php
```

Print the numbers of one job, or a sample of what it found (put the job's number at the end):

```powershell
ddev wp eval-file wp-content/plugins/scouting-memories-taxonomy/tests/count-job.php 42
```

```powershell
ddev wp eval-file wp-content/plugins/scouting-memories-taxonomy/tests/report-job.php 42
```

Run the queue by hand instead of waiting for the minute tick:

```powershell
ddev wp action-scheduler run --group=sm-taxonomy
```
