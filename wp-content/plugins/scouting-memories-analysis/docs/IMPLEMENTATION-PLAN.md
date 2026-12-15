# Scouting Memories Analysis: implementation plan

Goal: this plugin works out **which collections and sub-collections should exist, from
what the archive really holds**. A historian approves or adds his own. The Taxonomy plugin
supplies the tagging that fills them; the Discovery plugin shows what is configured. The
plugin reads the site and writes only its own tables. No AI.

Version after this plan: **0.5.0**, contract **1.3.0**, schema `sma_db_version` 4.
The brief this plan follows, word for word:
`E:\WEB\docs\historical-discovery-system\corrections\SESSION-3-ANALYSIS.md`.

What exists and stays as it is: the scan and its stages, the reports, the Card Discovery
Laboratory with its tab of single candidates, the hand-offs to Taxonomy and Discovery, and
every test. See `README.md` and `docs/STATUS.md`.

## Step 1. Coverage: what the archive really holds (roadmap C3.1)

### 1.1 What each memory is filed under (table `sma_filings`)

- Written by the stage that already reads each memory's terms (`TypedFieldsStage`), 25
  memories a step at most, with the same place marker, so a scan can stop and go on. A row
  is written again without harm when a step is repeated.
- One row per memory and term: `run_id`, `post_id`, `kind` (`category`, `state`, `council`,
  `camp`, `lodge`, `sm_subject`, `decade`), `slug` (the term's own slug) and `name_key` (the
  name the rows are counted under: for a state its two letters, so "336" and "NY" are one
  New York; otherwise the slug). A term named "none" is no term.
- Decades come from the memory's start and end year. A memory is counted in each decade its
  years touch, three at most (setting `max_decades` in the configuration); a memory whose
  years span more is counted under "several periods"; one with no year under "no year".
- Class: `Infrastructure\WordPress\FilingStore` (write, and read the sets of memories).
  Domain: `Domain\Coverage\Decades` (years to decades).

### 1.2 Coverage per name (table `sma_coverage`)

- A new stage `CoverageStage` after the phrases are counted: 50 names a step, place kept
  in `stage_cursor`.
- For every council, camp, lodge and state term a public memory carries, and every approved
  subject: `public_documents` (distinct public memories that are ABOUT it), that number
  split by archival category, by decade and by state, `passing_documents` (public memories
  that only mention it), the share of its kind, and the term slugs counted together.
- **About** and **passing mention** (contract 5.5, version 1.3.0), in one class,
  `Domain\Coverage\Aboutness`: a memory is about a subject when the subject is in its title
  or Subject field, or the memory carries a term for it. Found only in the description, the
  excerpt or the PDF text it is a passing mention, counted apart. A carried council, camp,
  lodge or state term is "about" that place.
- For an approved subject both are added up: the memories that carry its term, and the
  memories whose title or Subject field holds one of its names (the phrases the vocabulary
  stage marked with its key).
- Classes: `Application\Scan\Stage\CoverageStage`, `Infrastructure\WordPress\CoverageStore`,
  `Domain\Coverage\Breakdown`.

### 1.3 Sets of memories and their overlap

- `Domain\Coverage\MemorySets` (no WordPress): the number shared by two sets, the share
  (shared / in either), and for a list of sets the number of distinct memories across them,
  so no memory is counted twice in a total.
- `Application\Coverage\SetResolver` turns a description of a set into the public memories
  in it, from this plugin's own tables: a term, any term of a taxonomy, the conditions of
  contract 5.6 (`source.terms`, `match`, `source.conditions` with slug `*`), and a list of
  phrases (about, and passing).
- Used for: two candidates, sibling cards, a candidate and a published collection.

### 1.4 Names on record, kept apart from content

- `Infrastructure\Integration\DiscoveryRegistry` asks the Discovery plugin's
  `entity_sources()` (contract 6.2, version 1.3.0) for `total`, `with_public_documents`
  and the ways names can be grouped. When Discovery does not offer it: "not known yet",
  never a guess.
- Wording everywhere: "2,323 councils are on record; 325 of them have at least one public
  memory." The number on record is never a reason for a recommendation and never part of a
  score.

### 1.5 Concentration

- The report **Coverage by name** says it when one name holds a large share of the memories
  of its kind (setting `concentration_share`, default 0.25). That is a sentence only: a
  single name is never recommended as a card of its own (decision A-54).

### 1.6 Two reports on the page Archive Analysis

- **Coverage by name**: choose Councils, Camps, Lodges, States or Approved subjects; per
  name the distinct public memories, the split by category, decade and state, and passing
  mentions; above the table the line about names on record. CSV as the other reports.
- **Data to look at** (a report only; nothing is changed): one name held as two terms
  (New York as "336" and "NY"), a term that stands for no single record of the index
  ("test_635"), a term named "none", a memory whose term and setting disagree (count, with a
  link to the existing report), public memories with no council, camp or lodge, a memory
  with years but no state.

## Step 2. The recommended hierarchy (roadmap C3.2)

### 2.1 What is examined (configuration, never a class)

- `config/hierarchy-candidates.php`: the four primary cards the owner named and every child
  he named for them. Each child says how it is examined:
  `names` (the councils, camps or lodges that have memories), `grouping` (names by state or
  by period), `terms` (memories that meet conditions on terms they already carry),
  `phrases` (a topical subject: words that name it, words that rule it out, optionally only
  among memories of a kind), `series` (an approved subject and the approved subjects under
  it), `registry_fact` (a fact only the index could hold: active or former, mergers).
- `config/analysis-configuration.php`, key `hierarchy`: **Smallest sub-collection** (5),
  the share from which two siblings are flagged as much the same (0.6), the share from which
  one name "holds a large share" in the report (0.25), how many supporting memories are shown (20).
- **Smallest sub-collection** is a third number on the tab **Settings**.

### 2.2 How a recommendation is reached (deterministic, shown on the screen)

`Application\Hierarchy\HierarchyBuilder`, with one small class per rule in
`Domain\Hierarchy`:

1. Evidence is distinct public memories that are about the subject. Never word frequency
   alone, never the size of a registry.
2. `Verdict`: a child is **recommended** when it narrows its parent and holds at least the
   smallest sub-collection; below that it is listed under **Not enough yet** with its
   number; when the site holds nothing to work it out from, it is listed under **Data that
   is missing** with one plain sentence per missing thing.
3. `GroupingRule`: a grouping is recommended only when Discovery's `entity_sources()` lists
   the method for the source, or the memories themselves carry the terms (state, years),
   and only when it gives at least two groups.
4. `SiblingOverlap`: a sibling that shares most of its memories with another is flagged,
   not dropped.
5. A single name (one council, camp or lodge) is never a line of its own, however many
   memories it holds: it is reached through its group or the General Index (A-54).
6. `PresentationChooser` (contract 5.8): sub-collections → `navigation_grid`; names with a
   grouping → `grouped_directory`; editions of an approved event → `event_series`; memories
   defined by terms or conditions → `content_listing`; a parent with children and memories
   of its own → `mixed_collection`. Never `alphabetical_directory` for a primary card.
7. A sub-collection that needs no new tagging is recommended with conditions on terms the
   memories already carry (`source.conditions`). One that needs a subject nobody approved
   is recommended together with the dictionary entry and the rule it needs; the screen says
   for each whether it is approved, proposed or not yet asked.
8. Also recommended: what the scan found by itself (the strongest single candidates that no
   configured child covers), on the same evidence.
9. `Unplaced`: the public memories with no council, camp or lodge are accounted for: what
   they are about (category, decade, the subjects and phrases in their titles and Subject
   fields) and under which recommendations they would be found.

### 2.3 Where it is kept

- A new last-but-one stage `HierarchyStage` writes the tree into `sma_recommendations` with
  the type `hierarchy` (given out as `discovery_card` by the API, contract 5.5 with a 5.6
  proposal, `origin`, `missing_data`, and the 1.3.0 `signals`). The single candidates keep
  their own types, so every existing list and count stays as it is.
- A decision is kept across scans in `sma_decisions`, by the node's key.
- Recommendations a historian wrote by hand are kept in `sma_manual` and added to the tree
  of every scan, with fresh numbers.

### 2.4 The tab **Recommended hierarchy** (Vue, in the Card Discovery Laboratory)

- The tree: primary cards, sub-collections, groupings; **Not enough yet** and **Data that
  is missing** under each parent; **Also found by the scan**; **Memories with no council,
  camp or lodge**.
- For the chosen line: how it would be shown, in plain words; distinct public memories;
  passing mentions apart; up to 20 supporting memories a person can open; overlap with
  published collections and with its siblings; what it needs from the dictionary and how
  far that is; **Data that is missing**; names on record apart from names with memories.
- A fold-out **How a recommendation is reached** with the rules of 2.2.

## Step 3. Decisions and hand-offs (roadmap C3.3)

- Per line: **Approve**, **Not now**, and taking either back. On the tab: **Add a
  recommendation of my own** (title, where it sits, how it is shown, what it lists;
  `origin` `manual`) and **Remove** for one that was not sent. Every press is answered in
  this plugin's own message element on the page.
- An approved line that needs a subject: `propose_entry` and `propose_rule` as today
  (`RecommendationSender`). For a topical subject the entry carries the plural and singular
  as other names and the words that rule it out.
- **Create the draft collections**: every approved collection line goes to Discovery's
  `create_draft_collection` with the 1.3.0 fields, parents first, each child with its
  parent's `collection_id`. Drafts only. The message tells the person to read each draft
  before publishing. A line whose parent is not approved waits, and the message says so.
- Classes: `Application\Hierarchy\HierarchyDecisions`, `Application\Hierarchy\DraftTree`
  (the order, parents first), `Application\Hierarchy\ManualRecommendations`,
  `Infrastructure\WordPress\ManualStore`, routes in `LaboratoryController`.
- `SMA_CONTRACT` becomes `'1.3.0'`; the API gives `origin`, `missing_data`,
  `registry_total` and `registry_with_documents`; `public_documents` counts memories that
  are about the subject and `secondary_documents` the passing mentions.

## Step 4. Checks

- Every existing suite keeps passing: `tests/unit.php`, `tests/laboratory.php`,
  `tests/site.php`, both hand-off tests, `tests/clicks.mjs`, `tests/clicks-send.mjs`. The
  quick ones are run while building; the long browser runs only when the master architect
  says so.
- `tests/unit.php`: decades, about against passing mention, overlap and the no-double-count
  total, each rule of 2.2, the order parents first.
- A new `tests/hierarchy.php` (inside WordPress, one quick scan): coverage numbers against
  memories counted by hand for three names of each kind; about against passing mention on
  real phrases; overlap of two sets and the distinct total; the four examples examined; a
  manual recommendation; the tree made parents first against a stand-in with the contract's
  1.3.0 shape; a fingerprint of WordPress outside this plugin's tables, before and after.
- A new `tests/clicks-hierarchy.mjs` (signed-in browser, the shared helper): open the tab,
  approve, take back, add my own, press "Create the draft collections", remove it;
  pictures at 1440 and 1024 wide, looked at. It approves only lines that need no new
  subject, so nothing reaches the historical dictionary.
- The guide page, `README.md`, `docs/STATUS.md` and `docs/ARCHITECTURAL-DECISIONS.md` say
  what is built.

## Waiting on others

- **Connect to existing collection** (roadmap D7): the contract has no method for it.
