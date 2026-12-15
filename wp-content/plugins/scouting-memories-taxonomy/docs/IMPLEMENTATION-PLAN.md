# Implementation plan: Scouting Memories Taxonomy

Version 0.2.0, contract 1.3.0. Where things stand is in `STATUS.md`. Why a thing is the way
it is, is in `ARCHITECTURAL-DECISIONS.md`.

## The goal

The plugin supplies **the classifications that fill the approved collections**. Analysis
works out which collections should exist from what the archive holds; historians approve;
this plugin says which memories belong to each subject; Discovery shows what is configured.

A subject is either an edition of an event (the 1937 National Jamboree) or a **topical
subject** with no year (Camp Staff, Council Mergers, Conclaves, Troops and Units). Both go
the same road: proposed, approved, given rules, matched against every memory, looked at by a
historian, filed as `sm_subject` links, and undone again when that is wanted.

## Rules that hold in every part

1. The plugin adds on. It never changes a memory's title, text, summary, state, author, dates or meta.
2. It writes terms and links in `sm_subject` only.
3. It removes only a link its own log shows it added, and only when that link was not there before.
4. Nothing is filed without a person's approval, except by a validated rule a person switched to "file by itself"; and a find that is only in the text or the PDF text is never filed without a historian, whatever the rule says.
5. A job is a dry run unless a person unticks the box.
6. No AI. No request to another computer. The same memory and the same rules always give the same answer.
7. It never unschedules, delays or shares the PDF text queue (`scouting_pdf_ocr_tick`). Its own queue is the Action Scheduler group `sm-taxonomy`.
8. No SQL statement is longer than 16,000 characters: lists of numbers go 500 at a time, and everything kept in one row has a length limit (a name or word 190 characters, an entry's sources and places 6,000, a rule 9,000, a job's list of memories 7,000, a result's evidence 10,000, a failure reason 100).
9. Another plugin is spoken to only through an adapter in `src/Infrastructure/Integration/`, and only when it is there.
10. Text a person reads is plain and exact. Every screen says what happens next.

## 1. The plugin, its tables and its rights

- Main file `scouting-memories-taxonomy.php`: version `0.2.0`, `SMT_CONTRACT = '1.3.0'`, the autoloader, the Action Scheduler loader, switching on and off.
- `Schema` makes nine tables with `dbDelta` and stores `smt_db_version` (2). It runs on switching on and whenever the stored version is older. Version 0.2.0 adds no table and no column.
- `Capabilities` answers the five rights from the person's role through `user_has_cap`: `smt_review` and `smt_manage_vocabulary` for administrator, manager, historian; `smt_manage_rules`, `smt_run_queue` and `smt_apply_classifications` for administrator and manager. Nothing is written to the roles.
- `Plugin::boot` adds the plugin to `sm_hds_contract_versions` and answers `sm_taxonomy_api`.
- Switching off: `JobService::stand_down` removes the plugin's waiting queue steps and marks working jobs paused. Nothing is deleted.

## 2. The taxonomy `sm_subject`

- `SubjectTaxonomy` registers `sm_subject` on posts exactly as contract section 2: hierarchical, not public, not publicly queryable, shown in the dashboard and in REST, no menu of its own, an admin column, no rewrite, no query variable. Managing, editing and deleting terms needs `smt_manage_vocabulary`; assigning needs `smt_apply_classifications`.
- A term exists only for an approved entry. Its slug is the entry's key; its parent is the parent entry's term. Subjects sit under subjects to any depth.
- `SubjectLinks` is the only class that adds or removes a link, always with `wp_add_object_terms` or `wp_remove_object_terms` on `sm_subject`, so every other link of the memory stays as it is.
- **A parent's memories.** A memory is linked to the subject it was found for, not to the subjects above it. Because the taxonomy is hierarchical, a WordPress query for a subject's term takes in the terms below it (`include_children`, which is on unless a caller switches it off). So a page for a parent subject lists the memories filed under the subjects below it, and each memory once. A term's own stored count is direct links only; a caller that shows a number for a parent counts the memories of the query, not the term's count.

## 3. The dictionary

- `Entry` (contract 5.2) and `EntryValidator` in the Domain; `EntryRepository` for the two tables; `DictionaryService` for what a person can do.
- An entry needs a name and a kind. Dates, places and a parent are optional: a topical subject has none of the first two.
- The kinds (`domains` in `config/taxonomy-configuration.php`; labels only, nothing in matching reads them), eighteen: National Jamborees, World Jamborees, Camporees, Awards, Advancement, Merit Badges, Programs, Adult Training, Order of the Arrow, High Adventure, Publications, Memorabilia, Organizations, Council History (`council-history`), Camp Life (`camp-life`), Districts, Troops and Units (`units`), Camporees and Local Events (`local-events`), and last Other subjects (`general`). No kind, or a kind not in the list, is refused.
- A person can: add a candidate; approve it (makes the term, fires `sm_taxonomy_entry_approved`); return it to candidate (only while no memory is filed under it and no subject sits under it); deprecate it; mark it verified (a signed-in person only); add a name, a misspelling, a supporting word or a ruling-out word; correct its facts; merge it into another entry.
- A new entry is always a candidate and unverified. Code never marks an entry verified.
- A name is held by one entry only: a proposal whose name, or one of whose other names, another entry that is not deprecated already holds is refused with `conflict` and that entry's key.
- **No circle of parents.** `DictionaryService::correct()` walks up from the new parent; when it comes back to the entry itself the correction is refused (`invalid`) with a message that names both entries. An entry as its own parent stays refused.
- Several at once: `approve_many()` approves the ticked candidates, a wider entry before the entries under it, each through `approve()`; 100 at most.
- **An entry with no rule finds nothing, and the page says so.** On **Historical Dictionaries**, an entry that is in use (not deprecated) and has no draft or validated rule shows, in its row: "No rule yet: no memory can be found for this subject." A person who may change rules gets the button **Make the usual rules**; anyone else is told that an administrator or a manager makes them.
- Page: **Historical Dictionaries**. Page: **Taxonomy Manager** (the approved subjects as a tree, each with its number of memories).

## 4. The rules

- `Rule` (contract 5.3) and `RuleValidator` in the Domain; `RuleRepository` keeps every version; `RuleService` saves, validates, retires, switches "file by itself", and previews.
- Kinds of condition: `phrase`, `alias_of_entry`, `regex`, `near`, `fuzzy`, `has_term`, `year_between`, `place_is`. Groups: `all`, `any`, `none`.
- Saving always makes a new draft version. Validating fires `sm_taxonomy_rule_validated` and needs an approved subject. Only a validated rule can file by itself.
- **The usual rules.** `UsualRules` (Domain) writes, from an entry's names, two draft rules:
  - `<key>/names`: the memory names the subject (any name of the entry, anywhere; review always);
  - `<key>/near-spelling`: the same names with one wrong letter, as a PDF may be read (starting score 30; review always). It is made only from names long enough for that to be safe (two words or more, or one word of eight letters or more); when no name is, only the first rule is made and the page says so.
  `RuleService::make_usual( $entry_key )` saves them as drafts (right `smt_manage_rules`), and refuses when the entry already has a rule in use. They are ordinary rules afterwards: a person can change, validate or retire them.
- When Analysis proposes an entry it proposes its rules too (`propose_rule`, contract 6.1); they arrive as drafts.
- Several at once: `validate_many()` validates the ticked drafts, each through `validate()`; 100 at most. REST `POST rules/validate-batch`.
- Screen: **Classification Rules**, with **Try the rule (nothing is kept)**, a tick box per draft, **Tick the … drafts shown** and **Validate the … ticked**.

## 5. The classifier

- `Tokenizer` turns text into lower-case words with their places, and joins a word broken over two lines by a hyphen.
- `PhraseAutomaton` (Aho-Corasick over words) finds every phrase of a run in one pass, whole words only.
- **Plural and singular.** `WordForms` (Domain, Text) gives a name's simple other number by fixed rules on its last word: `conclave` and `conclaves`, `camporee` and `camporees`, `box` and `boxes`, `ceremony` and `ceremonies`. Every name, supporting word and ruling-out word of an entry is looked for in both numbers, on word boundaries, in the same single pass. A form that is itself a name or word somebody typed belongs to whoever typed it. Words a rule's author typed into a condition (`phrase`, `near`, `regex`, `fuzzy`) are matched as typed. A find made through the other number is marked so (`form: other_number` in the evidence), and the screen says "plural or singular of a name".
- `FuzzyPhraseMatcher` finds a phrase with at most one or two wrong letters in a word; a year or a word of three letters or fewer must match exactly.
- `ConditionEvaluator` answers one condition. `Classifier` runs a run's rules over one memory and gives one result per subject (contract 5.4): a score from 0 to 100, the relationship (`primary`, `secondary`, `incidental`, `ambiguous`), the evidence, the reasons, and whether a historian must look.
- Score: the rule's starting score, plus what it adds for a find in the title, in the Subject field, for nearness, and for a supporting word; held between 0 and 100.
- **Found in the text only.** When a subject is found in the text, the summary or the PDF text and neither in the title nor in the Subject field, two counts are taken over every find (not only the ones shown): how many times, and on how many of the memory's PDF pages that hold words. The score gains `often_bonus` (10) when there are `often_at` (5) finds or more and at least one find for every `often_pages` (4) PDF pages, so that five mentions in a two-hundred-page book do not count as often; and `spread_bonus` (10) when the finds lie on at least `spread_pages` (3) pages and on at least one page in `spread_share` (5). The numbers are in `config/taxonomy-configuration.php` (`text_weight`), not in a rule. The score of such a result is held below the rule's "mainly about" mark, so text alone never makes a memory "mainly about" a subject. One mention stays a passing mention; a document that is plainly about the subject reaches "partly about".
- Every such result carries the reason `text_only`, which always sends it to a historian and so keeps it from being filed by a rule that files by itself.
- The evidence of a result holds one entry of the plugin's own, `field: counts`, with `occurrences`, `pages` and `pages_read`, and the sentence a person reads ("Found 7 times in the text, on 4 of 12 PDF pages.").
- Ruling-out words work the same for every subject: a find within 8 words of one, in the same piece of text, does not count, and is not counted above.
- Safeguards a rule cannot switch off: a misspelled match, a clash of dates, a year that is no known edition, a draft rule, a candidate subject, words that fit two unrelated subjects, and a find in the text only always need review.
- An exact name holds its words against a looser find of an unrelated subject; between two subjects under one parent a shorter name inside a longer one gives way.
- A wider subject is left out when one of the subjects under it was found, unless it carries a question of its own.
- `DocumentBuilder` reads a memory into the contract's document shape (5.1). `sm_taxonomy_document` and `sm_taxonomy_results` let another plugin add to it.

## 6. The queue

- Action Scheduler 3.9 from `vendor/`, loaded by `ActionSchedulerLoader` only when no other plugin has loaded a copy. Hook `smt_run_job_step`, group `sm-taxonomy`.
- `JobService`: start (a dry run unless told otherwise), pause, resume, cancel, retry. The same job is never queued twice. A job that names memories takes at most 1,000.
- A job for one discovery collection asks `apply_filters( 'sm_taxonomy_collection_post_ids', null, $collection_id )` at every step and never calls Discovery.
- `JobRunner::step` does one bounded step: at most 25 memories and 20 seconds, under a lock, then queues the next. A step reads the job again once it holds the lock.
- `JobService::step_now()` runs a working job's next step in the asking request; the **Processing Queue** screen asks for it while it is open.
- A dry run includes candidate entries and draft rules, keeps its results apart from the review queue, and only the newest five dry runs keep their results.
- A real job uses approved entries and validated rules only, skips a memory whose words and rules are unchanged, and never asks again about a result a historian rejected while the memory and the rule are the same.
- Screen: **Processing Queue**. Page: **Processing History**.

## 7. Historian Review

- `ReviewService`: the queues (Suggested, Unknown year, Unclear, Date conflicts, Near-spelling, Passing mentions, Approved, not filed), approve, reject, take back, correct, approve the ticked (at most 100).
- A dry-run result, an unclear result, a passing mention and a result for a subject that is not approved cannot be approved.
- A result's card shows why: the found words marked, a plural or singular form named as such, and for a find in the text only how many times and on how many PDF pages.
- For a person who may file, **File the N approved results** is offered on every queue; a queue with nothing left says what happens next.
- Screen: **Historian Review** (Vue 3, reka-ui, Tailwind 4; source in `admin/`, built file in `assets/admin/`).

## 8. Filing and Rollback

- `FilingService`: files approved results in batches under one lock; for each link it first writes a log row saying whether the link was already there, then adds the link. It fires `sm_taxonomy_assignments_changed( post_ids, term_slugs, batch_id, 'applied' )` once per batch, so Discovery's counts follow at once.
- `RollbackService`: undoes one batch, once; removes only links logged as added and not there before; the batch's results wait for a historian again. It fires the action with `'rolled_back'`.
- Page: **Rollback**.

## 9. New memories

- One filter in Scouting Forms (`sm_forms_form_extra_html`) lets the plugin print the **Suggested subjects** box in the form that adds a memory.
- `FormSuggestions::suggest()` classifies what is typed so far with every approved subject that has a validated rule, topical subjects included, by the same matching as the queue. The strongest are shown; "mainly" and "partly" come ticked. `file_chosen()` files what the contributor ticked, logged and undoable.
- When a memory's PDF text is complete, `CompletedPdfText` starts one real job for that one memory; what it finds goes to Historian Review.

## 10. API, menu, documents

- `TaxonomyApi`: the eight methods of contract 6.1. REST namespace `sm-taxonomy/v1` for the screens; every route checks a right.
- The shared menu (contract section 14); the plugin's card, findings and two settings on the shared Dashboard, Diagnostics and Settings pages.
- The worked example: **Add the National Jamborees example** enters 24 candidate entries and 94 draft rules.
- Documents: `README.md`, this plan, `STATUS.md`, `ARCHITECTURAL-DECISIONS.md`, and the owner's guide page.

## 11. The real run for the approved hierarchy

Session 0 runs it on the test site when the recommended hierarchy has approved lines:
approve the entries (ticks, **Approve the ticked**), validate their rules (ticks,
**Validate the ticked**), a dry run, a real run, Historian Review, filing. The plugin
carries it without help: each screen says what happens next, filing fires
`sm_taxonomy_assignments_changed`, and every batch can be undone on **Rollback**.

Measured before it: the bulk actions with 50 entries and their 100 rules, and the Processing
Queue over all 2,050 memories with at least 60 approved subjects and their rules.

## 12. Tests

- **Unit** (`tests/unit`, PHPUnit, no WordPress): text, word forms, matchers, validators, the classifier (plural and singular, the counts and the weighting of a find in the text only, ruling-out words for a topical subject), the usual rules, the example's rules.
- **On the test site** (`tests/integration`): every check works with entries, rules and memories of its own and removes them again. Their keys begin `smt-test-`; their memories are drafts titled "SMT test memory … please ignore". No check needs the test database in any particular state, none resets it, and none starts a real job over a memory it did not make. `tests/integration/fixture.php` makes and removes what they share.
  - `topical.php`: one topical subject from proposal to filed links and back by Rollback; plural and singular; a find in the text only (many against one); a ruling-out word; the circle of parents; **Make the usual rules**; the form suggestion for a topical subject; a parent's query lists the memories of the subjects under it.
  - `many.php`: sixty entries given the usual rules and approved with one call each, their 120 rules validated a hundred at a time, and the Processing Queue timed as a dry run over every memory of the archive with those subjects and rules.
  - `contract.php`, `dictionary.php`, `queue.php`, `filing.php`, `pages.php`, `forms.php`, `forms-pdf.php`: what they checked before, on the same footing. `forms.php` works in several requests: its part `start` approves and validates only what is not yet, notes exactly that, and `finish` puts back only that.
  - `picture.php` only reads: it prints what the site holds of this plugin's, for comparing before and after.
  - `reset.php yes` and `tests/browser/helper.php state` belong to the long click-through and to Session 0: they are called as before.
  - `tests/what-the-rules-find.php` only reads: it lists what the validated rules find in every memory, for comparing before and after a change to the classifier.
- **In a browser** (the shared helper `signed-in.mjs`): `tests/browser/topical.mjs` clicks the new parts with entries of its own and takes pictures at 1440 and 1024 pixels wide; `tests/browser/click-through.mjs` is the long run of every screen; it works beside whatever the site holds, with entries, rules and draft memories of its own, and leaves the rest as it found it.
