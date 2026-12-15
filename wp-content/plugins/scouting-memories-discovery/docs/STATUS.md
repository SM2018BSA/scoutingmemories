# Scouting Memories Discovery: status

Version 0.5.0. Contract followed: 1.3.0. Roadmap steps D1 to D6 are built, and the
corrective work C2.1 to C2.6 of 2026-12-11 (the plugin as the navigation and presentation
engine: seven ways of showing a collection, names in groups, content first, the complete
lists in the General Index, the 1.3.0 API, no starter button).
Last written 2026-12-11.

The quick checks: `node tests/run-all.mjs --quick` (from the plugin's folder). The last run,
on 2026-12-11 on the test site `https://sm-forms.ddev.site` (version 0.5.0), ended with
**The quick checks passed**: 363 checks inside WordPress (2026-12-12); 50 page and browser checks
(classes, slice, pages, states, browser, modes), none left out.

The long click-through (`tests/clicks.test.mjs`), rewritten for the new settings, was run on
2026-12-12 on version 0.5.0: 11 of 11 passed. (One thing in the test itself was mended
first: it now scrolls down to the box **Card preview**, whose frame loads only when it comes
into view, because the edit screen is longer than it was.)

## Works, and the test that shows it

| Step | What | Test |
|---|---|---|
| first path | Explore → Order of the Arrow (its states) → find Mikanakawa Lodge → History → a memory opens; "not found" addresses; older pages still answer | `tests/slice.test.mjs` (7 of 7) |
| by state (0.4.0) | The lists of councils, lodges and camps: the first page shows one card for each state with memories and no lodge, camp or council at all; the numbers on the cards add up to what the index holds, counted apart from the plugin (`tests/index-facts.php`); **State not recorded** last when there is one; the line under the heading; the card on the Explore page | `tests/inside.test.php` (D7), `tests/states.test.mjs` |
| by state (0.4.0) | One state's page for each list: heading, trail, only the ones with memories, the A to Z row and page links only on a long list, the line with **Show them too**, the whole state with **Leave them out** leading back; a state with nothing saved yet; "not found" for a state the list does not have, a state with a category after it, a state on another kind of collection | `tests/inside.test.php` (D7), `tests/states.test.mjs` |
| by state (0.4.0) | A search from the first page finds a name in any state, names each card's state, leaves out the ones with no memories and offers them; the trail's last step **Search**; what is typed is never printed back as code | `tests/states.test.mjs`, `tests/inside.test.php` (D7) |
| by state (0.4.0) | **Part of this council**: on a council that has a lodge and a camp with memories, exactly those, each opening its own page in the list of lodges or camps; absent on a council that has none, on a lodge's page and on a category page; a type with no published list is left out; a camp that names several councils is under each | `tests/inside.test.php` (D7), `tests/states.test.mjs` |
| by state (0.4.0; the two switches are read only for older collections since 0.5.0) | The two switches **Open the list by state** and **Leave out the ones with no memories**: on when nothing is stored; each off and on again on a test list (put back as made); pressed on the edit screen in a browser, saved, and the public page follows each time | `tests/inside.test.php` (D7), `tests/states.test.mjs` (a list made with both off), `tests/clicks.test.mjs` |
| by state (0.4.0) | The same pages as a visitor who is not signed in, on a phone (390) and a desktop (1280): no accessibility fault, no sideways scroll, nothing cut off, no state's name broken in the middle of a word | `tests/browser.test.mjs`; pictures at 390 in `tests/shots/` from `tests/clicks.test.mjs` |
| D1 | A list of the terms under a term: Explore → the list → a term → six categories → a category → a memory opens; the path of links at the top; addresses that must answer "not found" | `tests/pages.test.mjs` |
| D1 | Real historical subjects (`sm_subject`): listed by name with the subjects under them; a subject's own page and its category pages answer; memories waiting for review are neither counted nor listed | `tests/pages.test.mjs`, "Real historical subjects" (runs only while the site holds a subject; last ran 2026-12-09); the whole-system test, below |
| D2 | Subjects are offered in **Categories to show** and **List the subjects under**; both pickers search as you type; a taxonomy with more than 300 terms is never loaded whole; a person who is not signed in, or sends a wrong key, gets no names | `tests/inside.test.php` (D2), `tests/browser.test.mjs` (through the dashboard's own door) |
| D3 | Counts are remembered for a day at most and forgotten when a subject link changes (`sm_taxonomy_assignments_changed`), a memory's terms change, a memory is published, unpublished, edited or deleted, a collection or its settings are saved, or the tree is saved; `sm_discovery_counts_invalidated` fires | `tests/inside.test.php` (D3) |
| D4 | `sm_discovery_api` answers as contract 6.2; `create_draft_collection` only ever makes a draft, placed last, refuses a twin, and answers `skipped_terms` as `{ taxonomy, slug }` pairs (an empty list when nothing was left out); `SMD_CONTRACT` is `1.2.0` and is reported; `sm_taxonomy_collection_post_ids` answers for a collection and leaves other values alone | `tests/inside.test.php` (D4) |
| D4, contract 1.2.0 | A recommended list of subjects that names one subject becomes a draft whose **List the subjects under** is that subject, with **Leave out subjects with no memories yet** switched on (decision D-20); `collections()` gives it back with that one subject as its source; a subject that is not on the site leaves the draft with no subject chosen and is named in `skipped_terms`, and is not made | `tests/inside.test.php` (D4). The term that stands in for the subject is the category History: the site holds no subject and the tests make no term |
| D5 | General index at `/explore/index/`: collections, lodges, camps, councils and subjects by letter, no draft; every letter link leads somewhere | `tests/pages.test.mjs`, `tests/inside.test.php` |
| D5 | Card preview: shown to a person who may edit the collection, drafts too, refused (403) to a visitor | `tests/pages.test.mjs`, `tests/browser.test.mjs` |
| D5 | Collection Tree: rules (missing or unknown collection, a collection under itself, a circle, too many levels, two with one address name), a move saved in a browser and put back, only `post_parent` and `menu_order` written, no other collection renumbered, the message shows on the page; dragging (before, inside) and **Put everything back** | `tests/inside.test.php` (D5), `tests/browser.test.mjs` |
| D5 | Card groups: `[sm_discovery group="primary"]` and `group="secondary"` | `tests/inside.test.php` |
| D6 | One menu **Scouting Memories**: this plugin's four entries right after Dashboard, Diagnostics and Settings last, nothing twice; its parts on Dashboard, Diagnostics and Settings; the old Status address leads to Diagnostics | `tests/browser.test.mjs` |
| screens | **Discovery Collections**: the list and **Add Collection**; the edit screen is WordPress's plain one with the boxes **What is inside**, **The card**, **List of memories**, **Card preview**, **Publish**, **Its place among the cards**, **Card picture**; for each of the five kinds only its own settings show | `tests/clicks.test.mjs` (in a signed-in browser) |
| screens | A new card: title, card text, page text, **Categories to show** (search as you type), the match rule, small line, button words, the number switched off, card group, memories per page, order; **Save Draft** (a visitor gets "not found"), the **Card preview** box, **Preview**, the address word changed, **Publish**; then the Explore page, the card's page and a category's list as a visitor who is not signed in: six on a page, by title from A to Z | `tests/clicks.test.mjs` |
| screens | **Update** for each kind: the six category cards off (the memories listed on the page itself), a list of lodges (by state; its two switches off and on again), a list of the subjects under a chosen one (top level; **Leave out subjects with no memories yet** off and on), memories picked by hand (exactly the two picked are listed) | `tests/clicks.test.mjs` |
| screens | A card placed under another with **Parent** and **Order**; back to a draft (**Status** → **Edit** → **Draft** → **OK** → **Update**); **Move to Trash**; **Restore**; **Delete Permanently**; each answer in the plugin's own words, on the page | `tests/clicks.test.mjs` |
| D4, plain text (2026-12-10) | A recommended draft's title and card text are stored as the characters a visitor reads: an entity such as `&quot;` or `&amp;` becomes its character, a tag is taken out (also one written with entities, and a script with what is inside it), and a lone `"`, `&`, `'` or `<` stays as it is. The card and the **Card text** field print that text escaped once, so a quotation mark shows as a quotation mark in both and no tag of the text reaches the page; a card text stored the old way (with `&quot;`) shows right too. The draft's edit screen asks the person to read the card title and the card text before publishing, and stops asking once it is published | `tests/inside.test.php` (D6, 12 checks); in a browser: `tests/clicks.test.mjs` (the recommended draft) |
| screens | A draft made by `create_draft_collection` (a list of subjects; the category History stands in for the subject) opens with the picker showing it and the leave-out switch on, and **Publish** works with no other change | `tests/clicks.test.mjs` |
| screens | **Collection Tree**: **Move under the one above** and save, **Move out one level** and save, the "Nothing was saved" message when a collection was added meanwhile, **Put everything back**; **Collection Preview**; **General Index** and its public page; Diagnostics through the old Status address; **Add the starter collections** with all six there ("added: 0 … left as they are: 6", none changed); the Dashboard part and its three buttons | `tests/clicks.test.mjs` |
| screens | The test historian is shown none of the four menu entries and is refused at every address (the list, Add, a collection's edit screen, the tree, the preview page, the index screen, the card preview), is not shown the starter button, and gets 403 when the two buttons' addresses are sent to directly; a published collection's public page opens | `tests/clicks.test.mjs` |
| screens | Pictures of the nine dashboard screens at 1440 and 1024 pixels wide and of the public pages at 390, in `tests/shots/`: none scrolls sideways, nothing of the plugin's runs past its space; looked at by eye on 2026-12-08 | `tests/clicks.test.mjs` |
| all | No accessibility fault (axe) and no sideways scroll on the new public pages at 390 and 1280 pixels, on the card preview, and on the tree | `tests/browser.test.mjs` |
| all | Every class the public templates use is in the theme's stylesheet (no stylesheet rebuild was needed) | `tests/classes.test.mjs` |
| all | Nothing that already existed changes: a fingerprint before and after a whole test run differs only in a third-party cache (`aam_cache`) and WordPress's own timers | `tests/data-fingerprint.php`, `tests/compare-fingerprints.mjs` |

## Seen in the whole-system test of 2026-12-07 (run by Session 0)

All 16 steps passed, with the three plugins together and real subjects filed by the Taxonomy
plugin. The full record is document 08 of the plan for the whole system ("The run of
2026-12-07"). What it saw of this plugin:

- `/explore/national-jamborees/` listed the 19 Jamboree years that have public memories,
  each with the right count; the four years with none were not shown.
- A year (1937) showed its categories with their counts: History 50, Photographs 1,
  Memorabilia 1, the others "No memories yet".
- A category listed its memories over several pages (History over five), and a memory opened.
- A draft memory, a memory waiting for review and a memory limited to a role were filed
  under a subject and were never listed and never counted.
- The counts followed at once: a newly published memory (1937 went from 51 to 52), a role
  limit set and taken away, and a Rollback of the filing.
- With the plugin switched off, `/explore/` is not served and nothing else on the site
  changes; switched on again, everything is back.

This closes what was open before: a subject with public memories, walked to a memory.

In that run the draft collection was made by the Analysis plugin's press and then set by
hand to "a list of the subjects under National Jamborees". From contract 1.2.0 the
recommendation carries that itself (see the row "D4, contract 1.2.0" above); that path is
proven here with a stand-in term, and with a real subject sent by the Analysis plugin on
2026-12-10 in Session 0's walkthrough (see
`E:/WEB/docs/historical-discovery-system/08-INTEGRATION-TESTING.md`, "Clicked in a browser
from start to finish").

## Found by clicking, and mended (2026-12-08)

- The block editor kept the settings boxes in a folded drawer that could not be opened by a
  click. Collections now open on WordPress's plain edit screen.
- Every setting of every kind showed at once: ACF only hides a setting by another when both
  are in one box. The kind and its settings are now together in **What is inside**.
- The card text was a box far down the screen called "Excerpt". It is now **Card text**,
  right under the title, and the big box is headed **Text at the top of its page**.
- After a save WordPress said "Post published." in a toolbar panel. The page now says, where
  the person is looking, "The collection is published. Visitors can see it now." with a link
  to the page; the same for Save Draft, Update, Trash, Restore and Delete Permanently.
- **Parent** did not offer a draft collection. It now offers every collection not in the Trash.
- **Also keep to the categories of the collection it sits under** showed for a group of
  cards, which lists no memories. It now shows only for the kinds that do.
- Diagnostics named the other two plugins by folder. It now says Scouting Memories Analysis
  and Scouting Memories Taxonomy.

Why: decision D-21.

## Plain text in a recommended draft (2026-12-10, version 0.3.1)

Found by Session 0's walkthrough: a draft made from a recommendation kept `&quot;` in its
card text, and the **Card text** field showed those letters where the card showed a
quotation mark. The text arrived with the entity in it and was stored as it came.

- `Domain/Text/PlainText` (new) turns a given text into the characters themselves: no tag,
  no entity. `create_draft_collection` stores the title and the card text through it, and
  nothing is escaped before storing (contract 5.6; decision AD-25 of the system, D-22 here).
- The card and the **Card text** field read the card text through the same class and escape
  it once, where they print it. So a draft stored the old way shows right as well, and the
  first save from the screen stores it right.
- A draft made from a recommendation is marked (`_smd_from_recommendation`), and its edit
  screen says at the top, while it is a draft: "This draft was made from a recommendation.
  Read the card title and the card text before you publish it: visitors will read them
  exactly as they are written here."

## Conditions hold wherever memories are counted (2026-12-12)

A fault found by the Analysis session and mended the same day, still version 0.5.0:

- `public_count()` ignored `source.conditions`. It now applies them through the one
  place the pages use (`CollectionQueryService::with_conditions()`).
- A collection with "Only memories that have" rows and nothing else picked counted as
  having no source (its page and card said nothing). It now lists the public memories
  that meet its conditions, whether its kind is "categories" or "picked by hand". Rows
  that only say "has not" still find nothing on their own: never the whole archive.
- `public_count()` of a list of names (`entity_type`) now gives the number the list's
  own card and page say: the memories of the names on record, each once.

Checked by `tests/inside.test.php` with real terms: conditions only (two cases), a term
and any camp, "has not" (two cases), a subject and any council or camp; for each, the
number from `public_count()`, the memories the page lists, the number the page counts
and the card's number are the same as a plain WordPress question; the category cards
and the collection above keep to the conditions too. Quick checks on 2026-12-12:
348 checks inside WordPress, 50 page and browser checks, none failed. Pictures of the
22 draft collections' previews at 1440: `tests/shots/drafts/`.

## After the visitor walk-through (2026-12-12, later the same day)

The hierarchy is published on the test site (26 collections). Mended, still 0.5.0:

- A name's page (council, camp, lodge; reached through a state, a period, an
  active/former group, a search or the General Index) is always the six category cards
  with its facts and "Part of this council"; never one flat list (`NamePage`).
- A card's picture is a file that is on the disk (`Presentation/Frontend/CardPicture`):
  every size here = WordPress's own markup; otherwise the wanted size, the next larger,
  the full picture, the original (also found as the name without "-scaled" when the
  picture's record does not name it), then smaller sizes; no file = the letter tile.
- "Names in groups" and "A list of memories" show the collections placed under them as
  cards above the groups or the list, featured first.
- A card with no card text shows no sentence. Discovery never made one up: "See what
  has been saved about ..." is the Analysis plugin's setting `card_text`.

The tests now take, as "the list of councils / lodges / camps", the published list of
that kind in groups by state (the three starter collections are pages of cards now).
Checks on 2026-12-12: 363 inside WordPress, 50 page and browser checks, the long
click-through 11 of 11. Pictures of the mended pages: `tests/shots/walk/`.

## The corrective work (2026-12-11, version 0.5.0)

| Point | What is built | Test |
|---|---|---|
| C2.1 | One setting **How this collection is shown**, seven ways, one class each behind `PageChooser`; older collections read by contract 5.8's table; no A to Z list for a collection with no parent (not offered, forced save refused in plain words); a single card or a single name is passed over; the starter button and its code are gone | `tests/inside.test.php`, `tests/modes.test.mjs`, `tests/browser.test.mjs` |
| C2.2 | Names in groups by state, by decade, by active or not; only ways with two or more groups that have memories are offered; four orders; each group its own address, trail and working Back; a name's own page | `tests/inside.test.php`, `tests/modes.test.mjs`, `tests/states.test.mjs` |
| C2.3 | What has no public memory is left out unless set to show; the address still answers; "… more councils in Texas have nothing saved yet. Show them too" stays; every number is distinct public memories; a parent counts each memory once; counts are forgotten on the shared signals | `tests/inside.test.php`, `tests/modes.test.mjs` (a card's number against the memories its pages list) |
| C2.4 | Three conditions (has / has not), inherited to any depth; featured; link to the complete list; search box; the card preview and the page preview of a draft show real content and numbers, with the drafts under it | `tests/inside.test.php`, `tests/modes.test.mjs` |
| C2.5 | The General Index holds the complete lists by kind, with letters, search, pages and a filter by kind; "Nothing saved yet" on a name with no memory | `tests/inside.test.php`, `tests/pages.test.mjs`, `tests/modes.test.mjs` |
| 5.6 clarified | One lodge, camp, council or state as a source: a term that exists is kept (by the API and on the edit screen), the draft is that name's own page with the facts of its index record, `skipped_terms` holds only what is not on the site | `tests/inside.test.php` (one lodge, one council, one camp) |
| C2.6 | Contract 1.3.0: `presentation_modes()`, `entity_sources()`, `group_counts()`, the new fields of `create_draft_collection()`, `presentation` in `collections()`; a tree of drafts made parents first; refusals | `tests/inside.test.php` |

What the test site shows now (its collections were not edited; nothing is stored on them
for the new settings):

| Collection | Address | Way of showing | The line under its heading |
|---|---|---|---|
| Council, District and Troop Memories | `/explore/council-district-and-troop-memories/` | Names in groups, by state | 1,719 memories from 324 councils, in 43 states. |
| Order of the Arrow | `/explore/order-of-the-arrow/` | Names in groups, by state | 1,454 memories from 249 lodges, in 48 states. |
| Summer Camp Memories | `/explore/summer-camp-memories/` | Names in groups, by state | 1,108 memories from 187 camps, in 19 states. |
| National Jamboree | `/explore/national-jamboree/` | Editions of an event | (its years as cards) |

The index holds 2,323 councils, 1,003 lodges and 3,552 camps on record. The other four ways
of showing (a grid of cards, a list of memories, cards and memories together, one subject's
own page, an A to Z list) and the groups by decade and by active or not have no published
collection on the test site: they are shown by the test collections that
`tests/fixtures.php` makes and removes, and by the pictures `tests/shots/modes-*.png`
(every kind of page at 1440 and 390 wide, the edit screen, the refusal, the preview of a
tree of drafts). All were looked at by eye on 2026-12-11.

- A state's page: `/explore/council-district-and-troop-memories/state/texas/`.
- A name's page with **Part of this council**:
  `/explore/council-district-and-troop-memories/entity/council/2565/`.
- A complete list: `/explore/index/?smd_kind=council` (2,323 names, 49 pages).
- No new class was needed: every class used is in the theme's stylesheet
  (`tests/classes.test.mjs`).

## Not proven yet, and why

Nothing is open. (The one item that stood here, a list-of-subjects recommendation with a
real subject, was proven on 2026-12-10 in Session 0's walkthrough; see above.)

## Known limits

- A lodge, camp or council is under the state its Scouting Forms record names. 41 councils
  with memories name no state and are under **State not recorded**. That is mended in the
  index, not here.
- **Part of this council** shows the lodges and camps whose record names that council. One
  whose record names no council is not shown under any.
- A state's list, and a search in a list, is worked out on each view from the whole list of
  that type (3,552 camps at most); nothing is kept.

- On a subject's page that has both subjects under it and memories of its own, when the
  collection has "Show the six category cards" switched off, the list of subjects and the
  list of memories share one page number.
- A subject with no public memory shows as a card that is not a link, even when it has
  subjects under it (they have none either). Its address still answers.
- The general index is worked out on each view from the whole index of names (about 7,000
  on the test site). It keeps nothing of its own.
- In the API's `collections()`, a collection with nothing stored for the newer settings
  reports an empty `group_by`; that means "the first way the site offers" (by state).
- On the preview address of a draft, the search box of a page of names leaves the preview
  (a form cannot carry the draft's number in its address). The groups and names do work.
- On the edit screen, ACF's own pickers and switches have two accessibility findings of
  axe (the search-as-you-type box has no name of its own; the word on a switch is faint).
  They are ACF's, the same on every ACF screen of the site.
- The theme's main menu has fainter words than axe allows (contrast 3.83 against 4.5), on
  every page of the site, desktop width. It is the theme's, not this plugin's; the browser
  test reports it without counting it.
- PublishPress Capabilities gathers dashboard messages into its own toolbar panel. This
  plugin's answers (after a save on the edit screen, on the list of collections, **Save the
  tree**) are printed so that they stay on the page; its
  "ACF is switched off" notice goes to the panel like every other plugin's.
- The edit screen also shows three boxes of other plugins (**Hide Page and Post Title**,
  **Revisions**, **Content Permissions (Members)**). They are left alone; the guide says so.
- On the test site only, the card preview frame also shows the floating "Test role" box of
  the site's role-switching tool, because the frame holds a real page of the site. It is not
  this plugin's and is not on a site without that tool.
- The click-through adds two things to the shared signed-in browser's rules
  (`oneConnectionEach` in `tests/clicks.test.mjs`): every request goes on a connection of
  its own, and six requests go at a time. Without the first, Playwright 1.64 now and then
  throws an error of its own when it reuses a connection the test site has closed, and the
  whole file is marked failed although every check passed. Without the second, the test
  site leaves a file request unanswered now and then (all the files of a page are asked for
  at once). A request that is still left unanswered is counted apart and named in a line at
  the end; it is not held against the screens. Both can go when the shared helper does them.
- In the click-through's pictures the site's logos show as their text: the test browser may
  not leave this PC, and the pictures of the logos are kept on another host.

## What the click-through leaves behind

Nothing in the collections: every collection it makes (titles beginning "SMD Click") and
every unsaved "auto-draft" its browser opened is removed before and after a run, also after
a failed check. It writes no term, no term link and no memory. Two things of the test users
`smtest_admin` and `smtest_historian` do change, as they would for any person who opens
these screens: their own screen settings (WordPress remembers, per user, things like which
boxes are open), and a session for each run, which is ended when the run ends. The pictures
in `tests/shots/` are replaced on each run and should stay out of git.

## Blocked, and on whom

- Going online: the plugin folder is not seen by git and the control panel does not know
  it. The owner.
