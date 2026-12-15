# Scouting Memories Analysis

Version 0.5.0. One of three plugins in the Scouting Memories Historical Discovery System
(the other two are Scouting Memories Discovery and Scouting Memories Taxonomy). The plan for
all three, and the contract between them, is in `E:\WEB\docs\historical-discovery-system\`.
This plugin follows contract 1.3.0.

This plugin reads the archive and reports what it is about: which subjects the memories
name, which special words they use, how the Subject field could be tidied, how much of the
archive each taxonomy reaches, which memories are filed under nothing, where terms and
settings disagree, which words nothing covers yet, and which subjects could become a
discovery card. In the **Card Discovery Laboratory** a historian looks at each candidate and
approves or rejects what is suggested for it. On its tab **Recommended hierarchy** the plugin
works out, from what the archive really holds, which collections and sub-collections
should exist, and a historian approves them line by line. It uses counting only: no AI and
no outside service.

It adds on. It changes no memory, no term, no setting and no user, it creates no term and no
collection, and it shows nothing on the public website. What a person approves is handed to
the plugin that owns it, through that plugin's API: a subject becomes a **candidate** entry
and a rule a **draft** rule in Scouting Memories Taxonomy; a card becomes a **draft**
collection in Scouting Memories Discovery, and only when the person asks for it. Nothing is
approved, verified, filed or published from here.

## What it writes

Everything it writes is its own:

| What | Where | When |
|---|---|---|
| Nine tables of a scan: `wp_sma_runs`, `wp_sma_documents`, `wp_sma_terms`, `wp_sma_term_documents`, `wp_sma_cooccurrence`, `wp_sma_subject_values`, `wp_sma_recommendations`, `wp_sma_filings` (which council, camp, lodge, state, approved subject, archival category and decade each public memory carries, as post numbers) and `wp_sma_coverage` (the counts for each name) | the database | made when the plugin is switched on; filled by a scan |
| `wp_sma_manual`: the recommendations a historian wrote on the tab **Recommended hierarchy** (title, where it sits, how it is shown, what it lists, who, when) | the database | when a person presses **Add it** there |
| `wp_sma_decisions`: what a person approved, rejected or sent on (kind of recommendation, the candidate's key, the state, who, when, where it went, and a note of what the other plugin said about it) | the database | when a person decides in the Card Discovery Laboratory |
| `wp_sma_everyday_words`: words set aside as "an everyday word, not a subject" | the database | when a person sets a word aside in the Card Discovery Laboratory |
| Option `sma_db_version` (the value `4`) | `wp_options` | when the tables are made or brought up to date |
| Option `sma_settings` (memories per step, seconds per step, smallest sub-collection) | `wp_options` | only when a person presses **Save** on the tab **Settings and checks** |

The tables hold counts and post numbers, never a copy of a memory's text. The newest three
finished scans are kept; older scans and every cancelled scan are removed from the tables
when a scan finishes. Decisions and everyday words are kept apart from the scans and stay:
each new scan writes the remembered decisions onto its recommendations.

Outside its own tables this plugin writes nothing. When a person approves a subject or a
rule, the Taxonomy plugin writes its own candidate entry or draft rule; when a person asks
for a draft collection, the Discovery plugin writes its own draft. Each checks the person's
rights itself.

Switching the plugin off removes nothing and changes nothing, so switching it on again shows
the same reports. Rights are worked out from a person's role while the plugin is on; no role
in the database is changed at any time.

To remove everything the plugin ever wrote: drop the twelve tables and delete the two options.

## What it reads

| What | From |
|---|---|
| Title, description, excerpt | the memory (post type `post`; states publish, private, pending, draft, future) |
| The Subject field, split on `;` | post meta `meta_subject` |
| Existing terms | taxonomies `category`, `state`, `council`, `camp`, `lodge`, `start_date`, `end_date`, and `sm_subject` when it exists |
| The memory's own state, council, camp, lodge and year settings | post meta of the same names |
| PDF text, page by page | post meta `_scouting_pdf_text` (first line: the document key; pages split by a form feed; a page not read yet is skipped) |
| Whether the public may see the memory | published, no password, and no post meta `_members_access_role` |
| The lodge, camp, council and state index | Scouting Forms, when it is on |
| Approved subjects | `sm_taxonomy_api`, when Scouting Memories Taxonomy is on |
| Published discovery collections, and how many memories a card lists today | `sm_discovery_api`, when Scouting Memories Discovery offers it |

All names are in `config/analysis-configuration.php`. Without Scouting Forms, Taxonomy or
Discovery the plugin still works; **Scouting Memories → Diagnostics** says what is used.
The other two plugins are reached only by their hooks and the method names of the contract
(`src/Infrastructure/Integration/ContractApi.php`); no class, table or option of theirs is
named anywhere.

## How a scan works

A scan is a row in `wp_sma_runs`. It moves through stages, one bounded step at a time. A
step reads at most 25 memories or runs at most 20 seconds, whichever comes first, and is one
database transaction: it is written whole or not at all. There is no scheduler: the
dashboard page or the command line asks for the next step. So a scan can be stopped between
any two steps, or die in the middle of one, and go on later to exactly the same totals.
A stage that works in slices of SQL (counting, pruning, found together, clean-up) starts no
new slice once half of the step's seconds are gone, so a slow slice cannot carry a step
past its limit.

| Stage | What it does |
|---|---|
| Typed fields | Reads titles, descriptions, excerpts, the Subject field, terms, places and years of 25 memories at a time. Counts 1- to 4-word phrases. Notes what each memory is filed under and where its terms and settings disagree. |
| Already known | Marks each phrase people typed that something already covers: an approved subject of the Taxonomy plugin (its name, another name, a known misreading, or the plural of one; skipped when Taxonomy is off), a name in the index (a category, council, camp, lodge or approved term, or a record of the lodge, camp and council index), or an everyday word. What is left is the report **Unknown terminology**. |
| PDF text (full scan only) | Reads each memory's PDF text. A phrase repeated at least three times in a PDF is listed against the memory. A phrase people typed elsewhere that the PDF holds fewer times is a passing mention: counted, not listed. |
| Counting | For every phrase: in how many memories, how many of them public, in how many titles and Subject fields, and its weight (TF-IDF). |
| Dropping | Phrases in only one memory are dropped (names of approved subjects are kept). |
| Found together | For the 200 strongest phrases: which did people type in the same memories (PDF text is left out here: a long newsletter holds every phrase). |
| Candidates | Works out candidate collections and stores the recommendations, then writes onto them what people already decided about the same candidates. Words set aside as everyday words are not offered. |
| Clean-up | Removes scans older than the newest three, and cancelled scans. |

Two kinds of scan: **full** (with PDF text; about a minute from the Scan tab on the test
site, about 135 steps) and **quick** (`metadata`: without PDF text; about 20 seconds from
the Scan tab, under 10 from the command line, 89 steps). Every scan reads the whole
archive: there is no scan of only what is new, because every count depends on every
memory.

On the Scan tab the page itself asks for one step after another, so a person who presses
**Start a full scan** sees it reach its end without anything else being run. Every press
is answered at once in the line above the buttons ("Starting the scan...", "Going on with
the scan...", "Stopping after the step that is running now...", "Cancelling the scan...").
When the page is closed, or after **Stop for now**, the scan waits part-way; every other
tab and the Card Discovery Laboratory then say that the scan has not finished and that an
Administrator or a Manager presses **Go on with this scan** on the Scan tab.

### How text is counted

- The text is cleaned in a copy; the original is never touched. Lower case; a word split
  over two lines with a hyphen is joined; punctuation and blank lines end a run of words; a
  "word" longer than 30 letters ends the run and is left out.
- A phrase is 1 to 4 words inside one run. It never starts or ends with a stop word
  (`config/stop-words.php`; other code can change the list with the filter
  `sm_analysis_stop_words`), but may hold one inside: "order of the arrow". A number alone
  is not a phrase.
- Weight (TF-IDF) = (1 + ln(most times in any one memory)) × ln(all memories ÷ memories with
  the phrase).

### How a candidate collection is chosen and scored

Only memories the public may see are counted.

1. A phrase is a candidate when at least 3 public memories name it in the title or the
   Subject field (2 when it is a Subject field value or an approved subject).
2. Not a candidate: a phrase in more than 25% of public memories; a single word from
   `config/general-words.php` ("annual", "first", "white"); a word a historian set aside as
   an everyday word in the Card Discovery Laboratory (its plural goes with it); a phrase
   that is only a piece of a longer phrase naming almost the same memories.
3. A plural and its singular are one candidate.
4. The score, 0 to 100, is the sum of: up to 35 points for memories naming it in the title
   or Subject field; up to 20 for the share of its memories that are about it and not just
   passing mentions; up to 20 for how well it tells memories apart; up to 15 for memories
   repeating it elsewhere; 10 when a person typed it as a Subject field value; minus 30 when
   the index already lists it; minus 25 when an existing term holds almost the same
   memories; minus 25 when a published discovery collection does. "Almost the same" means
   that at least 60% of all the memories in either set are in both
   (`Domain\Recommendation\Overlap`): a wide collection such as "Order of the Arrow" holds
   most memories of many subjects and is still not the same thing as one of them. Every part
   is stored with its reason and shown on the candidate's page.
5. Where it would belong: a main card, a smaller card, inside another card, already in the
   index, a kind of memory (a category), belongs with another card, needs more content, or
   much the same as something that exists.

For each candidate the scan stores a `discovery_card` recommendation and, unless it is
already covered, a `subject` or `taxonomy_term` recommendation and a `classification_rule`
recommendation, all in the shape of contract 5.5. A card inside another recommended card
names that card in `parent_recommendation_id` (contract 5.6). `signals.overlap` lists both
the published collections and the existing terms the candidate's memories share
(`{ collection_id, shared_documents }` and `{ taxonomy, slug, shared_documents }`).

When an approved subject of the dictionary already covers the candidate (its name, another
name, a known misreading or a plural is the candidate's phrase), the recommendations name
that subject (contract 5.6): the subject and the rule carry its `entry_key`, the card's
`source.terms` holds its own slug, and the card is a `taxonomy_term_directory` when approved
subjects sit under it and a `taxonomy_collection` when none does. The stored rows keep the
candidate's own key, so earlier decisions stay with it.

All the numbers above are in `config/analysis-configuration.php`.

## The Card Discovery Laboratory

**Scouting Memories → Card Discovery Laboratory** lists the candidates of the newest finished
scan, highest score first. For the chosen candidate it shows what speaks for it (the score
in parts, its phrases, what its memories are also filed under, the collections it overlaps),
its public memories page by page, a preview of its card with a count by kind of memory, and
what is suggested for it. Each suggestion is decided by itself:

| A person presses | What happens |
|---|---|
| **Approve** on a subject or a narrower subject | It is remembered as approved and handed to the Taxonomy plugin at once (`propose_entry`): a **candidate** entry, unverified. Then it is "Sent on". |
| **Approve** on a rule | The same with `propose_rule`: a **draft** rule that files nothing by itself. |
| **Approve** on a card | It is only marked "Approved". Nothing is made. |
| **Create draft discovery collection** on an approved card | The Discovery plugin makes a draft collection (`create_draft_collection`) and the card is "Sent on". The button is shown only when Discovery offers that method; otherwise the page says "Scouting Memories Discovery is not switched on." When Discovery answers that a collection for the card is there already (`conflict` with its number), no second one is made: the card is "Sent on" with that collection, and the page says "It is there already, so nothing was added." When Discovery made the draft without a subject of the card because the site has no such subject yet (`skipped_terms`), the line shows **Still to do:** with that subject and says to open the draft collection and pick a subject there; it keeps saying so after later scans. |
| **Reject** | It is remembered as rejected, on this scan and later ones. |
| **Take the approval back** / **Take the rejection back** | Not decided again. What was sent on cannot be taken back here. |
| **Set aside as an everyday word** | The word leaves the list at once and is not offered by later scans. **Put "…" back** on the tab **Everyday words** undoes it. |

Several candidates at once: every candidate of the list has a tick box, and the bar above
the list works on the ticked ones, at most the 25 of one page and at most 20 seconds a
press (decision A-33):

| With the ticked | What happens to each ticked candidate |
|---|---|
| **Approve all** | Every line that is not decided is approved, the wider subject first, then the subject, its rule and its card. Subjects and rules are sent on as with the single buttons; cards are only marked. The page asks first. |
| **Reject all** | Every line that is not decided is rejected. |
| **Take decisions back** | Every approved or rejected line is not decided again. What was sent on stays. |
| **Set aside as everyday words** | The candidate is set aside as an everyday word. |

On the tab **Everyday words**, **Put the ticked back** puts the ticked words back. No
button for the ticked makes a draft collection. The message above the list says what was
done ("Rejected 9 suggestions of 3 candidates. ..."), and when the 20 seconds were not
enough, which candidates are still ticked.

Every press in the Laboratory is answered at once above the list ("Approving. Please
wait…") and then with what happened. The list has **First**, **Previous**, **Next** and
**Last**; so has the tab **Its memories** (20 to a page), where a memory's name opens its
edit screen for a person who may change it and its public page otherwise.

Order: a rule needs its subject in the dictionary first, and a narrower subject needs its
wider one. When something is missing the recommendation stays "Approved", the answer says
what to approve first, and **Send to the historical dictionary** tries again. The same
happens while Taxonomy is switched off. A subject that is in the dictionary already is
marked "Sent on" without adding it again. The key the dictionary answers with is the key
used afterwards (for the rule, and for a narrower subject's `parent_entry_key`).

Before anything is proposed, and before the wider subject is asked for, the dictionary is
asked whether an entry already holds the subject's name or one of its other names
(`vocabulary`, the candidate and the approved entries, compared without regard to
capitals). When one does, nothing is added: the subject is "Sent on" with that entry's
key, **Where it went** says "The historical dictionary already holds this name, in the
entry ...", and the rule (whose own key is written anew to begin with that key) and the
narrower subjects go to that entry. So a narrower subject the dictionary already holds
never asks for its wider subject first. Should the Taxonomy plugin itself answer
`conflict` with the key of an entry when the subject is proposed, the result is the same.
A `conflict` that names no entry stays a refusal.

For a candidate an approved subject already covers, the three lines name that subject.
Approving its subject line adds nothing to the dictionary and marks it "Sent on" with the
approved subject's key; its rule is sent for the approved subject.

Approving and rejecting fire the action `sm_analysis_recommendation_decided`
( `array $recommendation` in the shape of contract 5.5, `string $decision`: `approved` or
`rejected` ), once for each change.

The page is a Vue 3 application: its source is in `admin/` and it is built into
`assets/admin/laboratory.js` and `laboratory.css`, which are part of the plugin. To change
it: `npm install` once in `admin/`, then `npm run build`. `npm run look` builds the page
with a made-up server into `admin/dev/dist`, to open `admin/dev/look.html` in a browser
without a WordPress site (add `?discovery` to the address to see it with Discovery
switched on, `?readonly` to see it as a person who may not decide). The made-up server holds
no hierarchy, so the tab **Recommended hierarchy** says there that no scan has finished. `python dev/inline.py`,
with `discovery` or `readonly` after it for those looks, puts that page into one file for
a preview pane that shows a single file.

## The recommended hierarchy

The tab **Recommended hierarchy** of the Card Discovery Laboratory shows which collections
and sub-collections the archive's own content supports. It is worked out by every scan
(stages `coverage` and `hierarchy`) and again whenever a person decides, adds a line or
changes **Smallest sub-collection**. Every number is a number of distinct public memories.

What is examined is written down in `config/hierarchy-candidates.php`: the four main cards
(Council, District and Troop Memories; Order of the Arrow; Summer Camp Memories; National
Jamborees) and every line under them. Each line is examined in one of these ways:

| A line is | Counted from |
|---|---|
| the names of a kind (councils, camps, lodges) | the memories that carry a term of that kind |
| the names in groups (by state) | the terms the memories carry themselves; at least two groups |
| the names in groups by a fact of the index of names (active or no longer active, by period) | only what Discovery's `entity_sources()` lists, with the groups and numbers of its `group_counts()`. "Active Councils" and "Former Councils" are the two groups of one line, **Active and Former Councils**; the same for the camps. While Discovery does not answer, such a line reads **Waits for the list of names** |
| a subject named by words ("conclave", "camp staff") | the memories that name it in the **title or the Subject field** (about it). With `with` in `config/hierarchy-candidates.php` the memory must also name another word there ("newsletter" with "camp"), `exclude` rules words out, and `patterns` finds names written with a number ("Area IIG", "Pack 6"; `Domain/Coverage/NamePatterns`). A memory that names it only in the description or the PDF text is a passing mention, counted apart and never added |
| an approved subject of the historical dictionary and the subjects under it (the National Jamborees) | the memories filed under it or naming it in the title or the Subject field |
| the one name that holds most memories of its kind | that name's memories; it becomes a featured page, not the whole collection |

The rules, also shown on the tab under **How a recommendation is reached**:

- A line is never recommended because a word is frequent, or because the index holds many
  names. Words the scan met often are listed under **Seen often by the scan, not
  recommended**; a historian can turn one into a recommendation of their own.
- A line under another is recommended only when it holds at least **Smallest
  sub-collection** public memories (a setting, 5 to begin with) and fewer than the
  collection above it. Otherwise it is listed under **Not enough yet** with its number.
- A line that was approved, or that has a collection, stays in the tree when a later scan
  finds too little for it, and says so (`kept`, `Domain/Hierarchy/Verdict`). Nothing is
  taken back or unpublished.
- A line with a published collection shows two numbers: what the newest scan found, and
  what visitors see now (Discovery's `public_count()` of the collection's own source), with
  the reason when they differ (`Domain/Hierarchy/TwoNumbers`). For a collection that only
  leads to others, the contract gives no number, and the line says so.
- A line the site holds nothing to count from is listed under **Data that is missing**,
  with what is missing. Nothing is invented.
- Two lines beside each other that share most of their memories are both kept and say so.
- A main card is never a complete A to Z list.
- Names on record (how many councils the index knows) come only from Discovery's
  `entity_sources()`. They are said apart ("2,323 councils are on record; 324 of them have
  at least one public memory") and are never a reason. While Discovery does not answer,
  the line says "not known yet".
- A line that matches a published collection (same title, or the same single subject) is
  marked "published already" and is not made again; the lines under it go inside it.

The tab also accounts for the public memories with no council, camp or lodge: how many,
under which recommended lines they would still be found, and what they name most.

| A person presses | What happens |
|---|---|
| **Approve** | The line is remembered as approved. Nothing is made. When the line needs a new subject, the subject (with the singular and the plural as other names) and its rule are proposed to the historical dictionary at once (`propose_entry`, `propose_rule`): a candidate entry and a draft rule. |
| **Not now** | Remembered on this scan and later ones until it is taken back. |
| **Take the approval back** / **Take “Not now” back** | Not decided again. |
| **Add a recommendation of my own** | A form: title, where it sits, how it is shown, and what it lists (up to three conditions on terms the memories carry, or words that name a subject, or nothing of its own). The line is kept with the person's name (`origin` is `manual`) and examined like every other line; it can be approved only when it is recommended. **Remove my recommendation** takes it out. |
| **Create the draft collections** | For every approved line that has no draft yet, the Discovery plugin makes a **draft** collection (`create_draft_collection`, with the fields of contract 5.6 in version 1.3.0), parents first, each child with its parent's `collection_id`. A line whose parent is neither approved nor published waits, and the answer says so. The answer says to read each draft before publishing it. While Discovery follows a contract older than 1.3.0 nothing is made and the answer says why. |

Lines are stored with the scan as recommendations of type `hierarchy`; the decisions are
kept apart, as for the candidates, so a new scan shows them again.

## In the dashboard

Under **Scouting Memories** (the menu the three plugins share; contract section 14):

| Page | Holds |
|---|---|
| **Dashboard** | each plugin's card |
| **Archive Analysis** | tabs: **Scan**, the ten reports (among them **Coverage by name** and **Data to look at**), and **Settings and checks**. Each report says its fixed order in its first lines, has **First**, **Previous**, a page box with **Go**, **Next** and **Last** (50 rows to a page), and **Save as CSV** (every page of what was chosen and searched for). A phrase and a candidate open a page of their own with a link back to the report. |
| **Card Discovery Laboratory** | see above |
| **Diagnostics** | each plugin's own checks; this plugin's section is the same list as on its tab **Settings and checks** |
| **Settings** (Administrators) | each plugin's own settings with its own **Save**; this plugin's section is the two numbers of a scan step and **Smallest sub-collection** |

Whichever plugin is switched on first adds the menu and the three shared pages; the others
add only their own pages. The step-by-step guide is
`E:\WEB\guides\src\content\docs\scouting-forms\archive-analysis.md`.

| Right | Roles | Lets a person |
|---|---|---|
| `sma_view_reports` | Administrator, Manager, Historian | open Archive Analysis, the reports and the Card Discovery Laboratory; save CSV files; see this plugin's checks |
| `sma_run_scans` | Administrator, Manager | start, go on with and cancel a scan; save the settings |
| `sma_decide_recommendations` | Administrator, Manager, Historian | approve, reject, send on, set a word aside and put it back in the Card Discovery Laboratory |

What is sent on is taken or refused by the other plugin, with its own rights. A Historian
may approve every line in the Laboratory, but the Taxonomy plugin takes a rule from an
Administrator or a Manager only, and the Discovery plugin makes a draft collection only for
a person who may make collections. When the other plugin answers "not_allowed", the line
stays "Approved" and the page shows that plugin's own words after "Approved, but not sent
on yet:" (or "Not sent:" after pressing the send button). A person with the right presses
**Send to the historical dictionary** or **Create draft discovery collection** on the same
line later.

## From the command line

Run from the site's folder (`E:\WEB\worktrees\sm-forms`):

| Command | What it does |
|---|---|
| `ddev wp sm-analysis scan` | Starts a full scan, or goes on with the scan that waits part-way |
| `ddev wp sm-analysis scan --mode=metadata` | A quick scan |
| `ddev wp sm-analysis scan --max-steps=10` | Stops after ten steps; run it again to go on |
| `ddev wp sm-analysis scan --new` | Starts a new scan even when one waits (the waiting one is cancelled) |
| `ddev wp sm-analysis status` | How far the newest scan is |
| `ddev wp sm-analysis cancel` | Cancels the scan that waits part-way |
| `ddev wp sm-analysis report` | Lists the reports |
| `ddev wp sm-analysis report candidates --limit=50` | Shows a report; also `--search=`, `--show=`, `--offset=`, `--format=csv` |
| `ddev wp sm-analysis phrase national jamboree` | Everything the newest scan knows about one phrase |
| `ddev wp sm-analysis recommendations --search=jamboree --format=json` | The stored recommendations, as the API hands them out |

## For other code

Shared contract, section 6.3. From `init` priority 20 on:

```php
$analysis = apply_filters( 'sm_analysis_api', null );   // null when this plugin is off
$analysis->contract_version();                           // '1.3.0'
$analysis->latest_run();                                 // run_id, status, finished_at, documents, public_documents; or null
$analysis->recommendations( array( 'type' => 'discovery_card', 'status' => 'new', 'limit' => 50, 'offset' => 0 ) );
```

| Hook | Kind | What |
|---|---|---|
| `sm_analysis_run_completed` | action, `int $run_id` | fired once when a scan finishes |
| `sm_analysis_recommendation_decided` | action, `array $recommendation`, `string $decision` | fired once when a person approves or rejects a recommendation |
| `sm_analysis_sources` | filter, `string[]` | which of `title`, `content`, `excerpt`, `subject`, `terms`, `places`, `ocr` a new scan reads |
| `sm_analysis_stop_words` | filter, `string[]` | the stop words |
| `sm_hds_contract_versions` | filter | this plugin adds `scouting-memories-analysis => 1.3.0` |
| `sm_hds_dashboard` | action | this plugin prints its card on **Scouting Memories → Dashboard** |
| `sm_hds_diagnostics` | action | this plugin prints its checks on **Scouting Memories → Diagnostics** |
| `sm_hds_settings` | action | this plugin prints its settings form on **Scouting Memories → Settings** |

The dashboard pages talk to REST addresses under `sm-analysis/v1`. Every one needs a
signed-in person with the right role and the REST nonce; none is open to the public.

| Address | Right | Does |
|---|---|---|
| `GET /scan`, `POST /scan`, `POST /scan/step`, `POST /scan/cancel` | reading: `sma_view_reports`; the rest: `sma_run_scans` | drives a scan |
| `GET /laboratory` | `sma_view_reports` | the newest finished scan, the counts, whether Taxonomy and Discovery answer |
| `GET /candidates` (`show`, `placement`, `search`, `page`, `per_page`) | `sma_view_reports` | one page of candidates |
| `GET /candidates/<id>`, `GET /candidates/<id>/memories` (`page`) | `sma_view_reports` | one candidate; its public memories |
| `POST /recommendations/<id>/decision` (`decision`: `approved`, `rejected` or `new`) | `sma_decide_recommendations` | decides; approving a subject or a rule sends it on |
| `POST /recommendations/<id>/send` | `sma_decide_recommendations` | sends an approved recommendation on (again, or a card's draft collection) |
| `GET /everyday-words` | `sma_view_reports` | the words set aside |
| `POST /everyday-words` (`recommendation_id`), `POST /everyday-words/put-back` (`phrase`) | `sma_decide_recommendations` | sets a word aside; puts it back |
| `GET /hierarchy`, `GET /hierarchy/lines/<key>` | `sma_view_reports` | the recommended hierarchy; one line with the memories that support it |
| `POST /hierarchy/lines/<key>/decision` (`decision`: `approved`, `rejected` or `new`) | `sma_decide_recommendations` | decides a line; approving a line that needs a new subject proposes the subject and its rule |
| `POST /hierarchy/lines/<key>/propose` | `sma_decide_recommendations` | proposes the subject and rule of an approved line (again) |
| `POST /hierarchy/manual`, `POST /hierarchy/lines/<key>/remove` | `sma_decide_recommendations` | adds a recommendation a person wrote; removes it |
| `POST /hierarchy/drafts` | `sma_decide_recommendations` | makes a draft collection for every approved line, parents first |

Every answer is in the shape of contract 5.7 (`ok`, `errors` with `code` and `message`).

## Layout

| Folder | Holds |
|---|---|
| `config/` | every name and number the plugin works with; the stop words; the general words; `hierarchy-candidates.php`, the lines the hierarchy examines at every scan |
| `src/Domain/` | the rules, with no WordPress in them: text, documents, filing, scoring, placements, the proposals of the contract, the subjects left out of a draft; `Coverage/` (sets of memories, overlap, about or passing mention, decades) and `Hierarchy/` (verdict, way of showing, grouping rule, order of the drafts) |
| `src/Application/` | the scan and its stages, the candidate builder, deciding and sending on, asking the dictionary whether it holds a name, what the Laboratory shows, the reports, the API; `Coverage/` and `Hierarchy/` (examining each line, building the tree, deciding, a person's own lines, making the drafts parents first) |
| `src/Infrastructure/WordPress/` | the tables, the reader of memories, decisions and everyday words, rights, REST, WP-CLI |
| `src/Infrastructure/Integration/` | Scouting Forms, Taxonomy and Discovery, each reached by its hook only and never required |
| `src/Presentation/Admin/` | the dashboard pages and the shared menu; `Message` prints every message of these pages as this plugin's own box inside the page (never the WordPress class `notice`) |
| `admin/` | the source of the Card Discovery Laboratory page (Vue 3, TypeScript); `node_modules` is not part of the plugin |
| `assets/admin/` | the built Laboratory page (`laboratory.js`, `laboratory.css`), the scan script and one small style sheet |
| `tests/` | the tests: PHP checks, and the click-throughs in a signed-in browser |
| `docs/` | plan, status, decisions |

## Tests

Run from `E:\WEB\worktrees\sm-forms`:

| Test | Command | Checks |
|---|---|---|
| Rules | `ddev exec php wp-content/plugins/scouting-memories-analysis/tests/unit.php` | 243 checks of text, counting, weight, filing, scoring, placements, tidy-up, decisions and the shapes of contract 1.3.0, coverage, overlap, the verdicts and ways of showing of the hierarchy and the order of the drafts (among them: the domain of a phrase with a hint and of one without, the card text a visitor reads and the finding kept apart from it, the proposals of a candidate an approved subject covers, a rule key that follows its subject's key, which entry holds a name, and the subjects left out of a draft). No database. |
| The Laboratory | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/laboratory.php` | 124 checks, three quick scans: the "already known" marks and the report Unknown terminology; contract 5.5 and 5.6; who may read and decide; approve, reject, take back; sending a subject, a rule and a card with every order rule, with Taxonomy off, with Discovery off ("not switched on") and on, and with Discovery answering that the collection is there already; the dictionary refusing what was sent as not valid (said as a fault to report) and refusing the person (its words, and what happens next); every entry sent names a domain; a card is shown and sent with the card text a visitor reads, and its line gives the finding as the reason; a name the dictionary already holds under another key (the subject, its rule and a narrower subject follow that key; a `conflict` without a key stays a refusal); a narrower subject the dictionary already holds is settled at once, without its wider subject being asked for, and its rule follows; a draft made without its subject ("Still to do", also after the next scan); a candidate an approved subject covers (its proposals, its three lines, approving it); the action fired once per change; everyday words; decisions kept by the next scan; the shared menu and pages. Taxonomy and Discovery are stood in for inside the test process, so nothing is written outside this plugin's tables (the test looks at every statement it sends that writes), and the decisions that were there before are put back. |
| One real hand-off | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/taxonomy-handoff.php` | 16 checks, through the real Taxonomy plugin: a signed-out person is refused; a rule before its subject is not sent; the candidate entry `sma-test-jamboree` and the draft rule `sma-test-jamboree/title-or-subject` are added once; the same name sent under another key (`sma-test-jamboree-two`), inside a wider subject the dictionary does not have, is settled under the first key without the wider subject being asked for; asked directly, the Taxonomy plugin answers `conflict` with the first key and adds nothing; nothing is approved or filed; the draft rule is tried only when drafts are asked for. At its end the test removes the entry, its names and words and its rule again and checks that every other entry, word and rule version of the dictionary is still there. It leaves nothing behind. |
| One real draft collection | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/discovery-handoff.php` | 16 checks, through the real Discovery plugin: a signed-out person is refused; a card that is not approved is not sent; one draft collection "SMA test: Jamboree" is made; its card text is the sentence for a visitor as plain text, and the finding the test put in its place is not in it; the answer names exactly the subjects of the card the site does not have (`skipped_terms`); sent a second time, Discovery answers that it is there already and no second one is made; it is a draft and not among the published collections; nothing else changed. At its end the test removes the draft again. It leaves nothing behind. |
| Tidy up after a hand-off test that was stopped half way | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/leftovers.php` | says what test data of this plugin is in the other two plugins' data; with ` yes` at the end it removes it (test sites on this PC only). `leftovers.php clicks <since> <entry keys> <collection numbers> yes` removes what the sending click-through made. The one file of this plugin that names tables of the Taxonomy plugin; see decisions A-29 and A-36. |
| Coverage and the recommended hierarchy | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/hierarchy.php` | 112 checks, one quick scan: coverage of three councils, camps, lodges, states and approved subjects against counts made by hand from the WordPress tables; about a subject or a passing mention, memory by memory; overlap, and no memory counted twice; every child the owner named has a line; the reports **Coverage by name** and **Data to look at**; who may decide; Approve (the subject and rule reach a stand-in dictionary), Not now, take back; a recommendation written by hand, counted by hand, refused when it lacks something; the drafts made parents first by a stand-in Discovery that follows 1.3.0; nothing written outside this plugin's tables and its own setting |
| The tab Recommended hierarchy, clicked | `node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/clicks-hierarchy.mjs` | 45 checks in Edge as `smtest_historian`, about a minute: the tab, the rules, a line, a line that needs a fact of the index, a recommendation of my own ("SMA test: ..."), and on that line Approve, take back, Not now, take back, Remove. Every decision is made on its own line, so it runs beside whatever is approved, sent on or published and leaves it as found. A historian is not offered **Create the draft collections**; the run checks the line shown in its place. Pictures at 1440 and 1024 wide in `tests/pictures` |
| One real tree of drafts | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/discovery-tree-handoff.php` | through the real Discovery plugin (contract 1.3.0), beside the real data: three hand-written lines of its own ("SMA test: ...") are approved and become three drafts, parents first, each kept under its parent with its two conditions and no card text; pressed again nothing more is made; the drafts, the lines and their decisions are removed, and the end compares every decision, hand-written line and collection with the start. It does not run while approved lines of the site wait for a draft. Test sites on this PC only |
| The state of the test site in one line | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/state-line.php` | reads only: collections by status, decisions by type and status, the newest scan, the tree's counts and the dictionary's counts, as JSON. Compare before and after a test run |
| A look at both tabs | `node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/look-hierarchy.mjs --as=smtest_admin`, and `look-candidates.mjs` the same way | presses nothing that changes anything: the numbers, marks and sentences a person reads, with pictures at 1440 and 390 wide |
| Keep this plugin's decisions over a test run | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/keep-state.php take` before, `... restore` after | `hierarchy.php`, `laboratory.php`, `site.php` and `clicks-send.mjs` empty or change this plugin's decisions; this keeps them in `tests/kept-state.json` and puts them back. It refuses to keep unless it read every row, and to restore from a file not marked complete |
| The real approvals and drafts, pressed once | `tests/approve-hierarchy.mjs`, `tests/create-drafts.mjs`, `tests/clicks-rule-note.mjs` | not tests of a suite: the first two pressed **Approve** on every recommended line (as `smtest_historian`) and **Create the draft collections** (as `smtest_admin`) for real on 2026-12-12; the third opens one line and checks what it says about its subject and rule (4 checks) |

| The Laboratory page | in `admin/`: `npm run build` | type checks the page and builds it |
| On the site, quick scans | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/site.php` | 94 checks: a scan from start to end, a scan stopped part-way and a scan run through the addresses the dashboard page calls all end with the same totals; no step reads more than 25 memories or takes more than 20 seconds; public memories only; API and recommendation shapes; rights; REST; every tab draws; every report as CSV; no SQL statement over 16,000 characters; every statement the tests send that writes goes to this plugin's own tables; nothing that already existed changed (this last check can fail for a change somebody else made in the shared test database while the test ran; the line then says which part differs) |
| On the site, full scans | the same with ` full` at the end | the same with PDF text (about two minutes) |
| Every screen, clicked | from `E:\WEB`: `node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/clicks.mjs` | 869 checks in Edge, signed in as `smtest_subscriber`, `smtest_admin` and `smtest_historian` through `E:\WEB\docs\historical-discovery-system\tests\browser\signed-in.mjs` (no password): a subscriber is refused everywhere; a quick and a full scan from the Scan tab to their end, **Stop for now**, **Go on with this scan**, **Cancel this scan**; every report with every choice, the search box, every page button, the CSV file compared with the screen, every link of a row; the page of a phrase and of a candidate; the settings saved and read back and wrong numbers refused; the checks and the shared pages; the Card Discovery Laboratory (lists, search, pages, the three tabs, **Approve** on a card, **Reject**, taking back, the tick boxes and every "With the ticked" button except **Approve all**, the everyday words). A picture of every screen at 1440 and 1024 wide goes to `tests/pictures` (or `--pictures=<folder>`); `--only=scan,reports` runs parts. It never sends anything on: a request that would is stopped in the browser and fails the test. It puts decisions, everyday words and settings back as they were; the scans it ran stay. After a sent form and on every message it waits a good second and looks at the page as it then stands. About 16 minutes. |
| The sending, clicked | `node E:/WEB/worktrees/sm-forms/wp-content/plugins/scouting-memories-analysis/tests/clicks-send.mjs --send` | 55 checks, about 6 minutes, through the real Taxonomy and Discovery plugins. Only when nobody else works in the historical dictionary. It starts a full scan first. As a Historian: a narrower subject and its rule approved in the wrong order (the page says what to approve first); the wider subject is sent on at once; its rule and **Create draft discovery collection** are not sent, because the other plugins take those only from an Administrator or a Manager, and the page says so and that the line stays approved; **Send to the historical dictionary** for the narrower subject; and a candidate an approved subject covers when the scan has one (otherwise a line that begins "NOT CLICKED"). As an Administrator: the two rules sent, the draft collection made and opened, taking back what was sent (it stays), and **Approve all** for two ticked candidates. A send that is refused does not stop the run. It then removes the entries, rules and collection it really made and its decisions (`--keep` leaves them). Without `--send` it only reads and says what it would press. |
| Draw one tab | `ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/render-screen.php candidates` | prints the tab's HTML as an administrator sees it |
| Fingerprint | see below | nothing that already existed changed |

The site tests start scans, so they will not run while a scan waits part-way.

Fingerprint (the proof that the plugin adds on):

```
ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/data-fingerprint.php > before.json
... switch the plugin on, scan, open the reports ...
ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/data-fingerprint.php > after.json
node wp-content/plugins/scouting-memories-analysis/tests/fingerprint-check.mjs before.json after.json
```

`fingerprint-check.mjs` lists every difference and says whose it is: this plugin's own
options (`sma_…`), WordPress's own housekeeping (this includes `recently_activated`,
WordPress's list of plugins switched off lately, which WordPress writes when any plugin is
switched off), another plugin of the system (`smt_…`, `smd_…`, the `sm_subject` taxonomy),
or a fault.

## What it needs

WordPress 6.5 or newer, PHP 8.1 or newer, MySQL or MariaDB with InnoDB tables. Nothing else
is required.
