# Scouting Memories Discovery

Version 0.5.0. Follows the shared contract version 1.3.0. One of three plugins in the
Scouting Memories Historical Discovery System (the other two are Scouting Memories Taxonomy
and Scouting Memories Analysis). The plan for all three, and the contract between them, is
in `E:\WEB\docs\historical-discovery-system\`.

This plugin is the navigation and presentation engine of the system. It draws what its
collections say: **Explore → a collection → a group, a name or a subject → a category → the
memories**, and a **General index** that holds the complete lists of every name on record.
It decides no hierarchy: which collections exist, and what sits under what, is set by a
person or proposed by the Analysis plugin as drafts. It adds on. It never changes a memory, a term, the index, a form or a user.

## What it adds

| What | Where it is kept | When |
|---|---|---|
| Collections (the cards) | Posts of the plugin's own type `sm_collection`, with their settings as post meta beginning `smd_` | When an administrator makes one, or accepts a recommendation in the Analysis plugin (that one is always made as a **draft**) |
| A collection's place in the tree | `post_parent` and `menu_order` of that collection, nothing else | When an administrator presses **Save the tree** |
| A note that its addresses are in place | Option `smd_rewrite_version` | Once, when the plugin is switched on or its addresses change |
| The `/explore/…` addresses | WordPress's own address list (option `rewrite_rules`, rebuilt by WordPress) | The same |
| Remembered counts | Transients `smd_count_<collection number>` and `smd_count_stamp`, kept one day at most | As pages are viewed; dropped the moment what they count changes |

Switching the plugin off removes the addresses and the note. It never deletes a collection.

## What it never does

- It never writes to a memory (post), its settings, its PDF text, a category, a subject, a
  State, Council, Camp or Lodge term, a link between a memory and a term, a Scouting Forms
  record, a role or a user.
- It keeps no copy of any memory, lodge, camp, council or subject. Every page is read from
  what the site already holds; only numbers ("12 memories") are remembered for a while.
- It shows only what the public may see: published memories, with no password, and not
  limited to a role by the Members plugin. A memory waiting for review is not shown, not
  counted and not hinted at.
- It makes no search index, runs no background job, calls no outside service and uses no AI.
- Nothing in it updates by itself.

`tests/data-fingerprint.php` proves it: take a fingerprint before and after, compare them
with `tests/compare-fingerprints.mjs`.

## What it needs

| Part | Needed for | Without it |
|---|---|---|
| WordPress 6.5 or newer, PHP 8.1 or newer | everything | the plugin does not load |
| Advanced Custom Fields (the free one) | the settings boxes on a collection | a notice in the dashboard; collections already set up keep working |
| Scouting Forms | the lists of lodges, camps and councils | those collections say "This historical collection is being prepared." |
| Scouting Memories Taxonomy | historical subjects (`sm_subject`) | subjects are not offered; everything else works |
| Scouting Memories 2026 theme | the look, and the memory card | plain pages that still work |

**Scouting Memories → Diagnostics** in the dashboard shows each of these as Ready or not.

## In the dashboard

Everything is under the one menu **Scouting Memories**, shared with the other two plugins
(shared contract, section 14). This plugin's entries sit right after **Dashboard**:

| Entry | What it is |
|---|---|
| Discovery Collections | The list of collections; add and edit them here, on WordPress's plain edit screen (not the block editor) |
| Collection Tree | Every collection in its place; move one with its buttons or by dragging, then **Save the tree** |
| Collection Preview | The card of any collection, drafts too, as visitors will see it |
| General Index | Which complete lists the public general index holds now and how many names each has, with a link to it |

It also prints a card on **Dashboard**, a section on **Diagnostics** (what the plugin needs,
and which contract version each of the three plugins follows). No button makes a ready set of
collections (system decision AD-29); the collections made by the starter button of earlier
versions keep their posts and addresses. The old address of its Status screen leads to
Diagnostics.

### A collection's edit screen

| Where | What |
|---|---|
| The title box (**Card title**) | The card's title; the word in its address is made from it and can be changed in the line **Permalink** |
| **Card text** | The sentence or two on the card |
| **Text at the top of its page** | What a visitor reads above the cards or the list |
| Box **How it is shown and what is inside** | **How this collection is shown** (one of seven ways) and, under it, only the settings that way needs; **When it has no memories** |
| Box **On its page and in its grid** | **Featured**, the search box for a name, the link to the complete A to Z list |
| Box **Only memories that have** | Up to three conditions (has / has not), kept to by every collection under this one |
| Box **The card** | The small line, the button's words, whether the number inside is shown, the card group |
| Box **List of memories** | How many on a page, and their order |
| Box **Card preview** | The card as it was last saved, with the number of memories it opens (a draft too) |
| Box **Publish** | **Save Draft**, **Preview**, **Publish** / **Update**, **Move to Trash** |
| Box **Its place among the cards** | **Parent** (drafts are offered too) and **Order** |
| Box **Card picture** | The picture on the card |

After every save the page says in a sentence what happened ("The collection is published.
Visitors can see it now.") with a link to the page or its preview. The list of collections
answers the same way after Trash, Restore and Delete Permanently.

A draft that was made from a recommendation says at the top, until it is published: "This
draft was made from a recommendation. Read the card title and the card text before you
publish it: visitors will read them exactly as they are written here."

## Addresses

| Address | Page |
|---|---|
| `/explore/` | The cards for every published top-level collection |
| `/explore/index/` | The general index: the complete lists. Every council, camp, lodge and state on record, every approved event, award and historical program, every published collection; a name with no memory says "Nothing saved yet". `?smd_kind=<council, camp, lodge, state, event, award, program, collection>` keeps to one list, `smd_q=` searches, `smd_letter=` is a first letter, `smd_page=` a further page |
| `/explore/<collection>/` | A collection: its child cards, its list of lodges, camps, councils or subjects, or its memories |
| `/explore/<collection>/<child>/` | A collection inside a collection (up to 10 levels) |
| `/explore/<collection>/state/<state>/` | One state of a list of lodges, camps or councils: the ones in that state that have memories. `<state>` is the state's name as an address word (`texas`, `new-york`), or `not-recorded` |
| `/explore/<collection>/group/<group>/` | One group of a collection of names grouped by decade (`1950s`, `not-recorded`) or by active or not (`active`, `former`) |
| `/explore/<collection>/entity/<lodge, camp or council>/<number>/` | One lodge, camp or council: its years, council and state, and the six category cards; for a council also **Part of this council** (its lodges and camps that have memories) |
| `/explore/<collection>/entity/<type>/<number>/category/<category>/` | Its memories in one category |
| `/explore/<collection>/term/<subject>/` | One subject of a list of subjects: the subjects under it, and the six category cards |
| `/explore/<collection>/term/<subject>/category/<category>/` | Its memories in one category |
| `/explore/<collection>/category/<category>/` | A memory collection narrowed to one category |
| any of the above + `/page/<n>/` | Further pages |
| `/explore/?smd_preview=<collection number>` | The card preview. Only for a signed-in person who may edit that collection; anyone else gets "not allowed" |

`<number>` is the record's Scouting Forms entry number, which never changes. `<subject>` is
the term's own address name. A collection may not be given the address word `page`,
`category`, `entity`, `term`, `state`, `group` or `index`.

On a list of lodges, camps or councils three choices can ride in the address after a `?`:
`smd_q=<words>` (the search), `smd_letter=<letter>` (a first letter, on a long list) and
`smd_all=1` (also show the ones with nothing saved yet).

A collection that is not published has no `/explore/…` address for a visitor. A person who
may edit it opens WordPress's own preview address (`?post_type=sm_collection&p=<number>&preview=true`);
there the drafts under it show too, with real numbers, and a group rides in the address as
`&smd_state=` or `&smd_group=`. Nothing counted in a preview is remembered.

## The seven ways a collection is shown

One setting, **How this collection is shown** (`smd_presentation`), chooses the page. One
class draws each way (`src/Application/Navigation/Pages/`, `src/Application/Directory/`),
behind one small chooser (`PageChooser`); pages of names are drawn apart from pages of
collections.

| Stored value | In the list | What its page shows | Settings it needs |
|---|---|---|---|
| `navigation_grid` | Cards for the collections under it | Its child collections as cards | None |
| `grouped_directory` | Names in groups | One card for each group; a group opens the names in it; a name opens its own page | `smd_source` (lodge, camp, council), `smd_group_by` (`state`, `period`, `active_status`), `smd_group_order` (`name`, `count`, `oldest`, `manual` with `smd_group_manual`) |
| `historical_entity` | One subject's own page | The six category cards for the chosen categories or subjects | `smd_source_terms` |
| `event_series` | Editions of an event | The subjects under a chosen subject, each as a card | `smd_parent_term` |
| `content_listing` | A list of memories | The memories filed under the chosen terms, or picked by hand | `smd_source_terms`, `smd_match_mode`, or `smd_curated_posts` |
| `alphabetical_directory` | A to Z list | One list of names, with letters and pages | `smd_source` |
| `mixed_collection` | Cards and memories together | Its child cards, then its own memories | `smd_source_terms` |

Rules that hold for every way:

- **Content first.** A child collection, a group, a name or a subject with no public memory
  is left out. `smd_when_empty` = `show` ("Show this even while it is empty") lists them;
  the default is `hide`. A hidden collection's address still answers.
- **Honest numbers.** Every number is a number of distinct public memories. A group card
  may add how many names in it have memories. A parent counts a memory once, however many
  of its children hold it. Names on record are never shown as content.
- **No step that does not narrow.** A grid with one card, or a group with one name on
  record, links straight through to it.
- **No A to Z list as a primary card.** A collection with no parent is not offered
  `alphabetical_directory`, and a forced save is refused: "A collection with no parent (a
  card on the Explore page) cannot be an A to Z list." The complete lists are in the
  General Index.
- **Only facts the site holds.** `smd_group_by` offers a way only when the site holds the
  fact for that kind of name and at least two groups have memories. Region, merged into,
  programme and organisation type are not held and are never offered.
- **Conditions.** `smd_condition_1 … _3` with `smd_condition_N_has` (has / has not) narrow
  the memories; they are inherited to any depth unless `smd_inherit_parent` is off.
- `smd_featured` puts a card first in its grid; `smd_search_box` and `smd_directory_link`
  add the search box and the link "Browse the complete A to Z list of …" (both lead to the
  General Index when the page is not itself a page of names).

A collection saved before this setting existed has nothing stored for it and behaves as the
shared contract's table 5.8 says (a list of lodges, camps or councils: names in groups by
state; a list of subjects: editions of an event; and so on). Its settings are not rewritten.

The pickers (**Categories to show**, **List the subjects under**, the three conditions)
search as you type, so a taxonomy with thousands of terms never loads as one long list. A
memory filed under a subject is also found under the subject above it.

## Shortcodes

| Shortcode | Shows |
|---|---|
| `[sm_discovery]` | The Explore cards |
| `[sm_discovery group="primary"]` | The cards whose **Card group** is "Main cards (primary)", wherever they sit in the tree |
| `[sm_discovery group="secondary"]` | The cards whose **Card group** is "More cards (secondary)" |
| `[sm_discovery_collection id="123"]` | One collection's cards or list (a published collection only) |

## For the other two plugins (shared contract 1.3.0)

| Name | What |
|---|---|
| `SMD_CONTRACT` | `'1.3.0'`, also reported through the filter `sm_hds_contract_versions` as `scouting-memories-discovery` |
| filter `sm_discovery_api` | Gives the API of contract 6.2: `contract_version()`, `collections( $args )`, `public_count( $source, $category_slug )`, `create_draft_collection( $recommendation )`, and from 1.3.0 `presentation_modes()`, `entity_sources()`, `group_counts( $source )`. Ask for it from `init` priority 20 onwards |
| filter `sm_taxonomy_collection_post_ids` | Answered for a collection number: the public memories of that collection and of the collections under it (contract 8) |
| action `sm_discovery_counts_invalidated` | Fired, once per page request at most, after remembered counts were dropped; passes the collections' address names |
| action `sm_taxonomy_assignments_changed` | Listened to: the counts that depend on the changed subjects are dropped |

`create_draft_collection` checks the right to edit collections, makes a **draft** whatever
the recommendation says, places it last in its place, refuses a second collection with the
same title in the same place (`conflict`, with the number of the one that exists), and
never makes a term. Its answer always carries `skipped_terms`: the `{ taxonomy, slug }` pairs
of the source that are not on the site (or are of a taxonomy a collection may not use) and
were left out of the draft; an empty list when nothing was left out. The caller shows them to
the person.

From 1.3.0:

- `collections()` adds `presentation` to each row, and `source` carries `entity_type`,
  `group_by`, `group_order` and `conditions`. An empty `group_by` means the first way the
  site offers for that kind of name (by state).
- `presentation_modes()` gives the seven ways with their labels.
- `entity_sources()` gives, for each kind of name the site holds: how many are on record,
  how many have public memories, how many distinct public memories, and the ways of
  grouping that can be offered, each with its number of groups.
- `group_counts( $source )` gives the groups a collection with that source would show, each
  with its names that have memories and its distinct public memories.
- `create_draft_collection()` also reads `presentation`, `source.group_by`,
  `source.group_order`, `source.conditions`, `when_empty`, `featured`, `directory_link` and
  `search_box`. It refuses an A to Z list with no parent, a way of grouping the site does
  not hold, and an order of groups that does not exist. A tree is made parents first: each
  answer's `collection_id` is the next one's `parent_collection_id`. Everything it makes is a
  draft.

A source's `terms` may name any taxonomy a memory carries that a collection may use, the
place taxonomies `lodge`, `camp`, `council` and `state` included: a term that exists is kept
as the draft's source. With `presentation` `historical_entity` and one such term, the draft
is that name's own page (the facts of its index record, the related collections placed
under it, the six category cards, the memories); with `content_listing` it is the list of
memories that carry the term. `skipped_terms` holds only terms that are not on the site.
On the edit screen **Categories to show** offers such a name the same way, by typing it.

`title` and `description` are plain text: the characters a visitor reads. The draft stores
them as they are given, with any HTML tag taken out and any HTML entity (`&quot;`, `&amp;`)
turned into its character; nothing is escaped before it is stored. The card and the edit
screen escape the text where they print it. So send `9 memories name "Jamboree"`, not
`9 memories name &quot;Jamboree&quot;`; either way the card shows the quotation marks. On
the draft's edit screen a line asks the person to read the card title and the card text
before publishing.

A recommendation of the kind `taxonomy_term_directory` whose `source.terms` holds one
subject (from contract 1.2.0: a subject that has subjects under it, such as National
Jamborees with its years) becomes a draft whose **List the subjects under** is that subject.
Such a draft always gets **Leave out subjects with no memories yet** switched on: the
dictionary can hold more subjects than the archive has memories for, and a card that leads
to an empty page helps no visitor. The person who looks at the draft can switch it off on
the edit screen before publishing. When the subject named is not on the site, the draft is
made with no subject chosen and the subject is named in `skipped_terms`.

## Filters for other code

| Filter | Passes | Use |
|---|---|---|
| `sm_discovery_collection_definition` | `CollectionDefinition`, `WP_Post` | change a collection's settings as it is read |
| `sm_discovery_query_constraints` | `CollectionQuery`, `CollectionDefinition` | narrow or widen which memories a collection lists |
| `sm_discovery_card_view_model` | `Card`, `WP_Post`, `CollectionDefinition` | change a card before it is drawn |
| `sm_discovery_approved_taxonomies` | `string[]` taxonomy names | which taxonomies an administrator may pick terms from |

## Who may manage collections

Administrators (the role, set in `config/integration-configuration.php` under
`manager_roles`). The right is worked out as each page loads; nothing is written to the
roles in the database. The shared menu itself shows to anyone who may edit posts, as the
contract says; this plugin's own entries show only to those who may manage collections.

## Changing the look of a page

Copy a file from `templates/` or `template-parts/` into the theme, in a folder named
`scouting-memories-discovery/`, and change the copy. Every class is a Tailwind utility
class that the theme's stylesheet already holds (`tests/classes.test.mjs` checks this); the
theme's stylesheet build reads this plugin's folder.

## How the code is laid out

```
config/          the six categories and their labels, the kinds of record
src/Domain/      what a collection, a query, a tree arrangement, a record, a subject, an index entry and plain text are (no WordPress)
src/Application/ working out a page: Navigation/ (the chooser and one class per way of showing a collection), Directory/ (pages of names, the groupings, the General Index), Collection/ (cards, counts); Api/ is what the other plugins may ask
src/Infrastructure/WordPress/    the post type, settings, addresses, the one WP_Query, remembered counts, the tree store
src/Infrastructure/Integration/  Scouting Forms' records; the shared contract's hooks
src/Infrastructure/ACF/          the settings boxes and their search-as-you-type pickers
src/Presentation/Frontend/       the controller, the card preview, shortcodes, class lists
src/Presentation/Admin/          the shared menu and this plugin's screens and sections
templates/, template-parts/      the pages
admin/           the source of the Collection Tree screen (Vue 3, TypeScript, Vite, Tailwind 4)
assets/admin/    that screen, built: tree.js and tree.css (these two files are what the site loads)
tests/           the tests and their helpers
docs/            decisions, plan, status
```

### Building the Collection Tree screen

Only needed after changing a file in `admin/src/`. From the `admin` folder, in PowerShell:

```powershell
npm install
```

```powershell
npm run build
```

The build checks the types, then writes `assets/admin/tree.js` and `assets/admin/tree.css`.
Both are kept with the plugin, so a site that receives the plugin needs no build step and no
`node_modules`. Every other screen is plain PHP.

## Testing

From this folder, in PowerShell, against the test site on this PC (DDEV started):

```powershell
node tests/run-all.mjs
```

It makes a few test collections, runs everything below, removes the test collections again,
then runs the click-through, and ends with **Everything passed.** or **FAILED: see above.**

| File | What it checks | How |
|---|---|---|
| `tests/inside.test.php` | The seven ways of showing and their settings (grouping by state, decade and active or not, the four orders, hide and show while empty, the single step, conditions has / has not and inherited, featured), numbers against an independent count, a parent counting each memory once, the complete lists of the General Index, the 1.3.0 API and a tree of drafts made parents first, the preview of drafts, the refusals, **Part of this council**, the pickers, the remembered counts and what forgets them, the API of contract 6.2, `sm_taxonomy_collection_post_ids`, the tree's rules and a real save, the general index, the card groups | Inside WordPress, through WP-CLI |
| `tests/classes.test.mjs` | Every class the public templates use is in the theme's stylesheet | Reads files |
| `tests/slice.test.mjs` | Explore → Order of the Arrow → Mikanakawa Lodge → History → a memory; "not found" addresses; the site's older pages | Reads pages |
| `tests/states.test.mjs` | The lists of councils, lodges and camps as a visitor who is not signed in: the first page shows states only and their numbers add up to what the index holds; one state, **Show them too** and **Leave them out**; a search from the first page; **Part of this council**; "not found" addresses | Reads pages |
| `tests/pages.test.mjs` | Explore → a list of subjects → a subject → a category → a memory; real historical subjects; a group with a draft in it; the general index; the card preview refused to a visitor; "not found" addresses | Reads pages |
| `tests/browser.test.mjs` | No accessibility fault (axe) and no sideways scroll on the new public pages, phone and desktop; the dashboard menu, sections and screens; a tree move saved and put back; the pickers through the dashboard's own door | Google Chrome through Playwright, as the test user `smtest_admin` |
| `tests/modes.test.mjs` | Every way of showing, a group's page, a name's page and the General Index at 390 and 1280 wide as a visitor (axe, no sideways scroll, nothing cut off, the Tab key in reading order with a visible mark); a card's number against the memories its pages list; hidden and shown while empty; the single step; the edit screen (seven ways, the settings each needs, each setting changed and seen on the public page, no A to Z list without a parent and the refusal of a forced one); the preview of a tree of drafts; pictures at 1440 and 390 in `tests/shots/modes-*.png` | Google Chrome through Playwright, as a visitor and as `smtest_admin` |
| `tests/clicks.test.mjs` | The click-through: the list, **Add Collection**, every field of the edit screen and each kind of collection, **Save Draft**, **Preview**, the address word, **Publish**, **Update**, back to a draft, **Move to Trash**, **Restore**, deleted for good, and after each save the public page as a visitor who is not signed in; a draft made the way the Analysis plugin makes one, published as it is; the Collection Tree (under another, out again, the message when the tree changed meanwhile); Collection Preview, General Index, Diagnostics, Settings without a starter button; the Dashboard part; every one of these refused to the test historian; a picture of every screen at 1440 and 1024 pixels wide and of the public pages at 390, with no sideways scroll | Microsoft Edge through Playwright, signed in as `smtest_admin` and `smtest_historian` by the shared helper `E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs` |

The click-through can also be run by itself:

```powershell
node --test tests/clicks.test.mjs
```

It makes collections whose titles begin with **SMD Click** and removes every one of them
before it starts and when it ends (`tests/clicks.php sweep`), also after a failed check. Its
pictures are written to `tests/shots/` and replaced on each run; they are test output, not
part of the plugin, and should stay out of git. When the shared helper is not found, the
click-through is skipped and says so.

Helpers: `tests/fixtures.php` (makes and removes the test collections, marked
`_smd_test_fixture`), `tests/session.php` (a one-hour session for a test user, made without
any password and ended by the test), `tests/support.mjs`.

The browser test borrows Playwright and axe from the theme worktree (`sm-tailwind`); when they
are not found it is skipped and says so. No test logs in with a password, writes a term, a
term link or a memory, or presses a button that changes anything other than the test
collections. The click-through uses categories, never historical subjects, for what it counts.
