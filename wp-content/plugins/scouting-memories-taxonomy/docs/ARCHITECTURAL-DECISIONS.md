# Architectural decisions: Scouting Memories Taxonomy

Each decision says what was chosen and why. The plugin speaks contract 1.3.0. Those marked
**Contract** are written down in the contract or in the master decisions (AD-16 to AD-18);
those marked **Own** are choices the contract leaves to this plugin, listed again at the end.

## 1. Layers

`Domain` holds the subject's own rules and calls no WordPress function, so it is tested
without a website. `Application` holds what the plugin does. `Infrastructure/WordPress` holds
tables, the taxonomy, the queue and REST. `Infrastructure/Integration` is the only place that
names another plugin's class. `Presentation/Admin` draws pages and decides nothing.

## 2. Another plugin is reached only through an adapter, and only when it is there

`PdfTextAdapter`, `PlaceMatcherAdapter` and `PlaceIndexAdapter` each check that the other
plugin's class or table exists and answer "nothing" when it does not. The classifier works
without any of them; it then has no PDF text and no places from text.

## 3. Rights are worked out, not stored

The five `smt_*` rights are answered from the person's role through `user_has_cap`. Nothing
is written to `wp_user_roles`, so switching the plugin off leaves no trace in the roles.

## 4. Action Scheduler is carried in `vendor/` and loaded politely

The plugin loads its own copy only when no other plugin has loaded one. Action Scheduler
itself then runs the newest copy that registered. Its tables, its option
`action_scheduler_migration_status` and its minute cron event `action_scheduler_run_queue`
are Action Scheduler's own; the plugin does not remove them when it is switched off, because
another plugin may be using them.

## 5. One bounded step at a time

A queue step reads at most 25 memories and works at most 20 seconds, then queues the next
step. The numbers can be lowered in Settings, never raised. A step holds a lock in
`wp_smt_locks` so the same job never runs two steps at once.

## 6. Pause is a flag, not a state (**Contract**, AD-18)

A paused job keeps the state it was in and has `paused = 1`; a step that arrives for a paused
job does nothing. Resuming queues the next step.

## 7. A dry run is the default and is kept apart

A dry run reads candidate entries and draft rules too, so a person can see what a rule would
do before anything is approved. Its results are stored with the job, can be read on Processing
Queue, and can never be approved or filed. Only the newest five dry runs keep their results.
A dry run writes nothing in `wp_smt_documents`.

## 8. One result per subject, the strongest rule speaks

When several rules for one subject match, the highest score is kept. The result is stored
once for a job, a memory and a subject, so a step run twice keeps nothing twice.

## 9. Safeguards live in the classifier

A rule can ask for less review, but six reasons always send a result to a historian:
near-spelling match, date conflict, unknown year, draft rule, candidate subject, and the same
words fitting two unrelated subjects.

## 10. Log first, then link

Filing writes the log row (with "was this link already there?") before it adds the link. If
adding fails, the row is withdrawn. Rollback therefore never needs to guess: it removes only
links whose row says "added" and "not there before".

## 11. A batch can be undone once; a link that was already there is left alone (**Contract**, AD-18)

The log has three actions: `added`, `removed` and `kept`. Rollback writes `kept` for a link
that was there before the batch, so a batch made only of such links is still marked undone and
cannot be undone twice.

## 12. Returning an entry to candidate removes its term, and is refused while memories are filed under it

So "candidate" always means "no term", and no link is ever removed as a side effect.
Deprecating keeps the term and the links. Returning fires
`sm_taxonomy_entry_returned_to_candidate( array $entry )`, after the term is gone.

## 13. The dictionary never verifies itself

Code enters entries as candidate and unverified, whatever it was handed. Only a signed-in
person's click marks one verified.

## 14. Evidence positions are counted in characters of the field's text (**Contract** 5.4)

Counted from the start of that field's text (for PDF text: of that page), in characters, not
bytes. Evidence also carries entries of the plugin's own, which the contract allows:
`matched`, `role` (`match`, `supporting`, `unknown`), `kind`, and for PDF text `page` and
`document`.

## 15. The summary counts as text (**Contract**)

A rule's `field` can be `any`, `title`, `subject`, `content` or `ocr`. A find in the summary
counts for `content` and is shown as "Summary".

## 16. Shortcodes are taken out of a memory's text before it is read

Otherwise a file name inside `[pdf-embedder url=…]` would count as a find. Only shortcodes
with attributes and closing shortcode tags are removed, so `[sic]` in a sentence stays.

## 17. `year_between` means "the memory's own years lie inside the rule's years" (**Contract**)

Containment, not overlap: a memory dated 1900 to 2021 says nothing about 1957. With overlap,
every such memory on the test site matched every edition.

## 18. Mode `collection`: the plugin asks through its own filter, and keeps no list (**Contract**, AD-17; the keeping is **Own**)

The plugin never calls Discovery. It fires
`apply_filters( 'sm_taxonomy_collection_post_ids', null, $collection_id )` and Discovery
answers with the memory numbers. A job for a collection stores only the collection's number
and asks again at every step, so a long list is never kept in the job's row and the job always
reads the collection as it is now. When nothing answers (`null`), a job is refused unless the
caller hands over `post_ids`; when the answer stops coming in the middle of a job, the job
stops as failed with the reason, and Retry goes on once Discovery is back. `build_document`
gives each `ocr_pages` entry its `doc_key`.

## 19. The shared menu (**Contract** section 14; who sees a section is **Own**)

Menu slug `scouting-memories`, right `edit_posts`, position 27; the Dashboard prints
`do_action( 'sm_hds_dashboard' )`. The shared pages **Diagnostics**
(`scouting-memories-diagnostics`, right `edit_posts`, prints `do_action( 'sm_hds_diagnostics' )`)
and **Settings** (`scouting-memories-settings`, right `manage_options`, prints
`do_action( 'sm_hds_settings' )`) are each added only when no plugin of the system added them
yet. This plugin has no Diagnostics or Settings page of its own: it prints one section on each
shared page. Its Diagnostics section is printed for a person with the right `smt_review`, its
Settings section for a person with the right `smt_run_queue`. Because the shared Settings page
itself needs `manage_options`, the queue settings can be changed by an administrator only.

## 20. The three working screens are one built file

Rules, Queue and Review are a Vue 3 app (reka-ui, lucide, Tailwind 4, Vite; the same versions
as the Scouting Forms builder). The built `assets/admin/app.js` and `app.css` are committed,
so the website needs no build step. The other pages are plain PHP, because they are tables
and simple forms.

## 21. No SQL statement over 16,000 characters

WP Engine drops longer statements. Lists of numbers are cut into pieces of 500, and no
statement carries a memory's text. Everything kept in one row has a length limit, checked
before it is stored: a name or word 190 characters, an entry's sources and places 6,000, a
rule 9,000, a job's list of memories 7,000 (so a job is handed 1,000 memories at most), a
failure reason 100. A result's evidence is cut to 10,000 by leaving out its last pieces.
A job stops as failed when 50 of its memories could not be read: that many failures have one
cause, and the list of reasons must stay short.

## 22. An exact name holds its words (**Own**)

When an exact name or a pattern of one subject and a looser find (words near each other, or a
near spelling) of an unrelated subject cover the same words, the looser find is dropped before
the scores are worked out. The exact name is then the only result for those words and is not
marked unclear. Two exact names on the same words are still marked unclear, as the contract
asks. Parent and child subjects are related, so they never push each other out.

## 23. "Unknown year" needs the year in the same sentence (**Own**)

A year that is no known edition is reported only when no full stop, question mark,
exclamation mark, semicolon or empty line stands between the year and the name.

## 24. A near-spelling find needs its year spelled right (**Own**)

In a phrase, a word with a digit in it and a word shorter than four letters must be there
letter for letter; only the other words may have a wrong letter. When a phrase has such a
word, only the places where it stands in the text are compared, which also keeps the search
short. So "1957 National Jamborce" is found for 1957, and "1967 National Jamboree" is never
taken for a misspelled 1957. Every near-spelling find goes to a historian.

## 25. Scouting Forms is reached through one filter, and never knows who answers (**Own**, F1)

Scouting Forms got one line: the filter `sm_forms_form_extra_html` where a form is drawn,
just above its button. This plugin answers it; Scouting Forms does not name this plugin. So
with this plugin switched off, a form is drawn and sent exactly as before, and another plugin
could add a box of its own the same way. Which form adds a memory and which field is which is
read from the form's own settings by `MemoryFormAdapter`, the only class that knows Scouting
Forms.

## 26. What a contributor ticked is filed when the memory exists, from what was sent (**Own**, F2)

The ticked subjects travel with the form as plain fields. They are filed on
`wp_after_insert_post` for a new memory, not on a hook of Scouting Forms: that is the moment
the memory has its number, and no second line in Scouting Forms was needed. A code drawn with
the box must come back with them. Only approved subjects are filed; anything else that is
sent is left out. The evidence kept with each choice is what the rules find in what was sent,
so a historian can later see why it was suggested.

## 27. A result with no job is a contributor's choice and counts as a real one (**Own**, F2)

A choice made in the form is kept in `wp_smt_results` with job 0, approved by the
contributor, with the reason `chosen_in_form`, and filed through the same batch, log and
Rollback as every other link. In the review lists and when a later job looks for earlier
decisions, a result with no job counts as a real one, not as a dry run. So a later job does
not suggest the same subject for that memory again, and after a Rollback the choice waits
under Historian Review like any other suggestion.

## 28. The route the box asks is opened by the box's code, not by a right (**Own**, F2)

A contributor has none of this plugin's rights, and a visitor may be allowed to fill in the
form. `POST form-suggestions` therefore needs the code the box was drawn with. It reads only
what is sent with the request, cuts it to 20,000 characters, changes nothing, and answers
only with the names of approved subjects, which are not secret. The box is never in the
form's way: no answer within six seconds, or any error, leaves it hidden.

## 29. "PDF text complete" is counted from the pages; who gave a page up decides whether it counts (master decision AD-19, F3)

The PDF plugin sends `scouting_pdf_document_text_changed` as it saves a page and brings its
own counter `pages_done` up to date only afterwards. At the last page's signal the counter
still says one page is missing, and no further signal follows. So the page count and the
memory are taken from `wp_scouting_pdf_ocr_docs`, and the pages are counted from the page
rows in `wp_scouting_pdf_ocr`, as the PDF queue itself does when it settles a PDF.

A failed page is one of two things, told apart as the PDF queue tells them apart
(`settle()` in its queue class):

- a page the PDF queue itself gave up on counts as finished; otherwise one unreadable page
  would keep a memory from ever being queued;
- a page that failed for a reader (source `reader`) does not count as finished. The PDF
  queue does not close a PDF over it, because it takes that page over once more. The memory
  waits for that.

`PdfReading` carries the two apart (`failed` and `retry`), so the decision in
`CompletedPdfText` can be checked with a stand-in. Both tables are only read.

The signal comes when a page is read, not when a page fails. When the last thing that
happens is the PDF queue giving a page up, the memory is queued at the next signal for one
of its PDFs.

## 30. "Once" is once for a state of the text (**Own**, F3)

`wp_smt_pdf_text_jobs` keeps, for each memory, a fingerprint of its PDFs (key, page count,
pages read) and the job that was started. The same fingerprint starts nothing. A different
one (a page read later, another PDF added and read) starts one more job, because the text is
more complete. The memory is claimed in the table before the job is started, and the claim is
taken back when the job is refused, for example while there is no validated rule. The job is
a real job for one memory, started by nobody (`JobService::enqueue_one_unasked()`); what it
finds waits for a historian.

## 31. The checks work beside whatever the site holds (**Own**)

Every check in `tests/integration` makes entries (keys beginning `smt-test-`), rules, draft
memories and jobs of its own, removes them, and compares a picture of the site taken at its
start with one taken at its end (`tests/integration/fixture.php`). None needs a particular
state and none resets anything, so they run while the test site holds an approved example.
A job that files is run only over memories the check made, and filing always names the
check's own results. They refuse to run on an address that does not end in `.ddev.site`.
The long click-through (`tests/browser/click-through.mjs`) stands on the same footing since
2026-12-13: it clicks with entries, rules and 171 draft memories of its own, looks before
every press that only its own results or batches are concerned (and stops if not), runs jobs
over every memory as dry runs only, and removes each dry run as it goes. What a list of
Historian Review says when it is empty is seen by answering one list request as empty in the
test's browser, because no list is empty on a site with real results and the test must not
decide real results to empty one.

The form check is a sequence. Its part `start` notes what it approved and validated in the
option `smt_test_forms_check`, and `finish` removes the note. The parts `pdf` and `finish`
run only while the note is there, and `finish` puts back only what the note names. So a
`finish` run at any other time cannot return somebody else's subject to a candidate.

## 32. A name is held by one entry only (**Contract** 1.2.0, master decision AD-22)

Adding an entry is refused when its name, or one of its other names, is already the name or
another name of an entry that is not deprecated. Capitals and repeated spaces make no
difference; accents do. The answer is `conflict` and carries `entry_key`, the key of the
entry that holds the name, so a caller can go on with that key. The name is looked at before
the key, because two plugins can make different keys from the same subject ("National
Jamboree" against the dictionary's `national-jamborees`). A key that is already there is
answered with `entry_key` too. A deprecated entry holds no name: after a merge its names
belong to the entry that stays. Its key stays taken, as every key does, so a new entry needs
a key of its own; the page makes the key from the name, so there the exact name of a
deprecated entry is refused by its key.

The guard sits in `DictionaryService::propose()`, the one way an entry is added, so
`propose_entry` and the page **Historical Dictionaries** get the same refusal. Adding
another name to an entry that exists is not compared with the other entries.

## 33. A candidate that is merged away takes its rules and results with it (**Own**)

A merge removes a candidate duplicate from the dictionary. Every version of its rules and
every result for it are removed with it: nothing may point at an entry that is gone. An
approved duplicate is never removed. It stays as a deprecated entry without a subject term
(the term is removed, and the merge is refused while a memory is filed under it), its rules
get a retired version and are kept as the record, and only its undecided results are removed.

## 34. Several at once is the single action, repeated (**Own**)

**Approve the ticked** (dictionary) and **Validate the … ticked** (rules) exist so a person
does not press one button 24 or 94 times. Each is a plain loop over the single action
(`DictionaryService::approve_many` calls `approve`, `RuleService::validate_many` calls
`validate`): the same right, the same refusals, the same action fired for each one, in the
same order a person would press them. A wider entry is approved before the entries under it.
At most 100 at a time, so one press stays a bounded piece of work. What could not be done is
named with its reason, and the rest is done. Nothing new is stored and no new right exists.

## 35. The Processing Queue page keeps its job moving (**Own**)

A job's steps are queued on Action Scheduler, which a website runs as people use it. On a
quiet website, and on the test site, a person who only clicks could start a job and see it
stand still. So while **Processing Queue** is open it asks for the next step itself, one
after another (`POST jobs/<number>/step`, `JobService::step_now`, right `smt_run_queue`).
It is the very step the background queue runs, under the same lock: if the background queue
has the step, the page's request does nothing. Because two workers now often ask at the same
moment, a step reads the job again once it holds the lock: the place to go on from is the
one the other worker left, never the one seen before the lock. A paused, finished or cancelled job is left
alone. With the page closed the job goes on in the background as before. Measured on the
test site: 2,050 memories in 44 to 46 seconds with the page open, and about a minute in the
background with the page closed. The page says both in plain words, and says that a website
nobody visits waits for the next visit.

## 36. A page's message is the plugin's own element (**Own**)

The Forms website has the PublishPress Capabilities plugin, which takes every WordPress
notice off the page a moment after it loads and keeps it in a panel in the top bar. A
"saved" or "refused" line printed as a notice would never be read. The plain pages print
`<div class="smt-note">` (`role="status"`, or `role="alert"` for a refusal), styled in
`assets/pages.css`; the built screens show their own line. The click-through reads every
message as the page stands a second after loading.

## 37. A number that is no memory is said, not passed over (**Own**)

When a person hands a job its memory numbers (**Chosen memories**, or the numbers typed for a
collection) and one of them is not a memory that can be read, the job counts it under "could
not be read" with the reason `There is no memory with this number that can be read.` A job
that reads every memory passes over a memory that was deleted while it ran, as before.

## 38. A fourteenth kind, "Other subjects" (master decision AD-24)

A dictionary entry's kind (`domain`) is one of a fixed list, so that a typing mistake never
makes a new kind. Everyday subjects fit none of the thirteen and were all refused. The list
gains `general`, shown as **Other subjects**, last in `config/taxonomy-configuration.php`. An
empty kind stays refused: whoever proposes an entry says what it is, or says "other" on
purpose. The refusal names the field as the screen does (**Kind**).

## 39. Filing is offered wherever the person is on Historian Review (**Own**)

The page opens on **Suggested**. A button that exists only on another queue is a button a
person following written steps does not find. So the filing button is drawn on every queue
for a person who may file, names how many approved results wait, and is greyed with the
reason under it when none waits. A queue with nothing left in it says what happens next when
approved results wait: which button files them, or, to a historian, who files them.
Filing itself is unchanged: the same question first, 100 at a press, one batch each.

## 40. A name is found in its plural and singular (contract 1.3.0)

The last word of a name is also looked for in its simple plural or singular (`WordForms`):
"Conclave" finds "Conclaves", "Jamborees" finds "Jamboree". The find says so
(`inflected`), and the card shows "plural or singular of a name". A form that is itself a
name of another entry belongs to that entry. Ruling-out words are widened the same way.

## 41. A find in the text only is weighed, and always waits for a historian (contract 1.3.0)

A subject found neither in the title nor in the Subject field is counted over every find:
how many times, and on how many of the PDF pages read. Often (5 finds or more, and at least
one for every 4 PDF pages) adds 10; widely spread (3 pages or more, and at least one page in
5) adds 10. The numbers are in `config/taxonomy-configuration.php` (`text_weight`). The
score is held under the rule's "mainly about" mark. The result carries the reason
`text_only`, which sends it to review whatever the rule says, and the counts are stored
with it and shown. The density condition is there because five mentions in a book of two
hundred pages are not "often".

## 42. The usual rules (**Own**)

`UsualRules` writes, for an entry with no rule, the draft `<key>/names` (a name anywhere)
and, when a name is long enough for one wrong letter to mean something (8 letters, or more
than one word), the draft `<key>/near-spelling`. Nothing is validated: a person looks at a
rule before it may file.

## 43. A circle of parents is refused (contract 1.3.0)

Moving an entry under an entry that sits under it, at any depth, answers `conflict` with a
sentence naming both. Nothing is changed.

## 44. Near spellings in one pass (**Own**)

All the names that may be found with a wrong letter are indexed once for a run
(`NearWordIndex`), and a memory's words are walked once, whatever the number of rules. With
84 subjects and 214 rules, the 2,050 memories are read in about a minute.

## 45. Eighteen kinds (contract 1.3.0)

`council-history`, `camp-life`, `units` and `local-events` join the list. A kind is a label
only: no rule and no score depends on it.

## 46. A find in the text only is approved one at a time (**Own**, 2026-12-13)

A long document that names a subject many times is not thereby about it: the minutes of a lodge name conclaves on every page and are not about a conclave. So a result with the reason `text_only` is never approved as one of many ticked (`ReviewService::approve_batch` refuses it and says why); a person who has read it presses **Approve** on its own card. A result that a historian corrected is theirs, and is approved either way. Counting finds and pages still decides between "partly about" and "a passing mention", and never decides the filing.

## 47. A memory that is gone leaves nothing behind (**Own**, 2026-12-13)

On `deleted_post` the plugin removes that memory's rows from its own tables (`results`, `documents`, `assignment_log`, `pdf_text_jobs`); WordPress removes the links itself. Every list and count of results joins the memories, so a result whose memory is not there is neither shown nor counted, even if a tool deleted the memory without telling anybody. Tables version 3 removes once what earlier deletions left.

## 48. One and many (**Own**, 2026-12-13)

Every sentence with a number is written twice, for one and for many, and chosen with `_n()` through `Presentation\Plural::of()`; the screens built with Vue use `count()` in `admin/src/labels.ts`.

## For the master architect

Choices the contract leaves to this plugin. Nothing here is a question that stops work.

| # | Choice | What the plugin does |
|---|---|---|
| 18 | A collection job and a long list | Stores only the collection's number; asks the filter at every step; fails with a reason when the answer stops |
| 19 | Who sees this plugin's section on the shared pages | Diagnostics: right `smt_review`. Settings: right `smt_run_queue`, and the page itself needs `manage_options`, so in practice an administrator |
| 22 | Exact name against a looser find on the same words | The exact name wins; the looser find is dropped |
| 23 | When a year counts as "unknown year" | Only inside the same sentence as the name |
| 26 | When a contributor's ticked subjects are filed | When WordPress has made the new memory, from what was sent with the form; approved subjects only |
| 27 | A contributor's choice in the review lists | Kept as a result with no job; counts as a real result |
| 28 | Who may ask for suggestions | Whoever holds the code the box was drawn with; the answer holds names of approved subjects only |
| 29 | When PDF text is complete (AD-19) | Every PDF of the memory has all its pages read or given up on by the PDF queue itself, counted from the page rows; a page that failed for a reader is not finished |
| 32 | A name the dictionary already holds (AD-22) | Nothing is added; `conflict` with the key of the entry that holds it. Looked at before the key. A deprecated entry holds nothing |
| 33 | The rules of a candidate that is merged away | Removed with it, and so are the results for it. An approved duplicate keeps its rules, retired |
| 30 | What "once" means | Once for each state of the memory's PDF text |
| 34 | Several entries or rules with one press | The single action, repeated: same right, same refusals, same action fired; 100 at most |
| 35 | A job on a website nobody visits | The Processing Queue page asks for the next step itself while it is open (`step_now`), under the same lock as the background queue |
| 37 | A handed-over number that is no memory | Counted as "could not be read", with the reason |
| 41 | A word found many times | In the title or the Subject field: no bonus. In the text only: weighed by how often and on how many pages, never "mainly about", always to a historian |
