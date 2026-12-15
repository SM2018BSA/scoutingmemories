# Scouting Memories Analysis: status

Version 0.5.0, contract 1.3.0. Written 2026-12-11. Built: roadmap steps A1 to A7 (the
scanner and its reports) and X1 to X3 (the Card Discovery Laboratory, handing approved
recommendations on, unknown terminology), and this plugin's side of D7 ("Create draft
discovery collection"), and the corrective work C3.1 to C3.3: coverage by name, the tab
**Recommended hierarchy**, deciding its lines, a historian's own lines and making the
draft collections parents first. What waits on the other plugins is under "Waiting on
others" in `IMPLEMENTATION-PLAN.md`.

The plugin is on, on the Forms test site on this PC (`https://sm-forms.ddev.site`) only. It
is not on the online Forms website. Its folder is not seen by git yet, so nothing of it is
committed.

## What works, and the test that shows it

| What | Shown by |
|---|---|
| Contract 1.2.0: every page of PDF text carries `doc_key`; a card proposal carries `parent_recommendation_id`; `signals.overlap` holds collections and terms; the scan states are `running`, `completed`, `cancelled` | `tests/unit.php` (shapes), `tests/site.php` (every stored recommendation, every key), `tests/laboratory.php` (a card inside another recommended card names it) |
| The shared menu of contract section 14: **Scouting Memories** with Dashboard, Archive Analysis, Card Discovery Laboratory, Diagnostics, Settings; nothing added twice when another plugin added it first; this plugin's settings and checks show on the shared pages | `tests/laboratory.php` (the menu with and without another plugin's entries; the rights), `tests/clicks.mjs` (the three shared pages opened as an Administrator and as a Historian) |
| A person who only clicks gets a finished scan: **Start a full scan** or **Start a quick scan** on the Scan tab runs to its end on the screen, the page itself asking for one step after another; no scheduler, no WP-CLI. Every press is answered at once ("Starting the scan...") and the buttons that may not be pressed meanwhile are grey. When it has finished, the page loads again by itself and shows the new numbers | `tests/clicks.mjs`, part `scan`: a quick scan (20 seconds) and a full scan (55 seconds) watched from the press to "Scan N finished" |
| **Stop for now**, closing the page, **Go on with this scan**, **Cancel this scan**; a scan that waits part-way is named on every other tab and in the Laboratory, with what to press | `tests/clicks.mjs`, part `scan`; `tests/site.php`, scan B (a scan stopped part-way, and one whose step dies, go on to the same totals) |
| No step of a scan reads more than 25 memories or takes more than 20 seconds | `tests/site.php`, scan C: 89 steps, the slowest 1.9 seconds (quick scan); `tests/site.php full` for a scan with PDF text |
| The eight reports: every choice of the drop-down list, the search box, **First**, **Previous**, the page box with **Go**, **Next**, **Last**, a page number past the end, **Save as CSV** (the file holds what the screen shows, every page of it), every link of a row (a phrase, a candidate, a memory: the right one opens) | `tests/clicks.mjs`, parts `reports` and `details`, as a Historian and as an Administrator; `tests/site.php` draws every tab and reads every CSV line by line |
| The page of a phrase and of a candidate collection: the link back to the report, the memories, the existing terms under the names a person knows ("Camp: Camp Russell"), what is stored for it in plain words ("A discovery card: Not decided") | `tests/clicks.mjs`, part `details` |
| X3: a phrase is marked when the archive already knows it (an approved subject, a name in the index, an everyday word); the report **Unknown terminology** lists what is left | `tests/laboratory.php`: with one approved subject standing in, its name, its other name and its typed plural are marked; a lodge name and an everyday word are marked; none of them is in the report |
| X1: the Laboratory lists candidates (25 to a page; **Show**, **Where it would go**, **Search the names**, **First**, **Previous**, **Next**, **Last**), and shows one with its score in parts, its phrases, its memories (20 to a page, all its spellings), its overlap and a preview of its card | `tests/clicks.mjs`, part `laboratory`; `tests/laboratory.php` through the REST addresses the page calls; `tests/site.php` (the number on the tab **Its memories** is the number the score counted, for 60 candidates) |
| X1: approve, reject, take back; a decision is kept by the next scan; `sm_analysis_recommendation_decided` fires once per change with the 5.5 recommendation and the decision | `tests/laboratory.php`; `tests/clicks.mjs` presses **Approve** on a card line, **Reject**, **Take the approval back** and **Take the rejection back** and reads the label and the message after each |
| Several candidates at once: tick boxes, **Tick all 25 on this page**, and for the ticked **Approve all**, **Reject all**, **Take decisions back**, **Set aside as everyday words**; on the tab **Everyday words**, **Put the ticked back**. At most 25 candidates and 20 seconds a press; the same rights and rules as the single buttons; **Approve all** asks first; no draft collection is made this way (decision A-33) | `tests/laboratory.php` (the refusals, each action, the order of sending with a stand-in, what a second press does); `tests/clicks.mjs` presses every one of them except **Approve all**, whose question it answers with Cancel |
| X1: a word set aside as "an everyday word" leaves the list, is not offered by the next scan, is marked in the reports, and can be put back | `tests/laboratory.php`; `tests/clicks.mjs` (set aside, the counts of the lists, put back) |
| Who may do what: Administrator and Manager scan, save settings, read and decide; a Historian reads and decides; everyone else is refused, on the pages and at every address | `tests/clicks.mjs` (a subscriber, a Historian, an Administrator in the browser), `tests/laboratory.php` and `tests/site.php` (each role at the REST addresses) |
| Settings: the two numbers of a scan step saved and read back; a number that does not fit is not saved and the page says which box, the allowed range and what was typed (decision A-39). The checks and "What this plugin has stored" | `tests/clicks.mjs`, part `settings`; `tests/site.php` |
| X2: approving a subject or term calls `propose_entry`, approving a rule calls `propose_rule`, the recommendation becomes `sent`; a rule before its subject and a narrower subject before its wider one stay `approved` with a plain reason; with Taxonomy off nothing is sent | `tests/laboratory.php` (stand-in), `tests/taxonomy-handoff.php` (the real Taxonomy plugin: a candidate entry and a draft rule are made, once, and the test removes them again at its end), `tests/clicks-send.mjs --send` (pressed in the browser) |
| A subject that fits no hint is sent under the kind `general` (**Other subjects**), never with no kind (decision A-41). A refusal by the other plugin is said in this page's words: "not valid" as a fault to report, "you may not" with what happens next (decision A-42) | `tests/unit.php`, `tests/laboratory.php` (stand-in), `tests/clicks-send.mjs --send` (the real plugins: "Guides" went in under `general`; a Historian read both "you may not" messages) |
| A card's `description` is sent empty: the sentence a visitor reads is a historian's to write in the draft, and this plugin makes none up; the finding is shown on the card line after **Why it is suggested:** and is never sent; a card of an older scan is shown and sent with the card text too; the message and the line say to read **Card text** in the draft before publishing (master decision AD-25, decision A-43) | `tests/unit.php`, `tests/laboratory.php` (stand-in: the preview, the line, what the draft is asked for with), `tests/discovery-handoff.php` (the real Discovery plugin: the draft's card text is that sentence as plain text, although the card handed in carried the finding) |
| D7: **Create draft discovery collection** makes a draft through `create_draft_collection`; it is offered only when Discovery answers | `tests/laboratory.php` (stand-in; and "not switched on" with Discovery off), `tests/discovery-handoff.php` (the real Discovery plugin: one draft collection is made, once; it is not among the published ones; the test removes it again at its end) |
| D7: when Discovery answers `conflict` and names a collection that is there already, the card becomes "Sent on" with that collection's number and its edit address, nothing new is made, and the page says "It is there already, so nothing was added." (decision A-27) | `tests/laboratory.php` (stand-in), `tests/discovery-handoff.php` (the real Discovery plugin, asked a second time for the same card) |
| Contract 6.1 (version 1.2.0): before a subject is proposed, and before its wider subject is asked for, the dictionary is asked whether an entry already holds the subject's name or one of its other names. When one does, nothing is proposed or added and the subject becomes "Sent on" with that entry's key; the rule and the narrower subjects follow that key. A `conflict` without a key stays a refusal (decision A-30) | `tests/unit.php`, `tests/laboratory.php` (stand-in), `tests/taxonomy-handoff.php` (the real Taxonomy plugin) |
| Contract 5.6 (version 1.2.0): a candidate that an approved subject of the dictionary already covers names that subject in its three lines; approving the subject line adds nothing, and the rule is sent for the approved subject (decision A-31) | `tests/unit.php` (the proposals), `tests/laboratory.php` (two approved subjects standing in) |
| Contract 6.2 (version 1.2.0): when `create_draft_collection` answers with `skipped_terms`, the line shows **Still to do:** with the subject that was left out, also after the next scan (decision A-32) | `tests/unit.php`, `tests/laboratory.php` (stand-in), `tests/discovery-handoff.php` (the real Discovery plugin) |
| A Historian may approve every line, but the other plugin decides with its own rights whether it takes what is sent; when it refuses, the line stays "Approved" and the page shows that plugin's own words after "Approved, but not sent on yet:" | `tests/taxonomy-handoff.php` and `tests/discovery-handoff.php` (a signed-out person is refused and nothing is made) |
| This plugin's messages are its own boxes inside its pages, where the person looks (decision A-28) | `tests/clicks.mjs` finds each of them still on the page, and to be seen, a good second after the page loaded (the site's PublishPress Capabilities panel takes every WordPress notice off the page a moment after loading; none of this plugin's boxes is such a notice): "Saved. The next scan uses the new numbers.", "Not saved. ...", the warning that a scan has not finished (on a report tab and in the Laboratory), the answers for a phrase or a candidate the scan does not have, the Laboratory's message after a press |
| Every screen at 1440 and at 1024 wide: no page wider than its window, nothing cut off or overlapping | `tests/clicks.mjs` takes a picture of every screen at both widths and fails when a page is wider than the window; the pictures were looked at |
| C3.1 Coverage: for each council, camp, lodge, state and approved subject the distinct public memories, split by archival category, decade and state; about a subject (title, Subject field or term) counted apart from a passing mention; overlap with no memory counted twice; the reports **Coverage by name** and **Data to look at** | `tests/hierarchy.php`: three names of each kind against counts made by hand from the WordPress tables; "conclave" memory by memory; New York as one name from two terms; `tests/unit.php` (sets, overlap, decades, concentration) |
| C3.2 The tab **Recommended hierarchy**: the tree with each line's way of being shown in plain words, its number, up to 20 supporting memories, overlap with the lines beside it and the published collections, what it needs; the lists Not enough yet, Waits for the list of names, Data that is missing, Seen often; the account of the 281 memories with no council, camp or lodge; the rules on the screen | `tests/hierarchy.php`; `tests/clicks-hierarchy.mjs` with pictures at 1440 and 1024 wide |
| Lines that need a fact of the index (active or no longer active, by period) are examined through Discovery's `entity_sources()` and `group_counts()`; names on record are shown apart from every number of memories | `tests/hierarchy.php` compares each group with Discovery's own answer |
| A real tree of drafts through Discovery 1.3.0, parents first, removed again | `tests/discovery-tree-handoff.php` |
| C3.3 **Approve**, **Not now**, take back; **Add a recommendation of my own** and **Remove my recommendation**; a subject and its rule proposed on approval; **Create the draft collections** parents first, each child with its parent's `collection_id`, a published collection not made again | `tests/hierarchy.php` (a stand-in dictionary and a stand-in Discovery that follows 1.3.0); `tests/clicks-hierarchy.mjs` presses each in the browser; while Discovery follows an older contract the press makes nothing and says why |
| Memories the public may not see are left out of candidate counts | `tests/site.php` (2,030 of 2,050 are public) |
| No SQL statement over 16,000 characters | `tests/site.php`: the longest was 12,175 |
| The hand-off tests leave nothing behind in the other two plugins' data | each removes at its end what it made (`tests/leftovers.php`) and checks it |
| This plugin writes only to its own tables | `tests/site.php` and `tests/laboratory.php` look at every statement they send that writes: all go to `wp_sma_` tables. `tests/clicks.mjs` checks at its end that decisions, everyday words and settings are as it found them |

Test results, on the code as it is now (2026-12-14):

| Test | Result |
|---|---|
| `tests/unit.php` | 239 of 239 |
| `tests/laboratory.php` | 124 of 124 |
| `tests/site.php` (quick scans) | 94 of 94 |
| `tests/hierarchy.php` | 113 of 113 |
| `tests/discovery-tree-handoff.php` (the real Discovery plugin, 1.3.0; three drafts of its own made and removed beside the real data; draft, removed and made again) | 17 of 17 |
| `tests/clicks-hierarchy.mjs` (the tab, in Edge, as `smtest_historian`, on a line of its own) | 45 of 45 |
| `tests/clicks-rule-note.mjs` | 4 of 4 |
| `tests/clicks.mjs` | 965 of 965 |
| `tests/clicks-send.mjs --send` | 61 of 61 |
| `tests/taxonomy-handoff.php`, `tests/discovery-handoff.php` | 16 of 16 each |
| `npm run build` in `admin/` | type check and build without a message |
| All of the above | run on 2026-12-13 against the published hierarchy (26 collections, 45 approvals); the state line before and after is the same except the number of the newest full scan |

`tests/site.php` counts posts, terms and term links before and after. While another
session files memories or opens the dashboard at the same moment, that check and the ones
that compare two scans can fail for a change that is not this plugin's; the line then
says which part differs (on 2026-12-09: 100 term links more after the test than before
it). Run again while the others were quiet, it passed whole.

## What the screens leave to a person

- **There is no scan of only what is new.** Every count depends on every memory, so each
  scan reads the whole archive. The Scan tab says so.
- **The reports cannot be sorted by a column.** Each has one fixed order, said in its
  first lines.
- **A draft collection is made one card at a time.** It has to be finished by hand in the
  Discovery plugin.
- **A scan runs only while its page is open.** Closed or stopped, it waits; the other tabs
  and the Laboratory say so and what to press.

## Who may send what

A Historian approves every line. What is then sent is decided by the plugin that takes it:

| Line | A Historian | An Administrator or a Manager |
|---|---|---|
| A subject | sent on as a candidate entry | sent on |
| A rule | stays **Approved**; the page says "You may not change classification rules." and that a person who may can send it on from this line | sent on as a draft rule |
| A card, **Create draft discovery collection** | stays **Approved**; the page says "You may not make discovery collections." and the same | the draft collection is made |

Shown by `tests/clicks-send.mjs --send`.

## The candidate an approved subject covers

Clicked in the real dashboard by the master architect's own walkthrough on 2026-12-10
(66 of 66): the dictionary's subject was approved, the scan run, **Approve** and **Create
draft discovery collection** pressed on the covered candidate "National Jamboree", the
draft published and looked at as a visitor. That walkthrough is where the card text of
decision A-43 was seen. This plugin's own sending click-through clicks the case by itself
when the scan it starts has a covered candidate; the dictionary has no approved subject
at rest, so it has not. With a stand-in dictionary the case is tested
(`tests/laboratory.php`).

## Not built

- **Connect to existing collection** (roadmap D7): the contract, section 6.2, has no
  method for it.

## What was written, and where

### By this plugin, in its own tables and settings

- Twelve tables: `wp_sma_filings`, `wp_sma_coverage` (filled by a scan), `wp_sma_manual` (0 rows), `wp_sma_runs`, `wp_sma_documents`, `wp_sma_terms`, `wp_sma_term_documents`,
  `wp_sma_cooccurrence`, `wp_sma_subject_values`, `wp_sma_recommendations` (the newest three
  finished scans; older scans are removed), `wp_sma_decisions` (0 rows) and
  `wp_sma_everyday_words` (0 rows). The tests put back the decisions and everyday words
  that were there before them, which was none.
- Option `sma_db_version` = `4`.
- Option `sma_settings`: not there. The click-through saves the numbers and then
  removes the option again, as it found it.
- `active_plugins`: this plugin's line (unchanged since step A1).
- No post, post setting, term, term link, user, user setting or role.

The newest finished scan on the test site is a full scan, run from the command line on
2026-12-11 after the tests. No line of the hierarchy is decided and no recommendation was
written by hand: the tests put back what was there before them, which was none.

### In the other two plugins' data: nothing

`tests/leftovers.php` says "nothing" (2026-12-10, after the sending click-through, the
two hand-off tests and the hand-off test for the card text): no collection with the test title, and no dictionary entry or rule
whose key begins `sma-test-`. The click-through `tests/clicks.mjs` cannot send. The
sending click-through removed the four candidate entries, four draft rules and one draft
collection it made, and its eleven decisions.

`tests/leftovers.php` is the one file of this plugin that names tables of the Taxonomy
plugin. It is a test file; nothing under `src/` does. It works only on an address ending
in `.ddev.site`. It removes the hand-off tests' data (decision A-29) and what the sending
click-through made (decision A-36), each under conditions that fit only that test's own
data.

Opening a memory's edit screen, which the click-through does once for each signed-in
user, makes WordPress mark that memory as "being edited" for a few minutes, as for any
person who opens it.

## The recommended hierarchy on the test site

From the newest full scan: 2,050 memories read, 2,030 of them public. 45 lines are
recommended, 7 have not enough yet, none waits for the list of names, 1 has data that is
missing, and 8 words were seen often and are not recommended. Names on record, from
Discovery: 2,323 councils (324 with memories), 3,552 camps (187), 1,003 lodges (249).
Discovery reaches memories through names on record, so it counts 1,719 for councils where
1,721 carry a council term, and 1,108 for camps where 1,144 carry a camp term (34 of the
difference are the term `test_635`). Numbers are distinct public
memories; "+n" is the passing mentions counted apart.

| Line | Verdict | Memories |
|---|---|---|
| **Council, District and Troop Memories** (published, 6877) | recommended | 1,731 |
| Council Memories (cards) | recommended | 1,721 |
| Councils by State (51 groups) | recommended | 1,719 |
| Council Awards and Recognition | recommended | 78 (+400) |
| Councils by Historical Period (12 decades; they share most memories, and the line says so) | recommended | 1,719 through names on record |
| Active and Former Councils (Active today 193 councils, 659; No longer active 131, 1,200) | recommended | 1,719 through names on record |
| Council Mergers | not enough yet | 2 (+116) |
| Troop and Unit Memories | recommended | 68 (+484) |
| Camporees and Local Events | recommended | 18 (+156) |
| District Memories | not enough yet | 4 (+318) |
| **Order of the Arrow** (published, 6881) | recommended | 1,457 |
| Lodge Memories (names in groups by state) | recommended | 1,455 |
| Insignia and Memorabilia | recommended | 438 |
| Order of the Arrow Awards and Recognition | recommended | 52 (+404) |
| Conclaves | recommended | 47 (+273) |
| National Conferences | recommended | 20 (+194) |
| Sections and Regions | recommended | 12 (+326) |
| Lodge Histories and Mergers | not enough yet | 3 (+131) |
| Chapters | data that is missing | 0 (+322) |
| **Summer Camp Memories** (published, 6876) | recommended | 1,144 |
| Camps by State (25 groups) | recommended | 1,143 |
| Camp Memorabilia | recommended | 505 |
| Camp Staff Memories | recommended | 134 (+106) |
| Camp Publications | recommended | 71 (+13) |
| Camp Traditions | recommended | 16 (+107) |
| Active and Historical Scout Camps (Active today 20 camps, 114; No longer active 167, 1,002) | recommended | 1,108 through names on record |
| **National Jamborees** (published as "National Jamboree", 7400; the editions of an event) | recommended | 123 (+21) |
| 19 editions, 1935 to 2013 | recommended | 5 to 47 each |
| 2017, 2021, 2023 and 2026 National Jamboree | not enough yet | 0 each |

Seen often, not recommended: Uniforms 200, Council History 68, Fisher Collection 55,
Camps 52, Anniversary 46, Newspapers 44, Book 38, Wood 28.

281 public memories carry no council, camp or lodge; 13 of them would be found under a
recommended line and 268 under none.

A quick scan reads no PDF text and keeps fewer rare phrases, so a few lines count one or
two memories fewer after a quick scan; the tab says so and asks for a full scan.

The single candidates of the same scan: 400 `discovery_card`, 239 `subject`, 125
`taxonomy_term`, 364 `classification_rule`, all not decided.

## Waiting on the master architect

1. A Historian cannot send a rule or make a draft collection (see "Who may send what").
   If a Historian should, that is for the Taxonomy and Discovery plugins to allow.
2. "Connect to existing collection" needs a method in contract section 6.2, or the roadmap
   should drop it.
3. The signed-in browser helper fetches every file of a page through node. Now and then
   the web server drops one of those connections ("socket hang up"), and the browser
   driver can then throw from inside itself (`captureSecurityDetails`, reading
   `valid_from` of a connection that is gone), which ends a test that does not catch it.
   This plugin's click-through loads such a page again and looks again, and never excuses
   a file or an address of this plugin. A retry inside the helper would serve every
   session.
4. The contract has no method to take a proposed entry, a proposed rule or a draft
   collection back. Until it has one, a test that tidies up must reach into the Taxonomy
   plugin's tables (`tests/leftovers.php`).
5. The owner must let git see the folder `wp-content/plugins/scouting-memories-analysis`.
6. Settled on 2026-12-11: Discovery (0.5.0) keeps a lodge, camp, council or state term
   that exists as the source of a draft, so the page of one name is made with its term.
7. Approving a line that needs a new subject sends a candidate entry and a draft rule to
   the real dictionary. That press was not made in the browser against the real Taxonomy
   plugin (other sessions work in the dictionary); it is tested with a stand-in, and it
   uses the sender the sending click-through covers.

## Found in the data (nothing was changed)

- New York has two State terms: `NY` and `336`. Twelve State terms have a number as their
  name. The pages show such a term under the name from the index ("State: New York").
- There are terms named `none` in `lodge` and `camp`.
- The Camp term `test_635` is on 34 public memories and stands for no camp of the index.
  Two Camp terms are named `[""]` and `["Camp Bob Garland"]` (one memory each). The State
  terms `AS` (10) and `ME` (3), one Council term and seven Lodge terms stand for no record
  of the index. Connecticut has two State terms, `311` and `CT`. All are listed in the
  report **Data to look at**.
- 1,376 public memories carry a start year and an end year more than three decades apart,
  so they fit no single period; 268 carry no year.
- A single word out of a name in the index ("russell", "lodge", "camp") is not marked as
  known, so such words stand at the top of **Unknown terminology**; the choice **Two words
  or more** leaves them out.

## The approvals on the test site (step C5, 2026-12-12)

All 45 recommended lines of full scan 230 are approved, by clicking as `smtest_historian`
(`tests/approve-hierarchy.mjs`; it is not a test and leaves the approvals in place).
**Create the draft collections** was pressed by clicking as `smtest_admin`
(`tests/create-drafts.mjs`): 22 drafts, ids 7999 to 8020, nothing published. The button is
offered only to a person who may manage discovery collections (`edit_sm_collections`, shared
contract section 13); a historian sees "The approved lines wait for an administrator, who
makes the draft collections here." The 19 jamboree editions get no draft: collection 7400
shows them already.

- Nine subjects are in the historical dictionary as candidate entries.
- No rule is there: a historian may add subjects but not rules, and the dictionary answered
  "You may not change classification rules." for all ten. The ten lines show **Propose its
  subject and rule to the historical dictionary** to a person who may add rules.
- "Council Awards and Recognition" (81 memories, any council) and "Order of the Arrow Awards
  and Recognition" (52, any lodge) list one shared subject, `awards-and-recognition`
  ("Awards and Recognition", domain `awards`). It is not proposed yet: the master architect
  says when. The rules are made on Historical Dictionaries by an administrator or a manager;
  the line says so (`tests/clicks-rule-note.mjs`).

## The decisions table was rebuilt on 2026-12-13

On 2026-12-13 a first version of `tests/keep-state.php` emptied `wp_sma_decisions` (64 rows) on the test site. The 64 rows were written again the same day from the recorded state. Plainly:

- `decided_at` on all 64 rebuilt rows is the time of the rebuild (2026-12-13 01:52:00 UTC; the National Jamboree card carries 2026-12-10 00:00:00), not the time the person pressed the button.
- `decided_by` is smtest_admin (103) on the 22 hierarchy rows that were sent on, as that user pressed **Create the draft collections**, and on the National Jamboree card; it is smtest_historian (99) on the other 41.
- `title` was taken from the titles of the lines.
- Type, key, status and the number of each collection are as before.

`tests/keep-state.php` now refuses to keep unless it read every row and refuses to put back from a file that is not marked complete.

## What a screen says about a collection is read when it is shown (2026-12-13)

The tab **Recommended hierarchy** and the line **A discovery card** ask Scouting Memories Discovery what each collection is at the moment they are shown: **Published**, **Draft, not published yet** or **Its collection was removed**. The count line reads, for example, **22 collections made: 22 published.** A line whose collection was removed offers **Make its collection again**. **Where it went** for a subject asks the historical dictionary whether the entry is a candidate or approved now. The shared contract has no way to ask what a rule is today, so the rule's line says it was sent as a draft and where its state is shown. Class: `Domain/Recommendation/CollectionState`; read through `DiscoveryCollections::state_of()`.

## Subject lines corrected (2026-12-14)

| Line | Scan before | Scan now | Card |
|---|---|---|---|
| Camp Publications | 71 | 5 | 5 |
| Camp Traditions | 16 | 4 | 4 |
| Sections and Regions | 12 | 47 | 39 (8 not filed) |
| Troop and Unit Memories | 68 | 67 | 60 (7 not filed) |
| Lodge Histories and Mergers | 3 | 245 | no collection; recommended now, nobody has decided it |
| Council Mergers | 2 | 2 (both about councils) | no collection |
| Camporees and Local Events | 18 | 19 | 18 (a title that says "Campree") |
| National Conferences | 20 | 21 | 20 (the 1992 conference mug) |

The other subject lines kept their numbers, equal to their cards. 20 lines stay in the tree
though the scan found fewer than five memories: Camp Traditions (published) and the 19
approved jamboree editions. Decision A-52.

## Overlap with published collections (2026-12-14)

Both tabs compare with the same memories, those the collection shows visitors (decision
A-53). After the filings of 2026-12-14 (467 links) these numbers of the scan and the card are the
same: Sections and Regions 47, Troop and Unit Memories 67, Camporees 19, National Conferences
21. 50 memories are filed under Sections and Regions; three of them (5095, 5099, 6765) carry no
lodge, and the collection lists only memories with a lodge.

## No card for a single name (2026-12-15)

The lines General Herkimer Council, Kamargo Lodge and Camp Russell are no longer recommended
(decision A-54). Their collections 8000, 8008 and 8014 were set back to draft by Session 0;
their old decisions stay in the table and are not shown.
