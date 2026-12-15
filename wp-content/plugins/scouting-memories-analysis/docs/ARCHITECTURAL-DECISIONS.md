# Scouting Memories Analysis: decisions

The decisions for the whole system are in
`E:\WEB\docs\historical-discovery-system\10-ARCHITECTURAL-DECISIONS.md`. These are this
plugin's own. Each says what was decided and why.

## A-01 A scan is a row that moves through stages, one transaction per step

A scan is one row in `wp_sma_runs` with a stage and a place marker. One step does a bounded
piece of one stage (25 memories or 20 seconds) inside one database transaction, and the
place marker is saved in the same transaction.

Why: a step is written whole or not at all, so a scan that is stopped, or whose step dies,
goes on to exactly the same numbers. The tables are InnoDB for this reason.

## A-02 No scheduler

The dashboard page (a small script) or `wp sm-analysis scan` asks for the next step. Nothing
runs by itself.

Why: the shared contract says so (section 11), the live host limits background work, and a
scan is something a person starts on purpose. Closing the page only pauses the scan.

## A-03 Only one step of a scan at a time

A step first takes the scan (`lock_until`, set in one UPDATE that succeeds only when nobody
holds it). A second step is refused with the code `busy`. The hold ends by itself after the
step's time limit plus one minute.

Why: two browser tabs, or a browser and the command line, must not count the same memories
twice. A hold that ends by itself means a step that died cannot block the scan for ever.

## A-04 Totals are worked out at the end, not added up along the way

While memories are read, the scan only stores rows: "this memory is about this phrase,
this many times, in these fields". The totals of every phrase are set from those rows in
their own stage.

Why: setting a total twice gives the same total; adding to it twice does not. It also makes
the totals independent of the order in which memories were read.

## A-05 PDF text: "about" and "passing mention"

The PDF text is 200 times larger than everything people typed (51 MB against 247 KB on the
test site). Storing every phrase of every PDF page against its memory would be tens of
millions of rows.

So: a phrase from a title, the Subject field, an excerpt or a description always counts
for its memory. In PDF text a phrase is listed against a memory only when the PDF repeats it
at least three times (at most 1,000 phrases for one memory, the most repeated). A phrase
that people typed somewhere in the archive (or that is an approved subject) and that a PDF
holds once or twice is a passing mention: three counters on the phrase rise, and no row is
stored.

Why: it keeps the tables small, and it is the rule the roadmap asks for: a title or Subject
match weighs more than a passing mention. A newsletter that names a jamboree once is not
about the jamboree. The typed fields are always read before any PDF, so "people typed it
somewhere" is known for the whole archive before the first PDF is read.

## A-06 The same formula in PHP and in SQL

The weight (TF-IDF) is defined in `Domain\Text\TfIdf` and worked out for all phrases in one
SQL statement per slice in `TermStore::count_range`. The unit test holds the formula to
known numbers.

Why: working it out in PHP would mean loading every row. Both places name the other.

## A-07 Rights are worked out from the role, never stored

`sma_view_reports`, `sma_run_scans` and `sma_decide_recommendations` are given by the filter
`user_has_cap` from the roles named in `config/analysis-configuration.php`.

Why: the shared contract says so (section 3). Nothing is written to `wp_user_roles`, so
switching the plugin off leaves no trace and the data fingerprint stays the same.

## A-08 The other plugins are reached by hook name only

Scouting Forms' index, Taxonomy's vocabulary and Discovery's collections are each behind one
class in `src/Infrastructure/Integration/`. Taxonomy and Discovery are reached with
`apply_filters( 'sm_taxonomy_api', null )` and `apply_filters( 'sm_discovery_api', null )`;
their classes are never named. Each integration checks the contract version first and is
left off, with a line on **Settings and checks**, when it does not fit.

Why: any of them may be off. The scan must still finish.

## A-09 The page is drawn on the server; one small script

The page **Archive Analysis** is plain PHP with the dashboard's own styles. One script
without any library (`assets/admin/scan.js`) asks for the next step and moves the progress
bar. No Vue, no jQuery, no build step.

Why: the page is tables and links; a framework would add a build and nothing a person would
notice. The Card Discovery Laboratory is in Vue 3 because it is interactive (decision
A-19); this page is not.

## A-10 Reports are one small class each

Every report implements `Application\Report\Report`: its name, its columns, its drop-down
choices and one method that returns a page of rows. The screen, the CSV file and the command
line all show the same rows.

Why: one job per class, and a new report is one new file plus one line in `ReportCatalog`.

## A-11 Candidates are suggestions with their reasons

Every candidate stores each part of its score with a plain sentence, and where it would
belong. A single general word is never a candidate (`config/general-words.php`).

Why: a historian must be able to see why something is suggested and to disagree. The list of
general words is a plain file because "annual" or "white" cannot be told from a subject by
counting.

## A-12 "none" is no value; a state is its two letters

The forms store the word `none` when a person chose no council, camp or lodge, and there are
terms named `none`. A setting or term with that name counts as not filed. A State is stored
as its two letters on some memories and as the number of its record in the index on others
(New York is `NY` and `336`); both are read as the letters before settings and terms are
compared.

Why: otherwise the report "Terms and settings that disagree" lists hundreds of memories
that do not really disagree.

## A-13 Columns added to the tables of document 04

Document 04 lists the tables. These columns were added, all in this plugin's own tables:

| Table | Column | For |
|---|---|---|
| `sma_runs` | `stage`, `stage_cursor`, `lock_until`, `updated_at` | stages, the place marker inside a stage, one step at a time |
| `sma_documents` | `coverage`, `disagreements` | the reports on filing, without reading each memory again |
| `sma_terms` | `typed`, `passing_documents`, `public_passing_documents`, `passing_frequency` | decision A-05 |
| `sma_subject_values` | `public_documents` | public counts in the tidy-up report |
| `sma_terms` | `known_as` | decision A-21 |
| `sma_recommendations` | `subject_key`, `details`, `placement` | finding a candidate's recommendations; the score's reasons; filtering the Laboratory's list by where a candidate would go |

Two tables were added to the seven of document 04: `sma_decisions` and `sma_everyday_words`
(decisions A-15 and A-16). `sma_recommendations` and `sma_decisions` each have the column
`sent_note` beside `sent_ref` (decisions A-30 and A-32). The schema version, option
`sma_db_version`, is `3`.

## A-14 "Found together" and "belongs with" look at what people typed, not at PDF text

Two phrases are "found together" when people typed both in the same memory (title, Subject
field, excerpt or description). A candidate "belongs with" a stronger one when most of the
memories that name it in the title or Subject field also name the stronger one there.

Why: a long newsletter repeats hundreds of phrases, so with PDF text every phrase is found
with every other. The first full scan said "Jamboree" belongs with "meeting" and is found
with "annual" and "membership". Judged on what people typed, it is a main card, found with
"fisher collection" and "jubilee".

## A-15 What a person decided is kept apart from the scans

A decision is written twice: on the recommendation of the newest finished scan (`status`,
`decided_by`, `decided_at`, `sent_ref`) and in the table `sma_decisions`, one row for each
kind of recommendation and candidate key. The recommend stage of every scan reads that
table and marks its new recommendations the same way.

Why: every scan makes its recommendations afresh and old scans are removed. Without a table
of its own a historian's "rejected" would be gone after the next scan and the same
candidate would come up again.

## A-16 Everyday words are data, not only a file

A word a historian sets aside in the Laboratory as "an everyday word, not a subject" is a
row in `sma_everyday_words`. The candidate builder leaves it out from the next scan on, and
the vocabulary stage marks it in the reports. `config/general-words.php` stays as the list
the plugin starts with. Plural and singular count as one word (`Domain\Text\PluralFolder`).

Why: "Meeting", "Wood" and "Book" ranked among the strongest candidates. Counting cannot
tell them from subjects; a historian can, and must not need a programmer to say so. Nothing
is removed when a word is set aside, and it can be put back.

## A-17 Approving sends at once, in a fixed order

Approving a subject or a term calls `propose_entry` on `sm_taxonomy_api` in the same
request; approving a rule calls `propose_rule`. When it worked the recommendation is `sent`
and holds what it became (`entry:<key>` or `rule:<key>`). When it cannot be sent it stays
`approved`, the answer says why in plain words, and the button **Send to the historical
dictionary** tries again. The order is fixed: a wider subject before the subjects inside
it, a subject before its rule. An entry that is in the dictionary already is not sent
again; the recommendation is marked `sent` with "already there".

Why: one click for the usual case, and a person never has to remember a second step. The
Taxonomy plugin checks the person's rights itself and makes only a candidate entry or a
draft rule, so approving here approves nothing there.

A discovery card is different: approving it only marks it. Its draft collection is made
when the person presses **Create draft discovery collection**, and that button is there
only when `sm_discovery_api` answers and offers `create_draft_collection`.

Why: a collection is something visitors may see one day; making one is a step of its own.

## A-18 One class reaches another plugin's API

`Infrastructure\Integration\ContractApi` asks for an API by its hook name, checks the
major contract version, checks that the method is offered, and turns every failure
(plugin off, wrong version, method missing, an exception, an answer in the wrong shape)
into the answer shape of contract 5.7. `TaxonomyVocabulary`, `TaxonomyProposals`,
`DiscoveryCollections` and `DiscoveryDrafts` each do one thing through it.

Why: decision A-08 said the other plugins are reached by hook only. With four classes
doing that, the checks belong in one place, and the Laboratory can always say in a
sentence why something is not offered.

## A-19 The Laboratory is a Vue 3 page; its styles cannot leak

The page **Card Discovery Laboratory** is a Vue 3 application (source in `admin/`, built by
Vite into `assets/admin/laboratory.js` and `laboratory.css`), with Reka UI for the tabs
and Lucide for the icons, at the versions of document 06. It talks to the server only
through the REST addresses of this plugin. Tailwind is used for utilities only: its
page-wide reset is not loaded, its utilities are marked `important`, only `admin/src` is
read for class names, and the page's own classes are all under `.sma-lab`. Buttons use the
dashboard's own `button` classes.

Why: the page sits inside the WordPress dashboard. Tailwind's reset would restyle the
whole dashboard, and the dashboard's rules for `p`, `a` and `h2` would otherwise win over
a utility. The built files are kept in the plugin so that the site needs no Node.

## A-20 The Laboratory shows what the server worked out

`Application\Laboratory\LaboratoryView` builds everything the page shows: the list, one
candidate with its suggestions, its memories, the preview of the card and what can be done
with each suggestion. The Vue page works nothing out; it never decides whether a button is
allowed. Every write is checked again on the server (right, state, order).

Why: domain rules stay in PHP, apart from templates, and the same rules hold for the page,
the REST addresses and the tests.

## A-21 "Already known" is marked on the phrase

The vocabulary stage writes on each phrase why it is not new: `matched_entry_key` when it
is a name of an approved subject, otherwise `known_as` = `index` (a name of a term, of a
record in the lodge, camp and council index, or of a category) or `general` (an everyday
word). The report **Unknown terminology** lists the phrases with neither mark that people
typed in at least two titles or Subject fields (`unknown_min_typed` in
`config/analysis-configuration.php`).

Why: the mark is worked out once per scan, so the report is a plain query, and the other
phrase reports can show the same column.

## A-22 The shared menu is added late, and only what is missing

On `admin_menu` this plugin adds the top-level menu **Scouting Memories** only when no
other plugin has. At priority 99 it adds **Diagnostics** and **Settings** only when they
are not in the menu yet. Its own settings and checks hook into `sm_hds_settings` and
`sm_hds_diagnostics` (contract section 14), and stay on its own tab **Settings and
checks** as well.

Why: any of the three plugins may be the only one switched on, and they load in no fixed
order.

## A-23 The decided action fires on a change only

`sm_analysis_recommendation_decided` fires when a recommendation becomes `approved` or
`rejected`, once. Approving an approved recommendation again, taking a decision back, and
a scan that carries a remembered decision onto its new recommendations do not fire it.

Why: a listener must be able to act on it without checking for repeats.

## A-24 The page is tried against a made-up server

`admin/dev/` holds a second entry that runs the same Vue page against a made-up server in
the browser (`npm run look`). No WordPress, no sign-in, no data.

Why: the made-up server shows states the test site does not have at any given moment (a
candidate an approved subject covers, a draft made without its subject, Discovery switched
off, a person who may only read), without a sign-in and without data. The REST answers
themselves are tested in `tests/laboratory.php`, and the page in the real dashboard is
clicked by `tests/clicks.mjs` (decision A-35).

## A-25 A stage that works in slices stops at half the time

The stages that do their work as slices of SQL (vocabulary, count, prune, together,
cleanup) start no new slice once half of the step's seconds are gone. The counting query
names its join order (`STRAIGHT_JOIN`).

Why: how long the next slice takes is not known before it runs, and a step may not take
longer than 20 seconds. With three kept scans the database chose to walk every scan's
phrases for each slice, and one step of a full scan took 20 seconds; with the join order
named the whole count stage takes 4.

## A-26 "Much the same as something that exists" is one measure

A candidate is a duplicate of an existing term or of a published collection when at least
60% of all the memories in either set are in both (`Domain\Recommendation\Overlap`). The
size of a collection is the number of public memories of the scan that hold its terms.

Why: the first rule for collections asked only whether the collection holds most of the
candidate's memories. With the Discovery plugin on, the collection "Order of the Arrow"
(any lodge) and a collection of one category hold most memories of almost any subject, and
328 of 400 candidates were called duplicates and lost their subject and rule
recommendations. With one measure for terms and collections, 12 are.

## A-27 "There already" from Discovery counts as sent

When `create_draft_collection` refuses with the code `conflict` and its answer carries a
`collection_id` above 0, the card is marked `sent` with `collection:<that number>`, the
answer to the page is `ok` with `already_there` and the collection's `edit_url`, and
nothing is made. Any other refusal, and a `conflict` without a number, is passed on as it
is and the card stays `approved`.

Why: the Discovery plugin makes one collection per card and says so with `conflict` when
it is asked a second time. For the person the work is done: the collection exists and the
line should lead to it. This is the same rule as for a subject that is in the dictionary
already (decision A-17). A `conflict` without a number tells nothing to remember, so it
stays a refusal with the Discovery plugin's own words.

## A-28 This plugin's messages are its own boxes, inside its pages

`Presentation\Admin\Message` prints every message of the dashboard pages (information,
done, warning, error) as `<div class="sma-message sma-message-…">` with `role="status"`
or `role="alert"`, styled in `assets/admin/analysis.css`. No page of this plugin prints
the WordPress class `notice`. The shared **Settings** and **Diagnostics** pages load the
same style sheet when this plugin's sections are drawn there.

Why: on this site another plugin (PublishPress Capabilities) takes everything with the
class `notice` out of the page and into a panel in the toolbar. "Saved." after pressing
**Save**, or the warning that the newest scan has no such candidate, would not be seen
where the person is looking. That panel takes an element with the class `notice`,
`notice-success`, `notice-error`, `notice-warning`, `notice-info`, `updated` or `error`,
or the id `message`; no element of this plugin has one of these. `tests/clicks.mjs` looks
for each kind of this plugin's boxes in the page a good second after it loaded: "Saved.",
"Not saved. ...", the warning that a scan has not finished, the answers on the pages of a
phrase and of a candidate, and the Laboratory's message after a press.

## A-29 The hand-off tests remove what they made; one test file reaches into the dictionary

`tests/discovery-handoff.php` and `tests/taxonomy-handoff.php` make real test data through
the other two plugins' APIs: a draft collection "SMA test: Jamboree", a candidate entry
`sma-test-jamboree` and its draft rule. At its end each removes what it made, through
`tests/leftovers.php`, and checks that nothing of it is left and that everything else in
the dictionary is still there. The collection is removed the way WordPress removes any
post. The entry, its names and words and its rule versions are removed from the Taxonomy
plugin's tables directly.

Why: the contract has no method to take a proposal or a draft back, and the Taxonomy
plugin has no page or address that removes a candidate entry or a rule. Test data left in
a shared test database is in the other sessions' way. Reaching into another plugin's
tables is against decision A-08, so it is kept to one test file, which does nothing but
this, works only on an address ending in `.ddev.site`, and removes the entry only while
it is a candidate that nothing else uses. Nothing under `src/` names another plugin's
table. When the contract gets a method for this, the file uses it instead.

## A-30 The dictionary's key wins, and the dictionary is asked first

Before a subject is proposed, and before its wider subject is asked for,
`Application\Recommendation\DictionaryLookup` reads the dictionary's approved and candidate
entries through `vocabulary` (pages of 100, at most 50 pages of each state) and
`Domain\Recommendation\NameHolder` says whether one of them holds the subject's name or
one of its other names: as its own name or one of its other names, without regard to
capitals, deprecated entries left out. That is the rule of contract 6.1. When
`propose_entry` itself refuses with the code `conflict` and its answer carries an
`entry_key` (contract 6.1, version 1.2.0), that means the same thing. Either way the
dictionary already holds the name, in the entry with that key. The subject is marked
`sent` with `entry:<that key>` and the note `held`, the answer to the page is `ok` with
`already_there` and `held_under`, and nothing is added. From then on that key is the candidate's key in the dictionary
(`RecommendationSender::entry_key_of()`): its rule is sent with it as `entry_key`, and a
narrower subject with it as `parent_entry_key`. The rule's own key is written anew so that
it begins with that key (`ProposalFactory::rule_key()`). The note makes the Laboratory say
"The historical dictionary already holds this name, in the entry "Name" (key ...)" instead
of "In the historical dictionary as the candidate entry". A `conflict` without a key is
passed on as it is and the subject stays `approved`.

Why: in the whole-system test of 2026-12-07, approving "National Jamboree" (key
`national-jamboree`) added a second candidate entry although the dictionary's entry
`national-jamborees` has that as another name, and a historian had to merge the two. With
contract 1.2.0 the Taxonomy plugin adds nothing in that case and names the entry that
holds the name. That entry is the subject the person means. Were the answer treated as a
refusal, the line could never be sent, and its rule and its narrower subjects would wait
for it for ever. This is the same rule as "the key the dictionary answers with is the key
used afterwards" (decision A-17) and as "there already" from Discovery (decision A-27).
The Taxonomy plugin refuses a rule whose key does not begin with its subject's key, so
the rule key has to follow. A `conflict` without a key names no entry to go on with;
guessing one would put rules under the wrong subject.

Why the dictionary is asked first: in the rerun of 2026-12-08 a historian approved the
narrower subject "National Jamboree", was told to approve the wider subject "Jamboree"
first, did so (a new candidate entry in the dictionary), and only then learned that the
dictionary held "National Jamboree" all along. The wider candidate was added for nothing.
The Taxonomy plugin does answer the name conflict before it looks at the parent, but the
contract does not promise that order, and proposing just to find out would need the wider
subject's key. The contract also does not say what `search` of `vocabulary` matches (the
Taxonomy plugin searches names and keys, not other names), so every entry is read and
compared here. `propose_entry`'s own `conflict` answer stays handled for a name that is
taken between the look and the sending.

## A-31 A candidate an approved subject covers names that subject

The candidate builder looks up, for each candidate, the approved subject whose name,
other name, known misreading or plural was marked on the candidate's phrase or on a plural
folded into it (decision A-21). When there is one (contract 5.6, version 1.2.0):

- the subject proposal carries the approved subject's `entry_key`, name and parent, and
  the rule proposal its `entry_key`, with a rule key that begins with it;
- the card's `source.terms` holds the approved subject's own slug in `sm_subject`;
- the card is a `taxonomy_term_directory` when approved subjects sit under that subject in
  the dictionary, and a `taxonomy_collection` when none does;
- the approved subject's own term is not counted as "an existing term that holds almost
  the same memories", so the candidate is not called a duplicate of itself;
- the details keep `approved_subject`, `approved_subject_name` and
  `approved_subject_has_narrower`, and the Laboratory's three lines name the subject.

The stored rows keep the candidate's own key as `subject_key`, so a decision made before
the subject was approved still belongs to the same candidate. The dictionary is read
through `vocabulary` in pages of 100, at most 50 pages, once per scan.

Why: in the whole-system test of 2026-12-07 the scan knew the phrase "national jamboree"
as the approved subject `national-jamborees`, yet its card still named the slug
`national-jamboree`, which no term has. The Discovery plugin made the draft with no
subject. And the card of a subject that has subjects under it (the Jamboree years) was
recommended as a plain list of memories, not as a list of those subjects. A card must be
fed by the term memories are really filed under. Approving the subject line of such a
candidate adds nothing to the dictionary; it is marked `sent` with the approved subject's
key (decision A-17), and the line says so before the person presses anything.

## A-32 What Discovery left out of a draft is kept and shown

When `create_draft_collection` answers with `skipped_terms` (contract 6.2, version 1.2.0),
the card is marked `sent` as usual and the left-out subjects are kept beside the decision
in `sent_note`, as `taxonomy:slug` pairs (`Domain\Recommendation\LeftOutTerms`; at most
191 characters, cut at a whole pair). The answer to the page carries `skipped_terms`, and
the line shows **Still to do:** with the subject that was left out and what to do: open
the draft collection and pick a subject there. Every later scan copies the note onto its
new recommendation with the decision, so the line keeps saying it.

Why: a draft made without its only subject lists nothing, and "Sent on" alone tells the
person the work is done. The note is kept because the answer of the Discovery plugin is
seen once, and the person may come back to the line days later, after another scan. It is
not taken away by this plugin when a subject is picked in the draft: the contract has no
way to ask, and the Discovery plugin shows the draft's own state.

## A-33 "With the ticked" is bounded: 25 candidates, 20 seconds, and no draft collections

`Application\Recommendation\TickedDecisions` does one thing to every ticked candidate of
the page that is shown: **Approve all**, **Reject all**, **Take decisions back** or **Set
aside as everyday words**; on the tab **Everyday words**, **Put the ticked back**. One
press takes at most 25 candidates (one page of the list) and works at most 20 seconds; the
answer names the candidates it did not reach, they stay ticked, and the page says to press
again. Every single step goes through `DecisionService`, with the rights and the rules of
the single buttons: a wider subject before a narrower one, a subject before its rule, what
was sent on stays as it is. **Approve all** asks first, because what is sent cannot be
taken back here. No button for the ticked makes a draft collection.

Why: deciding 400 candidates one line at a time is 1,200 presses. A press that could run
for minutes would be a second kind of long job beside the scan; 25 and 20 seconds are the
limits of one step of a scan, so nothing in this plugin runs longer than that. A draft
collection has to be finished by hand in the Discovery plugin (a subject picked, the text
written), so making 25 of them with one press would leave 25 unfinished drafts.

## A-34 A candidate's memories are those of all its spellings

A candidate counts a plural and its singular as one. The tab **Its memories** and the
sample on the candidate's page read the memories of every phrase of the candidate
(`TermQueries::memories_of_any`, 20 phrases at most), each memory once: its times are
added, and it is "named in the title" when any spelling is. The number on the tab is the
number the score was worked out from (memories that name it plus memories that repeat it).

Why: the number on the tab and the list under it must be the memories the score counted.
With the main spelling only, the list would be shorter than the number above it.
`tests/site.php` compares the two numbers for 60 candidates.

## A-35 The screens are clicked by a test, and the test that never sends cannot send

`tests/clicks.mjs` signs in as the test users through the system's helper
(`E:\WEB\docs\historical-discovery-system\tests\browser\signed-in.mjs`; no password) and
clicks every screen in Edge: rights, a quick and a full scan from the Scan tab to their
end, stop, go on, cancel, every report with every choice, search, page button, CSV file
and link, the two detail pages, the settings and checks, and the Card Discovery
Laboratory. It takes a picture of every screen at 1440 and at 1024 wide and fails when a
page is wider than its window. In the Laboratory it presses **Approve** on a card line
only; any request that would send (a send button, **Approve all** for the ticked) is
stopped inside the browser before it leaves, and the test fails if one was tried. The
sending is clicked by a second file, `tests/clicks-send.mjs`, which does nothing but read
unless it is started with `--send`. Both use `tests/clicks-tools.mjs`.

Why: a page whose REST answers are right can still be broken where a person presses, and
the dictionary is shared with the other sessions, so a click-through that is run often
must not be able to write into it. When the helper's way of loading a page makes the web
server drop the connection for a file of WordPress or of another plugin, the page is
loaded again and looked at again; a file or an address of this plugin is never excused.

## A-36 The sending click-through removes what it made

`tests/clicks-send.mjs --send` makes real candidate entries, draft rules and one draft
collection through the Laboratory's buttons. At its end it removes them
(`tests/leftovers.php clicks`), takes its decisions back and checks that the Laboratory's
counts are those from before; `--keep` leaves everything. An entry is removed only on the
test site, while it is a candidate that a test user made after the run began, that no
result names, that nothing sits inside, and whose rules are all drafts a test user made in
that time; a collection only while it is a draft a test user made in that time.

Why: the same as decision A-29, which this widens: the contract has no method to take a
proposal back, and what a test leaves in the shared dictionary is in the other sessions'
way. The conditions make sure the run can remove only what it made itself.

## A-37 A term is shown under the name a person knows

Where a page names an existing term (**Its memories are also filed under**, **Existing
terms that hold some of the same memories**), the kind is the label of
`Config::taxonomy_labels()` and the name comes from the index
(`ScoutingFormsIndex::term_label`) for a state, council, camp or lodge. Both pages read the
same list, `overlap_terms` of `CandidateDetail`.

Why: the site stores some terms under a record number or a key (`336` for New York,
`camp_russell_385`). Shown as stored, New York would read "State: 336".

## A-38 A script or style sheet is asked for under its version and its file time

The address of each of this plugin's scripts and style sheets ends in the plugin's version
and the time the file was last written.

Why: a browser that has the old file would otherwise keep using it after the plugin is
updated without a new version number, and the page would press addresses that changed.

## A-39 Why a setting was refused travels in the address

When **Save** is pressed with a number that does not fit, nothing is saved, and the page
is opened again with the name of the box and what was typed in its address. The page
writes the message from them: "Not saved. "Memories read in one step" must be a whole
number from 1 to 25. You typed "26". The numbers below are the ones in use."

Why: pulling a number silently to the nearest allowed one and saying "Saved." would tell
the person something that is not so. The message cannot be kept in the page itself,
because the answer to a sent form is a redirect; and nothing of it needs to be stored.

## A-40 Every press on the Scan tab is answered at once

Pressing a button on the Scan tab changes the line above the buttons at once ("Starting
the scan...", "Going on with the scan...", "Stopping after the step that is running
now...", "Cancelling the scan...") and greys every button that may not be pressed
meanwhile, before the server has answered. When the server refuses, the line that stood
there before is put back and the reason is shown.

Why: the server needs up to a few seconds to answer the first step. Without an answer at
once the page looks as if nothing happened, and a second press could start a second scan
over the first.

## A-41 Every subject sent names a kind; one that fits no hint names "general"

A candidate entry of contract 5.2 names a domain (the dictionary shows it as **Kind**).
`ProposalFactory::domain_of()` gives the first line of `domain_hints` that fits the
phrase, and `general_domain` of `config/analysis-configuration.php` (`general`, which the
dictionary shows as **Other subjects**) when none fits. It never gives an empty domain.
`RecommendationSender` passes every entry through `ProposalFactory::with_domain()` before
it is sent, so an entry that a scan wrote with no domain goes out with the general one
too. A historian picks a better kind in the dictionary.

Why: master decision AD-24 and contract section 5.1. The dictionary refuses an entry with
no domain, and most everyday subjects ("Guides", "Uniforms") fit no hint, so without this
none of them could be sent. The word `general` stands in one place, the configuration.

## A-42 A refusal by the other plugin is said in this page's words

When the Taxonomy plugin or the Discovery plugin refuses what was sent with the code
`invalid`, the answer on this page reads: who did not take what ("The historical
dictionary did not take the subject "Guides" as this plugin wrote it."), "That is a fault
to report, not something you can put right on this page.", and then "Its answer was:"
with the other plugin's own words. The Laboratory shows it as an error; the line stays
**Approved** and nothing is sent.

When it refuses with `not_allowed`, its own words stay ("You may not change
classification rules.", "You may not make discovery collections.") and the page adds: "It
stays approved here. A person who may do that can open this candidate and send it on from
this line." That is what a Historian reads today for a rule and for a draft collection:
the dictionary takes a rule, and Discovery makes a collection, only from an Administrator
or a Manager. A subject it takes from a Historian.

Every other refusal (busy, another version, "approve the wider subject first") is passed
on as it is. All but `invalid` are shown as something that waits for a person.

Why: the other plugin words its refusal for its own form ("Choose a kind for the entry
from the list under "Kind"."). A historian looking at a candidate sees no such list and
can change nothing about what this plugin wrote, so those words alone read as a request
nobody can follow. What was refused is a mistake of this plugin, and saying so gets it
reported. "You may not" alone leaves a Historian with an approved line and no way on; who
may is the other plugin's to decide, so the page names no role, only what happens next.

## A-43 A card's description is the card text a visitor reads; the finding stays here

Master decision AD-25 and contract section 5.6: in a collection recommendation
`description` is the card text a visitor reads on the card under its title. It is one
plain sentence with no HTML and no HTML entities, and never the reason for the
recommendation.

- No sentence is made up (changed 2026-12-12: every card had got the same one). The
  description is sent empty (`ProposalFactory::NO_CARD_TEXT`); a historian writes the
  card's sentence in the draft collection.
- `RecommendationSender` empties it when the card is sent
  (`ProposalFactory::with_card_text()`), and the Laboratory shows the card the same way.
  So a card stored by an older scan, which kept the finding or a made-up sentence as its
  description, is sent with no card text too; no stored row is rewritten.
- The finding ("9 public memories name "National Jamboree" in the title or the Subject
  field. 75 more repeat it in their description or PDF text.") is made by `CardFinding`
  from the counts of the recommendation's `signals`. The Laboratory shows it on the line
  **A discovery card** after **Why it is suggested:**. It is never sent.
- The tab **Preview of the card** says that no card text is sent and that a historian
  writes it in the draft collection under **Card text** before it is published.

Why: the draft collection is published by a person, and what Discovery stores from
`description` is what visitors read on the card. The counts are for the person who
decides, and they go stale with the next scan; on a public card they read as noise.

## A-44 The hierarchy is examined from a written list, not found by counting words

`config/hierarchy-candidates.php` names every line that is examined: the four main cards
and the children the owner named. A scan counts what the archive holds for each and gives
it one verdict: recommended, not enough yet, waits for the list of names, data that is
missing. Words the scan meets often are shown as "seen often, not recommended" and never
become a line by themselves; a historian can write one as a recommendation of their own.
Why: how often a word is met says nothing about whether a collection of it would serve a
visitor, and the size of the index says nothing about what the archive holds.

## A-45 About a subject means the title or the Subject field

A memory is about a subject when it carries the subject's term or names it in its title or
its Subject field. A memory that names it only in the description or the PDF text is a
passing mention: counted apart, shown apart, never added to the number a verdict uses.

## A-46 Lines are recommendations of type `hierarchy`, rebuilt on demand

A line is stored with the scan in `wp_sma_recommendations` (type `hierarchy`, key `h:` and
the line's key) and its decision in `wp_sma_decisions`, as for the candidates, so a new
scan shows the decisions again. The tree is worked out by the scan stage `hierarchy` and
again (about a fifth of a second) after a decision, a hand-written line or a change of
**Smallest sub-collection**. Row numbers change when it is rebuilt, so the screen and the
addresses name a line by its key. `sm_analysis_api->recommendations()` hands a line out as
a `discovery_card` with `origin` and `missing_data` (contract 5.5, version 1.3.0).

## A-47 A hand-written line is held to the same rule

A recommendation a historian adds is examined like a line of the scan and can be approved
only when it is recommended. One with fewer memories than **Smallest sub-collection** is
listed under "Not enough yet" and can be removed. Why: an approved line becomes a draft
collection, and a collection with nothing in it is what this work is meant to end.

## A-48 A published collection is recognised, not made again

A line matches a published collection by its title, or by listing the same single approved
subject (so "National Jamborees" matches the published "National Jamboree"). Such a line is
marked "published already", is left out of **Create the draft collections**, and the lines
under it are made inside the published collection.

## A-49 Drafts are made parents first, and only for contract 1.3.0

`DraftOrder` (domain) sorts the approved lines: made now, there already, waiting for a
parent that is neither approved nor published, left out. `DraftTree` sends each with its
parent's `collection_id` and refuses the whole press while Discovery reports a contract
older than 1.3.0, because the older shape has no place for a parent or a way of showing.
Approving a line that needs a new subject proposes the subject and its rule at once
(candidate entry, draft rule), through the same sender as the single candidates.

## A-50 A fact of the index is taken only from Discovery's list

Active or former, and the period of a council, are facts of the index of names. This
plugin does not read the index for them: a line that needs one is examined only through
`entity_sources()` and `group_counts()`. Until Discovery answers, the line reads "Waits
for the list of names". Mergers are in no index and stay "Data that is missing".

## Known limits

- English only: the stop words, the plural rule and the general words are English.
- Names of people ("Robert") can come up as candidates. Counting cannot tell a first name
  from a subject; a historian can, by rejecting it or setting it aside as an everyday word.
- A "Still to do" note on a sent card (decision A-32) stays after the person picked a
  subject in the draft collection: this plugin cannot see that.
- A decision is remembered by kind and candidate key. When a later scan gives a candidate
  another key (the phrase changed), the decision is not carried over.
- A single word out of a name in the index ("russell" out of "Camp Russell", "lodge",
  "camp") is not marked as known: the index holds whole names. Such words stand at the top
  of the report **Unknown terminology**; its choice **Two words or more** leaves them out.
- The contract has no way to take back what was sent. A candidate entry or draft rule that
  a person sent from the Laboratory and that should not be in the dictionary is removed
  there, by a person. (The test data of the hand-off tests is another matter: decision
  A-29.)
- There is no scan of only what is new: every count depends on every memory, so each scan
  reads the whole archive (about a minute with PDF text for 2,000 memories).
- The reports have a fixed order, said in the first lines of each; columns cannot be
  sorted.
- The candidate stage works out all candidates (at most 400) in one step. On the test site
  that takes about a second.
- A memory with several PDFs has their pages read one PDF after the other; page numbers
  start again at 1 for each PDF.
- The report "Terms and settings that disagree" compares a setting with the term's name.
  Where the forms store something else again in a setting, it shows as "different".

## A-51 A screen says what is true now, never what was true when a button was pressed

Decided 2026-12-13 after the tab said "22 made as drafts" about 22 published collections.

- Whatever a screen says about something another plugin holds is asked of that plugin when
  the screen is shown: a collection's state through `DiscoveryCollections::state_of()`
  (Discovery's `collections( status any )`, once per request), an entry's state through
  `find_entry()`. A collection the list does not hold, or one in the bin, is "removed".
- The words are made in one place, `Domain/Recommendation/CollectionState` (mark, sentence,
  count line), free of WordPress calls.
- `exists_as`, which the scan notes when it runs, is checked again when shown; a collection
  that is gone since is not claimed.
- A line whose collection was removed can be set back to approved
  (`HierarchyDecisions::make_again()`), and `DraftTree` no longer counts a removed
  collection as a line's collection or as a parent.
- The shared contract has no method to read a rule's state, so nothing is claimed about a
  rule's state today; the line says it was sent as a draft and where to look.
- A message shown right after a press may say what the press did.

## A-52 A subject line counts only what is really about it, and shows the visitors' number too

Decided 2026-12-14 after "Camp Publications" said 71 where the card says 5.

- The titles behind every subject line were read. A word that can mean something else is not
  a phrase of a line ("section", "unit", "pack" alone); `with` asks for a second word in the
  title or Subject field, `exclude` rules words out.
- Names written with a number ("Area IIG", "NE-7B", "Pack 6") and the history of a lodge by
  its own name cannot be listed as phrases: a phrase met in one memory only is not kept by a
  scan. `patterns` looks for them in the typed titles and Subject fields, and so does a
  listed phrase that the scan did not keep.
- The scan's number and the visitors' number are both right: one counts what is about a
  subject, the other what is filed under it. The screen shows both with the reason. The
  visitors' number is asked of Discovery when the screen is shown (A-51).
- A line a person approved, or one with a collection, never leaves the tree because a later
  scan found fewer memories. The smallest sub-collection stays a rule for recommending, not
  for taking away.

## A-53 One place says what a published collection lists

Decided 2026-12-14: the tab Candidates compared with a collection's terms only and left out
its conditions, so a collection made of conditions was missing from the overlap.

- `Application/Coverage/CollectionMembers` works out the public memories of each published
  collection as Discovery lists them: its terms with the terms under them, its conditions
  ("any lodge" holds the placeholder "none" too), and for a list of names only the names on
  record. The candidates and the recommended hierarchy both use it.
- `tests/site.php` checks that each set is as large as Discovery's own `public_count()`, and
  compares what every candidate shares with the memories WordPress finds itself.

## A-54 A single name is never a card of its own

Decided 2026-12-15 by the owner: "General Herkimer Council" sat beside Councils by State, by
Historical Period and Active and Former, and "makes no sense at all". A single name never
sits among navigation cards; it is reached through its group (its state) or the General
Index.

- The Recommended hierarchy builds no line for one dominating council, camp or lodge any
  more. `Domain\Coverage\Concentration` and the setting `together_share` are gone with it.
- Every draft is sent with `featured` false. Decisions kept for the old lines
  (`featured-…`) stay in the table; with no line of that key they are not shown.
- The report **Coverage by name** still says when one name holds a large share; that is a
  sentence, not a recommendation.
