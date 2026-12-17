# Status: Scouting Memories Taxonomy

As of 2026-12-13. Version 0.2.0, contract 1.3.0.

## Where it is

- On the Forms test site on this PC only (`https://sm-forms.ddev.site`), switched on.
- Not on the online Forms website. Not on live.
- The plugin folder is not seen by git yet, so nothing is committed in `sm-forms`.

## Built (roadmap steps T1 to T9, and contracts 1.1.0 and 1.2.0)

| Step | What | State |
|---|---|---|
| T1 | Plugin, its tables (eight at first, nine since F3), five rights, switching on and off | Built and checked |
| T2 | Taxonomy `sm_subject` as contract section 2 | Built and checked |
| T3 | Dictionary: add, approve, return to candidate, deprecate, verify, add words, merge | Built and checked |
| T4 | Rules: eight kinds of condition, versions, validate, retire, file by itself, try a rule | Built and checked |
| T5 | Classifier: exact phrase, whole words, one pass for all phrases, pattern, nearness, misspelling, year and place checks, score, relationship, evidence, review reasons | Built and checked |
| T6 | Queue on Action Scheduler: dry run by default, bounded steps, pause, resume, cancel, retry | Built and checked |
| T7 | Historian Review: approve, reject, take back, correct, approve the ticked | Built, checked, and clicked in a browser as a historian and as an administrator |
| T8 | Filing with a log, and Rollback | Built and checked |
| T9 | `sm_taxonomy_api`, the actions and filters of contract section 7, REST, diagnostics, tests, documents | Built and checked |
| 1.1.0 | Filter `sm_taxonomy_collection_post_ids` for the memories of one collection | Built and checked with a stand-in answer, and clicked on **Processing Queue** with Scouting Memories Discovery answering: a dry run of a published collection read its 1,158 memories to the end |
| 1.1.0 | Action `sm_taxonomy_entry_returned_to_candidate` | Built and checked |
| 1.1.0 | `doc_key` on every page of PDF text in `build_document` | Built and checked |
| 1.1.0 | Shared **Diagnostics** and **Settings** pages (contract section 14), with this plugin's sections on them | Built and checked |
| 1.2.0 | The plugin reports contract 1.2.0 (`SMT_CONTRACT`, `sm_hds_contract_versions`, `contract_version()`) | Built and checked |
| 1.2.0 | A name is held by one entry only: `propose_entry`, and a person adding an entry on **Historical Dictionaries**, are refused a name or other name that an entry which is not deprecated already has. The answer is `conflict` and carries `entry_key`, the key of the entry that holds the name. The answer for a key that is already there carries `entry_key` too | Built and checked |
| T3 | Merge: a candidate duplicate is removed with every version of its rules and every result for it; an approved duplicate stays as a deprecated entry, without a subject term, with its rules retired | Built and checked |

## Topical subjects (2026-12-11, corrective step C4.1)

A topical subject is a subject with no year: camp staff, a conclave, a district. What was added so that one can go from a proposal to filed links and back:

- **Make the usual rules.** On Historical Dictionaries an entry with no rule says "No rule yet: no memory can be found for this subject." An administrator or a manager has the button **Make the usual rules** in that row, and one button for every entry of the list that has none. It writes two drafts: `<key>/names` (a memory that names the entry) and `<key>/near-spelling` (its names with one wrong letter). A name of one word under 8 letters gets the first only, and the message says so. An approved entry whose rules are all drafts says "Its rules are still drafts".
- **Plural and singular.** A name matches its simple plural and singular on its last word ("Conclave", "Conclaves"). A result found that way says "plural or singular of a name". A form somebody typed as a name of another entry belongs to that entry.
- **Found in the text only.** A find that is neither in the title nor in the Subject field is counted: how many times, and on how many of the PDF pages read. Often (5 finds or more, and at least one for every 4 PDF pages) adds 10; widely spread (on 3 pages or more, and on at least one page in 5) adds 10. Such a result never reaches "mainly about", always carries "Found in the text only", always waits for a historian, and its card shows the counts in a sentence.
- **Ruling-out words** work for a topical subject, in the plural too ("Sergeants").
- **A circle of parents** is refused when an entry is moved, in plain words. Each row has the box **Sit under another entry**.
- **Remove this candidate** (2026-12-12): a candidate with no subject term, no rule, no result and no entry under it can be taken out of the dictionary by a person who may approve; its names and key are free again. Check: `tests/integration/remove-candidate.php` (11 checks).
- **Four more kinds**: Council History, Camp Life, Districts, Troops and Units, Camporees and Local Events (18 in all).
- **Near spellings are looked for in one pass** over a memory's words, whatever the number of rules.
- The classifier's version and the weighting numbers are part of a run's fingerprint: the first run that files after this change reads every memory again.

### What it changed for the National Jamborees example

Read-only comparison of what the 94 validated rules find in the 2,050 memories, before and after:

| | Before | After |
|---|---|---|
| Finds | 646 | 643 |
| Mainly about | 11 | 11 |
| Partly about | 347 | 353 |
| Passing mention | 270 | 261 |
| Unclear | 18 | 18 |

- No result that was "mainly" or "partly" fell.
- Six passing mentions rose to "partly about" (for example memory 6839, 32 finds; memory 6520, 7 finds).
- Three passing mentions are gone (memories 1481, 1934, 1986): the plural "World Jamborees" of the ruling-out word "World Jamboree" stands next to the name.
- Two near-spelling finds are now exact finds of a plural.
- Every result still waits for a historian.

### Subjects under subjects

A memory is linked to the subject that was found; when a subject and the wider one are both found, only the narrower is kept. A WordPress query for the wider subject's term takes in the terms under it (`include_children`, on unless switched off), so a parent's page lists those memories, each once. A term's own stored count is its direct links only, so a page must count the query. `sm_taxonomy_collection_post_ids` is a filter this plugin asks and Discovery answers. Nothing was changed for this; `topical.php` proves it.

### How long the queue takes

`tests/integration/many.php`, 2026-12-11: 60 entries of its own given the usual rules with one call (120 drafts, 0.5 seconds), approved with one call (0.7 seconds), their rules validated in 2 calls (0.3 seconds). Then a dry run over all 2,050 memories with 84 subjects and 214 rules: 61 seconds of work the first time and 50 the second, in 83 steps of 25 memories, 7,890 results. It is timed as a dry run because a run that files would replace what waits for a historian on the test site.

## Priority 7: new memories (roadmap steps F1 to F3)

| Step | What | State |
|---|---|---|
| F1 | One filter in Scouting Forms, `sm_forms_form_extra_html`, where a form is drawn, just above its button | **Done and checked on 2026-12-03** |
| F2 | The "Suggested subjects" box on the "Add a Post" form | **Done and checked on 2026-12-07**; on 2026-12-09 clicked on the real "Add a Post" page, signed in as a historian |
| F3 | Queue one memory, once, when its PDF text is complete | **Done and checked on 2026-12-07**; on 2026-12-09 checked against real rows in the PDF queue's two tables |

### F1: what was changed in Scouting Forms

One file, four lines added, nothing renamed or moved, not committed:

- `wp-content/plugins/scouting-forms/src/Forms/Rendering/FormTemplate.php`: in `render()`, between the spam guard's fields and the button, the line `$html .= (string) apply_filters('sm_forms_form_extra_html', '', $form, $fields, $state);` with a three-line comment. A plugin that listens is handed the form, its fields and what is being shown, returns the HTML of its box, and may queue its script there. With nothing listening, nothing is added. Scouting Forms does not name this plugin.

How it was checked (Scouting Forms has no stored test suite, so two scripts were written in this plugin's `tests/forms/`):

- `draw-forms.php` draws all 19 published forms as a visitor, a subscriber, a historian and an administrator (76 draws) and prints the HTML. Before the change and after it, with this plugin switched off: the 76 draws are the same, byte for byte.
- `send-form.php` sends "Add a Post" through Scouting Forms' own handler (security code, spam guard, checks, entry, post, mail, the hooks after saving) and prints the entry, the memory, its meta and its terms. Before the change and after it, with this plugin switched off: the same entry fields, the same memory, the same meta, the same terms, one mail written to the test mail log each time.

### F2: the "Suggested subjects" box

In the form that adds a memory ("Add a Post"), just above the button, there is now a box
titled **Suggested subjects**. It stays hidden until there is something to suggest. As the
title, the text, the Subject field, the years and the places are filled in, the box lists the
approved subjects whose validated rules fit, each with a tick box and a few words on what was
found ("found “1937 National Jamboree” in the title"). A subject the memory is mainly or
partly about comes ticked; a passing mention comes unticked. The person leaves or removes
each tick. What they ticked is sent with the form.

When the form has made the new memory, the ticked subjects are filed on that memory and on
no other:

- each choice is kept as a result of its own with the reason `chosen_in_form`, marked approved
  by the contributor, with what the rules found in what was sent as its evidence;
- the links are made in one batch, each written to the log before it is made, so the
  **Rollback** page lists the batch and can undo it; after an undo the choices wait under
  **Historian Review** like any other suggestion;
- only approved subjects can be chosen; anything else that is sent is left out;
- a later job does not suggest the same subject for that memory again.

The box is never in the form's way. It is drawn only on a form that adds a new memory (not
when an entry is being edited, not on any other form), and only while at least one approved
subject has a validated rule. If the site does not answer, answers with an error or answers
after six seconds, the box stays hidden and the form works as it always has. The script is
plain JavaScript with no library, and it stops no key, no click and no sending.

Parts (all in this plugin; Scouting Forms was not changed again):

| File | One job |
|---|---|
| `src/Infrastructure/Integration/MemoryFormAdapter.php` | Says which form adds a memory and which of its fields is which, read from the form's own settings |
| `src/Application/Forms/FormSuggestions.php` | Suggests approved subjects for what was typed; files the ticked ones on the new memory |
| `src/Presentation/Forms/SuggestionsBox.php` | Draws the empty, hidden box through Scouting Forms' filter and queues the script |
| `src/Presentation/Forms/ChosenSubjects.php` | When the form has made the memory (`wp_after_insert_post`), hands the ticked subjects over to be filed |
| `assets/js/form-suggestions.js` | Reads the fields as they are filled in, asks the site, lists the suggestions, keeps the person's ticks |
| REST route `POST sm-taxonomy/v1/form-suggestions` | Answers the script. Needs the code the box was drawn with; reads only what is sent; changes nothing; answers only with names of approved subjects |

Also changed for it: `FilingService::file_chosen()` (files a contributor's own choices; every
other fence of a batch holds), `DocumentBuilder::build_typed()` (a memory still being typed,
cut to 20,000 characters), and `ResultRepository` (a result with no job is a contributor's
choice and counts as a real one in the review lists and when a later job looks for earlier
decisions).

Class names: the box uses only class names the theme's stylesheet already holds, the same
ones the form's own section titles, help texts and tick boxes use. None was missing. The
integration check reads the stylesheet and fails if one ever is.

How it was checked on the test site (2026-12-03 and 2026-12-07):

All of it was run once more, from start to finish, with the final code on 2026-12-07 (see
"What was run, and the result" for the numbers of that run). The memory numbers below are
those of the first runs.

- `tests/integration/forms.php start`: 29 checks, all pass. Two example entries approved and
  three of their rules validated; suggestions come only for approved subjects; a candidate is
  never suggested; nonsense input does no harm; a very long text is cut and answered quickly;
  the route refuses a missing code, a wrong code and a code drawn for someone else, and
  answers a subscriber and a visitor who hold their own code; the box is in "Add a Post" for
  a new memory only; every class name is in the stylesheet; the script has no jQuery, Vue or
  Alpine and never stops the form.
- `tests/forms/send-form.php` sent "Add a Post" four times as `smtest_historian`, and
  `tests/integration/forms.php sent` checked each:
  - two subjects ticked: memory 6897 is filed under exactly those two; two results with no
    job, approved, `chosen_in_form`; one batch; two log rows (added, not there before, by the
    contributor); the Rollback list shows the batch. Everything else that was saved (entry
    fields, memory, meta, the other terms, one mail) is the same as with this plugin off;
  - subjects ticked but a wrong code: memory 6902 saved exactly as with this plugin off, nothing filed;
  - nothing ticked: memory 6903 saved exactly as with this plugin off, nothing filed;
  - a candidate subject, a made-up key and an approved subject sent: memory 6904 is filed
    under the approved one only.
- `tests/forms/draw-forms.php`: with this plugin off, all 76 draws are still byte for byte as
  before F1. With it on, only "Add a Post" as a historian and as an administrator differs (the box).
- `tests/forms/box-browser.mjs`: 19 checks in a real browser (Edge, driven by the Playwright
  the guides already have), all pass. The box appears after a title is typed, with the 1937
  jamboree ticked; the site is asked once for the whole title, not once per letter; a tick
  taken off stays off; a ticked subject stays listed when the text changes; the text box, the
  Subject field, the years and a picked state are read; the ticked subject would be sent with
  the form; and for five kinds of failure (no answer, error, a page that is not an answer, a
  refused code, an answer after eight seconds) the box stays hidden and the form is untouched.
  It runs on a test page (`tests/forms/box-page.php`) that holds the form's real HTML, the
  theme's stylesheet and both scripts, opened by a visitor who is not signed in.

On the real page (2026-12-09, `tests/browser/click-through.mjs`, part `form`): signed in as
`smtest_historian` in Edge, `/add-a-post/` was opened. The box is hidden at first. After a
title with "1937 National Jamboree" was typed it appeared with that subject ticked ("found
“National Jamboree” in the title"). A category was ticked, a state and a council picked from
the theme's search boxes, the years typed, and the text typed into the theme's own text
editor (the hidden field the form sends held it). The tick was taken off and put back, the
page's own **Submit** was pressed, and the page answered "Your responses were successfully
submitted. Thank you!". The memory was saved with its title and text and filed under the
ticked subject only. The test then removed the memory, the entry and the two year terms.

### F3: a memory is queued once when its PDF text is complete

The plugin listens to the PDF plugin's signal `scouting_pdf_document_text_changed`, which
comes with a PDF's key each time a page is read or a reviewer corrects a page. On each signal
it looks up the memory the PDF queue recorded for that PDF and asks how far every PDF of
that memory is read. When every one is finished, it starts one real job for that one memory.
What the job finds waits under **Historian Review**; nothing is filed because of the signal.

When a PDF is finished (master decision AD-19):

- **The pages are counted from the PDF queue's page rows**, not from its counter
  `pages_done`. The PDF plugin sends the signal as it saves a page and brings that counter up
  to date only afterwards, so at the last page's signal the counter is one page behind and no
  further signal follows. The page count (`total_pages`) and the memory (`post_id`) come from
  `wp_scouting_pdf_ocr_docs`; the pages are counted in `wp_scouting_pdf_ocr`.
- **A page the PDF queue itself gave up on counts as finished**, as it does for the PDF
  queue. Otherwise one unreadable page would keep a memory from ever being queued.
- **A page that failed for a reader (source `reader`) does not count as finished.** The PDF
  queue does not close a PDF over such a page: it takes the page over once more. While a PDF
  of the memory has such a page, the memory is not queued.
- At least one page must be read.

"Once" means once for that state of the reading. The plugin remembers, in its own table
`wp_smt_pdf_text_jobs`, a fingerprint of the memory's PDFs (key, page count, pages read) and
the job it made:

- the same signal again (another page, a reviewer's correction) queues nothing;
- a memory with two PDFs waits until both are finished;
- if a page that had been given up on is read later, or another PDF is added and read, the
  text is more complete, and the memory is queued once more;
- while a job for the same memory is still working, no second one is started;
- with no validated rule there is nothing to look for: nothing is queued and nothing is
  remembered, so a later signal or a person's own job is not held back.

It only reads the PDF queue. No PDF is read, opened, queued or delayed because of it, the
timer `scouting_pdf_ocr_tick` is never touched, and nothing is written on the memory. If the
lookup fails for any reason, the signal goes on undisturbed.

Limits:

- Only the memory the PDF queue recorded for a PDF is queued. A PDF shown in a second memory
  does not queue that second memory.
- A rule the owner has switched to file by itself still files by itself in such a job, as in
  every real job; no rule is switched that way.
- The PDF plugin sends its signal when a page is read, not when a page fails. If the last
  thing that happens to a memory's PDFs is the PDF queue giving up on a page, no signal
  comes at that moment, and the memory is queued at the next signal for one of its PDFs (a
  page read later, or a reviewer's correction). A person can always start a job for the
  memory by hand.

Parts: `src/Application/Pdf/CompletedPdfText.php` (decides), `src/Application/Pdf/PdfReading.php`
(the question it asks), `src/Infrastructure/Integration/PdfTextAdapter.php` (answers it from
the PDF queue's two tables, read only), `src/Infrastructure/WordPress/PdfTextJobs.php` (the
table; the tables' version is 2), `JobService::enqueue_one_unasked()` (one memory, a real
job, started by nobody).

How it is checked: `tests/integration/forms.php pdf <memory>`, 40 checks.

- with real rows (leave given by the master architect on 2026-12-08, test site only). The
  test site's PDF queue is empty: both of its tables hold no row. The check writes one test
  PDF of three pages for the test memory into `wp_scouting_pdf_ocr_docs` and
  `wp_scouting_pdf_ocr` (only when both are empty; the document is marked done, so the PDF
  queue itself never takes it up), fires the PDF plugin's real signal
  `scouting_pdf_document_text_changed` at each state, and lets this plugin's real reader
  (`PdfTextAdapter`) and real listener answer:
  - two of three pages read: not queued;
  - the third page failed for a reader: not queued, nothing remembered (the PDF queue tries
    it once more);
  - the third page given up on by the PDF queue itself: queued, one real job for that one
    memory, started by nobody;
  - the signal twice more: not queued again;
  - the job run, then the third page read after all: queued once more, and only once.

  The rows are removed whatever happens, both tables are checked to be empty again, and the
  signal then queues nothing. 10 of the 40 checks.
- with a stand-in, for the cases one test PDF cannot show: page count unknown; a second PDF
  half read; a change while a job still waits; a PDF on a page that is not a memory; a
  reader that breaks;
- the PDF queue's timer, and the memory's title, text, modified time and settings, are the
  same before and after.

No real PDF was read on the test site: the PDF queue's timer is not scheduled there
(decision record UD-08). The auto-increment counters of the PDF queue's two tables moved on
by the test rows; nothing else of them changed.

### A fault found in Scouting Memories Core (not this plugin's; mended on 2026-12-07 in Core 0.11.1)

**Mended.** On 2026-12-07 Session 0 mended it with the owner's word: Scouting Memories Core
is version 0.11.1 and loads the class `Taxonomy` by itself (commit `5806da8` on the branch
`tailwind-theme`, carried into `sm-forms`; not committed there and not online). Session 0
checked it with this plugin's `tests/forms/send-form.php` as `smtest_historian` (entry 19635,
memory 6969, both removed again with `remove-sent.php`), and this session's final rerun
printed the same: "had to be loaded by this test: no". A sent "Add a Post" now ends with its
success message and files the memory under its state, council, lodge, camp and dates.

What the fault was, as found on 2026-12-03: sending "Add a Post" saved the entry and the
memory and then stopped with `Class "Taxonomy" not found` in
`scouting-memories-core/legacy/PostEntry.php` line 134. The person saw an error page, and the
memory did not get its state, council, lodge, camp and date terms. Core has the file
`legacy/Taxonomy.php`, but the list `LEGACY` in Core's `src/Autoloader.php` left the class
out; the old theme used to load it. This was so before any change described here, with this
plugin switched off.

`send-form.php` still holds its way round the fault: when the class is missing it loads
Core's own file, unchanged, and says so in what it prints. With Core 0.11.1 that part does
nothing any more. Because of it, every send recorded in this document, also those from
before the fault was mended, already filed the memory under its place and date terms (that
is where the year terms 1094, 1095, 1116 and 1117 came from). A send made in a browser
before 2026-12-07 would not have.

## "Other subjects" (2026-12-10, master decision AD-24)

The dictionary refused every subject that is not a jamboree, an award and so on, because an
entry's kind had to be one of thirteen. The list now ends with a fourteenth, `general`, shown
as **Other subjects**: `propose_entry` takes it, and **Kind** offers it in the filter and in
the form that adds an entry on **Historical Dictionaries**. An entry with no kind, or with a
kind that is not in the list, is still refused, now in these words: `Choose a kind for the
entry from the list under "Kind". A subject that fits none of the others goes under "Other
subjects".` Nothing else knows the number of kinds: the worked example, the rules, the form's
box and Taxonomy Manager take an entry's kind as it is. No contract version changed.

## Filing is offered on every queue (2026-12-10, found by the master architect's walkthrough)

A person who followed the guide opened **Historian Review** with 339 approved results
waiting and found no button to file them: the page opens on **Suggested**, and the button
was drawn only on the queue **Approved, not filed**. Changed in
`admin/src/screens/ReviewScreen.vue`:

- For a person who may file, the button is there whichever queue is open, and names how many
  wait: **File the 339 approved results** (**File the 1 approved result** for one). The
  question box, the 100 at a press and the line afterwards are as before.
- When none waits it reads **File the approved results**, cannot be pressed, and under the
  buttons the page says: `No approved result waits, so there is nothing to file.`
- A queue with nothing left in it, while approved results wait, says what happens next. To a
  person who may file: `Nothing waits in this queue. 339 approved results wait to be filed.
  To file them, click "File the 339 approved results" above.` To a historian: `Nothing waits
  in this queue. 339 approved results wait to be filed. An administrator or a manager files
  them: there is nothing more for you to do with them here.`

On **Historical Dictionaries** the boxes under **Add a name or word** and **Merge into
another entry** have labels a person sees and a screen reader reads: **What it is**, **The
name or word**, **Key of the entry that stays** (before, they had a label for a screen reader
only). `tests/integration/dictionary.php` checks that every such label is tied to one box
only.

The click-through now presses the filing button from the page as it opens, without clicking a
queue first, empties one queue as a historian and reads its box, and reads the same box and
the greyed button as an administrator. Its check "a paused job stands still" no longer
counts on a step that was under way at **Pause** being done within two and a half seconds:
it takes the number once it has been the same on two looks.

## The click-through (2026-12-08 to 12-10)

Every screen was clicked in a real browser (Edge, driven by Playwright) signed in as
`smtest_historian` and as `smtest_admin`, with no password, through the shared helper
`E:\WEB\docs\historical-discovery-system\tests\browser\signed-in.mjs`. It is kept as one
repeatable test, `tests/browser/click-through.mjs` (230 checks; about 25 minutes; it
works beside whatever the site holds and removes everything of its own). Every message is read as the
page stands a second after loading. Every screen was photographed at 1440 and at 1024 pixels
wide (62 pictures in `tests/browser/shots/`), each picture is checked by the test for anything
running off the side, and each was looked at.

What was clicked:

| Screen | As | What |
|---|---|---|
| Historical Dictionaries | historian | Filter and search; add an entry by hand; the duplicate-name refusal (names the entry that holds it); add a child entry; approve (child before parent refused, then parent, then child); mark as verified; add another name, a supporting word; merge a duplicate; deprecate; return to candidate (also from a deprecated entry); **Approve the ticked** with nothing ticked (refused) and with all 24 candidates of the example (one press). The example button is not offered; the page says who adds it |
| Historical Dictionaries | administrator | **Add the National Jamborees example** when it is already entered: "Added 0 candidate entries and 0 draft rules. 24 were already there." |
| Classification Rules | administrator | Search; **Open**; edit and **Save as a draft**; **Try the rule** on 25 found memories (nothing kept); **Validate** refused while the subject is a candidate, done once it is approved; **Let it file by itself** and **Stop filing by itself**; **Retire** (asks first); **Write a new rule**; **Tick the … drafts shown** and **Validate the 94 ticked** (one press) |
| Classification Rules, Processing Queue, Rollback, Settings | historian | Not in the menu; opening the address is refused |
| Processing Queue | administrator | A dry run of all 2,050 memories watched to **Finished** on the page (41 to 46 seconds); **Pause**, a paused job stands still, **Resume**; **Cancel** (asks first); a dry run left alone with the page closed (finished 16 to 59 seconds after it was started, seen on Processing History); **Chosen memories** with numbers, with none (refused), with a number that is no memory (counted as could not be read, with the reason, and **Retry** offered); **Collection number** (a collection that holds nothing is refused; a published collection of 1,158 memories read to the end, Discovery answering); **Show what it found** with its pages; then a real job (43 to 45 seconds, 646 results for a historian) |
| Historian Review | historian | The seven lists with their numbers; the evidence with the found words marked; an unclear result cannot be approved before it is corrected; **Approve**, **Reject**, **Take back**; **Correct** (another subject, how much the memory is about it); **Add another name**; **Tick all on this page** and **Approve the 20 ticked**; **Next** and **Previous**; a queue emptied (approved with the ticks, the rest rejected) and what its box then says. No filing button on any queue and no Rollback link |
| Historian Review | administrator | A press that gets no answer (made on purpose): the message, the ticks kept, pressed again; 120 or more results approved page by page; the page opened afresh, on **Suggested**: **File the N approved results** pressed there, 100 filed; the button then names the rest; an emptied queue's box names the button; pressed again from that queue: the rest, "0 more wait"; the button greyed, with the reason under it |
| Taxonomy Manager | both | The tree, each subject with its number of memories, before and after filing |
| Rollback | administrator | The three new batches each with **Undo this batch**; undo; the same batch undone a second time is refused ("This batch was already undone."); every link removed; **File the approved results** on this page |
| Processing History | both | Every job with its state in the words of the Queue page |
| Diagnostics, Dashboard | both | This plugin's section and card |
| Settings | administrator | **Save the queue settings** (20, and back to 25) |
| "Add a Post" (the real page) | historian | See "F2" above: title typed, box seen, ticked, sent with the page's own button, success message; what the send made was removed |

What it found, and what was changed:

1. **Messages vanished.** The PublishPress Capabilities plugin takes every WordPress notice
   off the page a moment after loading. The plain pages now print the plugin's own
   `smt-note` block (decision 36).
2. **One click, dozens of times.** 24 entries each needed **Approve** and 94 rules each
   **Validate**. Now: **Approve the ticked** and **Validate the … ticked** (decision 34).
3. **A job could stand still for a person who only clicks.** The Processing Queue page now
   keeps its job moving while it is open, and says in plain words what happens when it is
   closed (decision 35).
4. **States and counts in code words.** Processing History showed `completed`,
   `awaiting review`; the Found column showed `primary`, `incidental`; a result card showed
   `(publish)`. All are plain words now, the same on every page.
5. **Squeezed cards.** A style of the Dashboard card (at most 420 pixels wide) also caught
   every card of the three built screens: evidence was squeezed and a list in the rule
   editor was cut off. The built screens' cards now use the full width.
6. **A number that is no memory** was passed over in silence ("2 of 2 read"). It is now
   counted as could not be read, with the reason (decision 37).
7. **A deprecated entry** offers **Return to candidate** on the page.
8. **The example button** comes with rules, which a historian may not add. It is shown to
   an administrator or manager only; a historian reads who adds it.
9. **Small wording and spacing**: "1 links removed" and "1 memories" now read "1 link" and
   "1 memory"; this plugin's Dashboard card no longer touches the card above it.
10. `tests/integration/reset.php` puts back every validated rule, not only the example's own.
11. **25 memories read and counted twice** ("2075 of 2050 read"; seen once, on 2026-12-10,
    in the fifth whole run). Since the page keeps a job moving, two workers can ask for the
    same step at the same moment: the page and the background queue. A step looked at the
    job first and took the lock afterwards; when another worker finished its step in
    between, the second went on from the place it had seen before. Each result was still
    kept once, but the count was wrong. A step now reads the job again once it holds the
    lock (`JobRunner::step`). `queue.php` runs the other worker's whole step at exactly that
    moment and checks that the job ends with 60 of 60 read; without the mend that check fails.

Not this plugin's, seen while clicking (told to the master architect):

- Playwright itself can stop with `Cannot read properties of null (reading 'valid_from')`
  when a kept-open connection was closed. The click-through catches exactly this and goes on.
- Once, a script of WordPress itself failed on a dashboard page when one script request was
  dropped. The click-through loads the page once more in that case and judges it again.
- On the test's own road to the site (the helper keeps connections open and never repeats a
  request that sends something) a button's request can be lost. It happened once, in a run
  the master architect made on 2026-12-10: on Historian Review the screen said "The website
  did not answer. Check your connection and try again.", kept the 20 ticks and left
  **Approve the 20 ticked** to press again. The screen was right; the test had taken for
  granted that every press is answered, and stopped. Now the test uses the waiting
  connections once before every send (so a closed one is found by a request that only
  reads, which the helper repeats), and when a screen still says the website did not answer
  it presses the button again, as a person would, and notes it. A browser on the site's real
  address repeats such a request by itself.
  The test also loses a send on purpose (the request of **Approve the ticked** is cut twice):
  it checks that the screen says so in plain words, keeps every tick and leaves the button to
  press again, and that pressing again approves the ticked.

## What was run, and the result

Run on 2026-12-11 on the test site, beside the approved National Jamborees example (24 approved subjects, 94 validated rules, 339 filed links, jobs 478 and 479). Nothing failed, and after each check the site was as before (`tests/integration/picture.php` prints the same line).

| Test | Result |
|---|---|
| `tests/unit` (PHPUnit, no WordPress) | 58 tests, 467 assertions, all pass |
| `tests/integration/topical.php`: a subject with no year from proposal to filed links and back | 73 checks, all pass |
| `tests/integration/many.php`: 60 entries at once, and the queue timed | 11 checks, all pass |
| `tests/integration/contract.php` | 41 checks, all pass |
| `tests/integration/dictionary.php` | 55 checks, all pass |
| `tests/integration/queue.php` | 49 checks, all pass |
| `tests/integration/filing.php` | 62 checks, all pass |
| `tests/integration/pages.php` | 10 checks, all pass |
| `tests/integration/forms.php start` | 29 checks, all pass |
| `tests/forms/send-form.php` as `smtest_historian`, twice (one subject ticked; nothing ticked) | Both saved; removed again by `tests/forms/remove-sent.php` |
| `tests/integration/forms.php sent` (ticked), `sent` (none), `pdf`, `finish` | 8, 3, 40 and 9 checks, all pass |
| `tests/browser/topical.mjs`: the new parts clicked in Edge as a historian and as an administrator, 18 pictures at 1440 and 1024 wide | 46 checks, all pass |
| The front page | 47,860 bytes: it answers with content |
| `tests/integration/picture.php` before and after everything | The same line: 24 subjects, 339 links, 198 batches in the log, jobs 478 and 479 |

### Filings corrected, 2026-12-13

A find in the text only is no longer filed as one of many. All ten filing batches were undone on Rollback (525 topical links, 339 National Jamboree links), words and rules were corrected, every memory was read again (job 615), and only the 449 results with the subject in the title or the Subject field were approved and filed.

- Not filed any more because the find was in the text only: 77 topical results and 328 National Jamboree results. They wait in Historian Review. The National Jamborees example went from 339 links to 11, and 17 of its 24 subjects now hold no memory.
- Not filed any more because the title does not belong: six "Camp Guide ..." portraits (the other name "Camp Guide" was taken off Camp Publications), three Order of the Arrow ceremony papers (Camp Traditions: rule `ceremony-at-a-camp` and three ruling-out words), and "Activities & Demonstrations on Troop Sites Poster" (Troop and Unit Memories: ruling-out word "Troop Sites").
- The words and rules were corrected with `tests/browser/corrective-helper.php`, through the plugin's services as the administrator test login. Undoing, approving and filing were clicked.
- The clean-up for deleted memories also removes their log rows. 30 batches in which every memory had been deleted are therefore no longer on Rollback.

### Dictionary routes for the My Account page, 2026-12-16

The Subjects tab of the front-end My Account page (built in the theme and the core plugin) reads and changes the dictionary through these routes under `sm-taxonomy/v1`. It sends the person's cookie and the `wp_rest` nonce in `X-WP-Nonce`. Every answer has the contract's shape (5.7): `ok`, `errors` (each with `code` and `message`), and the parts named below. A refusal by the service comes with 403 (not allowed), 404 (not found), 400 (invalid) or 409 (conflict). A person without the route's right gets WordPress's own 403 (401 when not signed in). Each change is one call of `DictionaryService`, which checks `smt_manage_vocabulary` again itself.

| Route | Right | Sent | Answer, besides ok and errors |
|---|---|---|---|
| `GET /entries` | `smt_review` | `status` (candidate, approved, deprecated or all; none = approved and candidates), `domain` (a kind's slug), `search` (name or key), `limit` (1–500, 500 if none), `offset` | `entries` (each: entry_key, canonical_name, domain, parent_entry_key, status, aliases, verification_status, memories), `total`, `domains` |
| `GET /entries/{key}` | `smt_review` | | `entry` (every part of contract 5.2 and memories), `domains` |
| `POST /entries` | `smt_manage_vocabulary` | canonical_name, domain; optional entry_key, aliases[], parent_entry_key, date_start, date_end, ocr_variants[], supporting_terms[], exclusion_terms[], source_refs[] | `entry_key` (also on a held name, of the entry that holds it) |
| `POST /entries/{key}/rename` | `smt_manage_vocabulary` | `name`, `keep_old` (true if none) | `name`, `old_name`, `kept`, `entry_key` |
| `POST /entries/{key}/correct` | `smt_manage_vocabulary` | `changes`: any parts of contract 5.2; the key and the state are not changed | `entry_key` |
| `POST /entries/{key}/approve`, `/candidate`, `/deprecate`, `/verify`, `/remove` | `smt_manage_vocabulary` | | as `DictionaryService` answers (`/remove` adds `name`) |
| `POST /entries/{key}/merge` | `smt_manage_vocabulary` | `into`: the key of the entry that stays | as `DictionaryService::merge` answers |
| `POST /entries/{key}/words` | `smt_manage_vocabulary` | `kind` (alias, ocr_variant, supporting, exclusion), `value` | `entry_key` |
| `DELETE /entries/{key}/words`, or `POST /entries/{key}/words/remove` | `smt_manage_vocabulary` | `kind`, `value` | `entry_key` |

- `memories` is WordPress's own count of the entry's subject: the published memories filed under it. It is 0 when the entry has no subject. It can differ from Discovery's public count when a published memory has a password or a role limit.
- An entry has no description or notes field. What comes closest is `source_refs`, shown as **Sources** on Historical Dictionaries.
- Checked by `tests/integration/rest-dictionary.php` (every route as `smtest_historian`, `smtest_subscriber` and a visitor) and, over real HTTP with the nonce, `tests/browser/rest-dictionary.mjs`.

### Numbers of sections and units, 2026-12-14

Eighteen memories with their subject in the title were not found, because of how the number or name is written there. The words and rules were corrected in general form with `tests/browser/corrective-numbers.php`, through the plugin's services as the administrator test login. The archive was read again (job 757), all twenty titles newly found were read, and eighteen results were approved and filed by clicking. The site holds 467 filed links; the 449 from before are all still there.

| Subject | Links added | What is found now |
|---|---|---|
| Sections and Regions | 9 | IIG, II-B, 2-B, 2 & 3, NE-6 (rule `numbered`). Roman numbers and letters must be capitals, so "area in" is no area. A number standing alone counts only in the title or the Subject field |
| Troop and Unit Memories | 7 | Post, Pack, Crew, Den or Ship with a number, in the title or the Subject field (rule `numbered`). It stands back from the American Legion, the VFW, a trading post, an army post and a year; other names "Cub Scout Pack" and "Venture Crew" |
| Camporees and Local Events | 1 | "Campree", as a misspelling |
| National Conferences | 1 | "National ... Conference" with up to six words between (rule `words-between`); other name "National Order of the Arrow Conference" |

- Left waiting in Historian Review: memory 697, a draft whose whole text is "demo".
- Checked by `tests/integration/numbered.php`, also with titles that must not be found.
- Historian Review shows a memory's title as it is written: "Area 2 & 3", not "Area 2 &#038; 3".

### Rename, 2026-12-13

Historical Dictionaries has **Rename** in each row of a candidate or an approved entry, for whoever may use the other dictionary buttons. The key and the subject's slug stay. The old name is kept as another name unless the tick is taken off. Like the other changes to an entry, it is written down as the entry's time of change, and a kept name with who added it and when; the plugin keeps no separate history of names. Checked by `tests/integration/rename.php` and, by clicking, `tests/browser/rename.mjs`.

### Proof run of every suite, 2026-12-16

Run on the final files, against the site as it stands after the corrections above: 33 approved subjects (24 National Jamboree, 9 topical), their validated rules, 467 filed links, 180 batches in the log, the waiting results of job 757.

| Suite | Result |
|---|---|
| Unit (`vendor/bin/phpunit`) | 59 tests, 470 assertions, all pass |
| `tests/integration/topical.php` | 74 checks, all pass |
| `tests/integration/contract.php` | 41 checks, all pass |
| `tests/integration/dictionary.php` | 55 checks, all pass |
| `tests/integration/queue.php` | 49 checks, all pass |
| `tests/integration/filing.php` | 66 checks, all pass |
| `tests/integration/pages.php` | 12 checks, all pass |
| `tests/integration/remove-candidate.php` | 15 checks, all pass |
| `tests/integration/many.php` | 11 checks, all pass; 2,050 memories read in 55 seconds of work |
| `tests/integration/forms.php` start, sent (ticked), sent (none), pdf, finish | 29, 8, 3, 40 and 9 checks, all pass |
| `tests/check-stored-lengths.php` | No entry or rule fails its validator; longest stored value 4,853 characters |
| `tests/forms/draw-forms.php`, this plugin off and on | Every form drawn the same for every kind of visitor, but form 6 for a historian and an administrator, which gains the box, and one script more |
| `tests/forms/box-browser.mjs` | 19 checks, all pass |
| `tests/integration/rename.php` | 23 checks, all pass |
| `tests/integration/numbered.php` | 39 checks, all pass |
| `tests/integration/rest-dictionary.php` | 36 checks, all pass |
| `tests/browser/rest-dictionary.mjs` | 12 checks, all pass |
| `tests/browser/rename.mjs` | 33 checks, all pass |
| `tests/browser/topical.mjs` | 46 checks, all pass |
| `tests/browser/click-through.mjs` (every screen, about 25 minutes) | 230 checks, all pass |
| "Remove it" on a throwaway candidate, clicked as `smtest_historian` | Removed; the page said so; picture looked at, at 1024 wide |
| `tests/integration/picture.php` before and after everything | Identical, line for line: `PICTURE e5d7708799c8ce5c93d729066194f9a3` |

Mended for this run (tests only, no change to the plugin itself):

- `click-through.mjs` no longer needs an empty site and no longer resets. It makes three entries, their rules and 171 draft memories of its own, and before every Approve, Reject, tick, filing or undo it looks that only its own results or batches are concerned. Jobs over every memory are dry runs, each removed as soon as it was looked at. `tests/browser/helper.php` makes and removes its things (`begin`, `memories`, `own`, `forget`, `clean`); `state` answers as before, with more counts.
- What an empty list of Historian Review says is seen by answering one list request as empty in the test's browser.
- Left out of the click-through, because it cannot be shown beside real data: "a real job with no validated rule is refused" (`queue.php` checks that refusal).
- `topical.mjs` turns every page of a list to find its card: "Passing mentions" is now over a hundred pages long.

### The checks work beside whatever the site holds

- Every check in `tests/integration` makes entries (keys beginning `smt-test-`), rules, draft memories (titled "SMT test memory, please ignore") and jobs of its own, removes them, and compares a picture of the site taken at its start and at its end. `tests/integration/fixture.php` holds what they share.
- None needs the resting state and none resets anything.
- A job that files is run only over memories the check made. Filing always names the check's own results, so an approved result of somebody else is never filed by a check.
- A check that makes many dry runs removes them as it goes: the site keeps the reports of the newest five dry runs only.
- They refuse to run anywhere but on an address ending in `.ddev.site`.
- The form check is a sequence: `start`, the sends, `sent`, `pdf`, `finish`. `start` approves and validates only what is not yet, and notes exactly that (option `smt_test_forms_check`; `finish` removes it). `pdf` and `finish` run only while that note is there. `finish` puts back only what `start` changed, and removes the log rows of the test memories with them.
- `tests/integration/reset.php yes` puts the resting state back (Session 0 alone runs it). No check needs it any more.

## The PDF text queue

`scouting_pdf_ocr_tick` is not in `wp cron event list` on the test site. It was not there
before this plugin was first switched on either: the PDF Embedder plugin is listed as
inactive on the test site, although its classes are loaded (PDF text is read through them).
This plugin never reads, schedules or unschedules that event.

## What the plugin left in the test database

Counted on 2026-12-10 after the last test run. Running the checks again adds rule versions
and log rows, and nothing else.

- Its nine tables:
  - `wp_smt_entries`: 24 entries, all candidate and unverified, all of the National Jamborees example;
  - `wp_smt_entry_terms`: 280 names and words;
  - `wp_smt_rules`: 2,958 rule versions of 94 rules. The current version of every rule is a draft and none files by itself. 1,420 older versions are marked validated: they are the history of the checks and of the click-through, which validate every rule, file, undo and return the rules to drafts;
  - `wp_smt_assignment_log`: 4,096 rows in 138 batches: 2,048 added, 2,028 removed, 20 left alone at the undo. Every batch is undone; no link is left;
  - `wp_smt_jobs`, `wp_smt_results`, `wp_smt_documents`, `wp_smt_pdf_text_jobs`, `wp_smt_locks`: no row.
  - No rule, result or word points at an entry that is not there.
- Options: `smt_db_version` (now 3: the ninth table, and the clean-up of what deleted memories left); `sm_subject_children` (kept by WordPress for the taxonomy, empty).
- No `sm_subject` term. No link between a memory and a subject.

### What priority 7 wrote, and what is left of it

Made through the form by the test sends, and removed again with `tests/forms/remove-sent.php`
(which removes only memories Scouting Forms marked as test data and entries whose key begins
`smtest-`):

| When | Memories | Entries | Year terms the sends made |
|---|---|---|---|
| 2026-12-03 to 12-07, F1 to F3 | 6887, 6888, 6889, 6897, 6902, 6903, 6904 | 19628 to 19634 | 1094 (`start_date: 1937`), 1095 (`end_date: 1937`) |
| 2026-12-07 and 12-08, the full runs | 6970, 6971, 6973, 6974, 6980, 6981, 6982, 6983 | 19636 to 19639, 19642 to 19645 | 1116, 1136, 1168, 1179 (`start_date: 1937`), 1117, 1137, 1169, 1180 (`end_date: 1937`) |
| 2026-12-09, the form check, twice | 7145, 7146, 7179, 7181 | 19647, 19648, 19650, 19651 | 1271, 1313 (`start_date: 1937`), 1272, 1314 (`end_date: 1937`) |
| 2026-12-08 and 12-09, the click-through, one send each run | Removed by the test itself at once | Removed by the test itself | Removed by the test itself |

Every one of these memories, entries and terms is gone. The links to subjects were undone
with Rollback first (batches on 6897, 6904, 6970, 6973, 6980 and 6982), and the two example entries and three
rules used for the checks are a candidate and drafts again.

The data fingerprint taken just before the first test send, against the one taken after the
last clean-up, names these differences:

| What differs | Whose |
|---|---|
| Option `smt_db_version` (1, now 2) | This plugin's: the ninth table |
| Option `sm_forms_test_mail_log` | Scouting Forms keeps the last test mails there. Every test send wrote one mail to it (never sent anywhere); the two mails of a full run are the only thing that differs between the fingerprints taken before and after that run. Some mails in the log are from other sessions' sends. Not removed: the option is Scouting Forms' own |
| `posts` (one row more), `terms`, `term_taxonomy`, `term_relationships` | **Not this plugin's.** Post 6905, a `wp_global_styles` post "Custom Styles" made on 2026-12-03 at 09:11 for the theme, with its term 1098 (`wp_theme`) and the link between them |
| `comments` | **Not this plugin's.** Comment 501, a PublishPress notification log made on 2026-12-07 at 19:27 for memory 6969. That memory was made and removed by Session 0's own test send when it checked the mended Core; removing a memory leaves this log line behind |
| Options `acf_site_health`, `members_notifications`, `recovery_keys` | Not this plugin's (Advanced Custom Fields, Members, WordPress) |
| Options `aam_cache`, `cron`, `sm_core_suggest_stamp`, `action_scheduler_lock_async-request-runner`, `ud_ping_wpcloudwp-stateless` | Come and go by themselves; the fingerprint marks them as expected |

That the first two "not this plugin's" lines are the whole difference in those five tables
was shown exactly: `tests/forms/fingerprint-without.php` works out the same numbers as the
fingerprint while leaving out post 6905, term 1098 with its link, and comment 501. The result
is, figure for figure, what the fingerprint held before the first test send (posts 5,486 with
the same check sum; the same check sums for terms, term_taxonomy, term_relationships and
comments). Post meta, user meta, users and the Formidable tables did not differ at all.
- Action Scheduler (its tables and options were on the test site already): finished and cancelled rows for the hook `smt_run_job_step`, none waiting; the cron event `action_scheduler_run_queue`. Action Scheduler's own options `action_scheduler_migration_status` and `action_scheduler_lock_async-request-runner` come and go as Action Scheduler sees fit.
- WordPress's own `active_plugins`, `recently_activated`, `cron` and `rewrite_rules` options changed, as they do when a plugin is switched on or off.

Option rows that differ and are **not** this plugin's: `sma_db_version` (Analysis),
`smd_rewrite_version` (Discovery), `sm_core_suggest_stamp` (Scouting Memories Core),
`acf_site_health` (Advanced Custom Fields), and `recovery_keys`,
`recovery_mode_email_last_sent` and `sm_forms_test_mail_log`: on 2026-12-03 at 13:39 UTC
WordPress caught an error in the plugin Scouting Memories Discovery and wrote its warning
mail, which the test site's mail log kept. No plugin is paused.

## The worked example: National Jamborees

Entered with **Add the National Jamborees example**: one parent entry and 23 editions (1935
to 2026), all candidate and unverified, each with its source, and 94 draft rules. None is
validated.

Facts taken from the source (Wikipedia, "National Scout jamboree (Scouting America)",
revision 1369794980): the years, the first and last day, the place.

Facts **not** from that page, which a historian must check before verifying an entry:

- the number of each jamboree ("Sixth National Jamboree"): counted by hand, skipping the two that were cancelled. The number is no longer one of an entry's names; the rule `<edition>/names` looks for it with a pattern, and the count is written under the entry's Sources;
- Farragut State Park as the second site of 1973;
- the place of 2026;
- the places of 1985 to 2010 and 2017 to 2023 were taken from the page's introduction, not from its table;
- 1935 and 2021 are in the dictionary as editions that were cancelled.

### The rules

| Rule | For | What it looks for |
|---|---|---|
| `national-jamborees/mentions` | The parent | The bare name, for example "National Jamboree" |
| `national-jamborees/near-spelling` | The parent | The bare name with one wrong letter, for example "Natlonal Jamboree". Always to a historian. |
| `<edition>/names` | Each edition | One of its names ("1957 National Jamboree"), or its number ("Fourth National Jamboree", "4th National Jamboree") |
| `<edition>/year-near-jamboree` | Each edition | Its year a few words from the word Jamboree |
| `<edition>/name-and-date` | Each edition | The bare name in a memory whose own dates are that year |
| `<edition>/near-spelling` | Each edition | One of its names with one wrong letter, the year spelled right, for example "1957 National Jamborce". Always to a historian. |

### The full dry run, before and after the rules were tightened

Both read the whole test archive (2,050 memories).

| | Before (job 22) | After (job 42) |
|---|---|---|
| Results | 674 in 246 memories | 646 in 247 memories |
| Mainly about the subject | 11 results, 11 memories | 11 results, 11 memories |
| Partly about the subject | 325 results, 119 memories | 347 results, 122 memories |
| A passing mention | 263 results, 151 memories | 270 results, 153 memories |
| Unclear | 75 results, 31 memories | 18 results, 8 memories |
| Results that name a year that is no known edition | 29 | 13 |
| Results found only by a near spelling | 0 | 7 |

After, by rule: names 452, year near the word 124, mentions 47, name and date 16, near spelling 7.
49 results have a clash of dates.

What was tightened:

1. **"First National Jamboree" and somebody's own first.** The number is found only when it is not somebody's own: "the lodge's first National Jamboree", "its second National Jamboree", "our first", "his third" no longer name an edition. "The BSA's first National Jamboree" still does, and "twenty-first" is not read as "first". Memory #2058 (the lodge's first) no longer gets the 1937 edition.
2. **An exact name against a looser find in the same words.** The exact name wins and is not marked unclear: "the 1981 National Jamboree. In 1985 he…" is about 1981 only (#1735, #2044, #2114 now have clear results). Between two editions, a full name also wins over the bare name inside it: "the 1997 National Jamboree" in a programme dated 2001 is the 1997 edition (#5918, #1518).
3. **Unknown year.** Raised only when the year stands in the same sentence as the name.
4. **PDF reading slips.** The near-spelling rules find "1969 National Jaaboree" (#6822) and "National Jambore" (#1774). They also find the plural "1957 National Jamborees" (#1928), which is a true mention. Every such find goes to a historian.

### Weak spots that remain

1. **Lists of years.** "Jamboree appearances: 1957, 1973, 1977, 1985" and "every National Jamboree from 1993 to 2010" fit several editions through the same word. The 18 unclear results that remain (in 8 memories) are of this kind where they were read, or are two different edition names that share a word ("1937 Jamboree 1950 Jamboree"). A historian decides; the text itself does not.
2. **Unknown year in a list or a table of contents.** PDF text of a list has no full stops, so a year from the next line can still be taken as belonging to the name. The 13 results that remain were not each read.
3. **The same paper held more than once.** The test archive holds one paper as #1735, #2044 and #2114; each copy gets its own results. This is the archive's, not the rules'.
4. **Dates on the test site.** Almost every memory is dated 1900 to 2021 or 2023, so the date checks say little there.

## Not done

These are choices or work left, not checks left open.

- No uninstall routine: removing the plugin's tables is left to a person.
- The guard "a name is held by one entry only" stands where an entry is added (`propose_entry`, and **Add as a candidate** on the page). Adding another name to an entry that exists, or correcting an entry's names, is not compared with the other entries.
- A deprecated entry holds no name, but its key stays taken. On the page the key is made from the name, so a person cannot add an entry with exactly the name of a deprecated entry; another plugin can, by giving a key of its own.
- No real PDF has been read by the PDF queue on the test site (its timer is not scheduled there). F3 was checked with real rows in its tables and its real signal.
- Rule versions and log rows of the checks are kept as the record and grow with every run of `filing.php`, of the form check and of the click-through.
- The test site's mail log (`sm_forms_test_mail_log`, Scouting Forms' own) holds the test mails of the form sends. It was left as it is.
- Not on the online Forms website, and not committed in `sm-forms`: the plugin folder is not seen by git yet.
