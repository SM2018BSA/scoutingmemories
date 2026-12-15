# Scouting Memories Discovery: implementation plan

The plugin is **the configurable navigation and presentation engine** of the Historical
Discovery System. It shows whatever collections a person has set up, each in the way chosen
for it. It decides no hierarchy: which collections exist and how they nest comes from the
Analysis plugin's recommended hierarchy and from the historians.

Binding documents: `E:\WEB\docs\historical-discovery-system\corrections\SESSION-1-DISCOVERY.md`,
and in the same folder `00` ("What a visitor gets"), `02`, `03` (contract 1.3.0, sections 5.6,
5.8, 6.2), `10` (AD-26 to AD-32), `07` (C2.1 to C2.6), `08` ("The visitor's path").

Version when this plan is done: **0.5.0**, `SMD_CONTRACT` `'1.3.0'`.

## 1. Rules of the work

- Only this folder and the guide page `E:\WEB\guides\src\content\docs\scouting-forms\explore-pages.md`.
- ACF free only: no repeater, no flexible content. No JavaScript for a visitor. Tailwind
  utilities through `Presentation\Frontend\Ui` only, and only classes already in the
  theme's built stylesheet (`tests/classes.test.mjs`).
- One job per class. Domain rules in `src/Domain`, page building in `src/Application`,
  WordPress and Scouting Forms in `src/Infrastructure`, screens and templates in
  `src/Presentation`, `templates/` and `template-parts/`.
- Nothing stored is rewritten by code. A collection saved before a setting existed reads
  the setting's default. Collection 7400 and the six older collections keep their posts,
  their stored values and their addresses.
- Tests are built on throwaway collections whose titles begin "SMD Click" or "SMD Test",
  made and removed by the test run. No real collection is made.
- No SQL statement over 16,000 characters. No term, term link or memory is ever written.

## 2. What a person sets on a collection

All fields are ACF free fields on the `sm_collection` edit screen; the field name is the
post meta key.

| On the screen | Field | Values, default first |
|---|---|---|
| How this collection is shown | `smd_presentation` | see section 3; nothing stored = the mode of its kind |
| Where the names come from | `smd_source` | `council`, `camp`, `lodge`, `state`, `subject`; nothing stored = the older `smd_entity_type` |
| Group the names by | `smd_group_by` | only methods the site holds for the source (section 5) |
| Order of the groups | `smd_group_order` | `name` (A to Z), `count` (most memories first), `oldest` (oldest first), `manual` (by hand) |
| The groups, in your order | `smd_group_manual` | one group name per line; shown only for "by hand"; a group not named follows, A to Z |
| List the subjects under | `smd_parent_term` | as today |
| Categories to show / Historical subject | `smd_source_terms`, `smd_match_mode` | as today |
| Memories picked by hand | `smd_curated_posts` | as today |
| Only memories that have (three rows) | `smd_condition_1` … `_3`, each with `smd_condition_N_has` | a term, or "any" term of a taxonomy; has / has not |
| Also keep to what the collection above it keeps to | `smd_inherit_parent` | on |
| Show the six category cards | `smd_show_categories` | on |
| When it has no memories | `smd_when_empty` | `hide` (Hide it), `show` (Show this even while it is empty) |
| Featured | `smd_featured` | off; on = first in its grid |
| Link to the complete A to Z list | `smd_directory_link` | off |
| Search box for a name | `smd_search_box` | off; a list of names saved before this setting keeps its box |
| Show the number of memories | `smd_show_count` | on |
| Card group, small line, button words | as today | |
| Parent, Order, Card picture | WordPress's own | as today |

The older fields `smd_collection_type`, `smd_entity_type`, `smd_list_by_state`,
`smd_hide_without_memories` and `smd_hide_empty_terms` leave the screen. Their stored values
are still read when the newer field holds nothing, so every collection saved before behaves
as it did. The kind (`smd_collection_type`) is worked out from the mode and the source and
stored on every save, because the contract still names it.

## 3. C2.1 The seven ways to show a collection

`Domain\Collection\Presentation` holds the seven values, their labels and the rules.

| Value | Label | Kind it is stored with | Drawn by |
|---|---|---|---|
| `navigation_grid` | Cards for the collections under it | `navigation` | `NavigationGridPage` |
| `grouped_directory` | Names in groups | `historical_entity_directory` | `GroupedDirectoryPage` |
| `historical_entity` | One subject's own page | `taxonomy_collection` | `HistoricalEntityPage` |
| `event_series` | Editions of an event | `taxonomy_term_directory` | `EventSeriesPage` |
| `content_listing` | A list of memories | `taxonomy_collection` or `curated_collection` | `ContentListingPage` |
| `alphabetical_directory` | A to Z list | `historical_entity_directory`, or `taxonomy_term_directory` for subjects | `AlphabeticalDirectoryPage` |
| `mixed_collection` | Cards and memories together | `taxonomy_collection` or `curated_collection` | `MixedCollectionPage` |

- Nothing stored: `navigation` → `navigation_grid`; a list of lodges, camps or councils →
  `grouped_directory` by state (or `alphabetical_directory` when "Open the list by state"
  was switched off); a list of subjects → `event_series`; the two memory kinds →
  `content_listing`.
- **A collection with no parent is never an A to Z list.** The choice is not offered on its
  edit screen; a forced save is refused with "A card on the Explore page cannot be an A to Z
  list. The complete A to Z lists are in the General Index. Choose another way to show it,
  or give it a parent."; the API answers `invalid`; and one that reaches the page that way
  (moved to the top in the Collection Tree) is shown as names in groups by the first
  method its source holds, or, with none, as its search box and the link to the General Index.
- **Classes.** `Application\Navigation\LandingPageService` stays the one entry (addresses and
  tests keep working) and becomes thin: it reads the address, and hands over to
  `PageChooser`, which picks one builder:
  - collection pages (`Application\Navigation\Pages\…`): `NavigationGridPage`,
    `HistoricalEntityPage`, `EventSeriesPage`, `ContentListingPage`, `MixedCollectionPage`,
    and `NamePage` (one council, camp, lodge, state or subject inside a collection, with its
    category pages);
  - directory pages (`Application\Directory\…`): `GroupedDirectoryPage` (the groups, and one
    group's names), `AlphabeticalDirectoryPage`, and `IndexDirectoryService` (the General
    Index, section 8).
  Each implements `PageBuilder::build( LandingPage, PageRequest ): bool` (false = page not found).
- **No step that does not narrow.** A navigation grid with one card to show, or a group with
  one name, answers with a redirect (302) to that one page; the card that leads to it links
  straight through.
- **Starter collections.** The button, its admin action, `StarterCollections` and
  `config/default-collections.php` are removed. The six collections it once made stay.

## 4. Templates

`templates/single-collection.php` stays the one page file and draws the parts a builder
filled. New parts: `group-grid.php` (group cards with the line above them),
`name-search.php` (the search box, to the collection or to the General Index),
`directory-link.php`, `index-directory.php`. `entity-directory.php` keeps the list of names.

## 5. C2.2 Names in groups

- `Domain\Directory\Grouping` (interface): `method()`, `label()`, `groups( names )`, the words
  for one and many groups, the words that place a name ("in Texas", "active in the 1930s",
  "still active today"), and the name of the group for names where the fact is missing.
- Methods built, one class each, because the index holds the fact for every name today:
  - `state` (`StateGrouping`, the pages already built): one group per state.
  - `period` (`PeriodGrouping`): by decade. A name is in every decade from its start year to
    its end year (to this year when it is still active and has no end year). Groups read
    "1910s", "1920s", …; a name with no start year is under "Years not recorded".
  - `active_status` (`ActiveStatusGrouping`): "Active today" and "No longer active"; a name
    with neither is under "Not recorded".
- Never offered, because the site does not hold the fact: region, merged into, programme,
  organisation type.
- For subjects: `event_series` (the subjects under each top-level subject), offered only when
  two or more top-level subjects have memories; it is shown by the list of subjects at the
  top level.
- A method is offered for a source only when at least two of its groups have memories.
  `Application\Directory\GroupingCatalogue` answers this for the edit screen, the save check
  and the API.
- Order of the groups: A to Z; most memories first; oldest first (a period by its first
  year, a state by the earliest start year among its names with memories); by hand.
- Addresses: `/explore/<collection>/group/<group>/` (+ `/page/N/`); grouping by state keeps
  `/explore/<collection>/state/<state>/`. Path of links at the top; Back works; every choice
  is in the address.
- A name's own page: `/explore/<collection>/entity/<kind>/<id>/…` for a council, camp, lodge
  or state, `/explore/<collection>/term/<slug>/…` for a subject: description, facts (state,
  years, council), "Part of this council", the six category cards, then a category's memories.
- States become a fourth kind of name in the Scouting Forms adapter. A state's memories are
  under the `state` terms named by its two-letter code and by its entry number; a code two
  states share is read for neither.

## 6. C2.3 Content first, honest numbers

- `Application\Collection\MemberCounts`: for a collection, the distinct public memories it
  opens, each once: its own (its conditions and the ones it inherits), and for cards under
  it the union of its published collections. For a list of names: one read of the
  taxonomy's links, kept in PHP to the public memories the conditions allow, gives the
  number per name and per group.
- A collection's card says "1,721 memories". A group's card says "412 memories" and, under
  it, "15 councils". A name's card says its memories. No card says how many names are on
  record.
- A collection, group or name with no public memory is left out of every grid, unless its
  collection says "Show this even while it is empty". Its address still answers. On a
  group's page the line "118 more councils in Texas have nothing saved yet. Show them too"
  stays.
- All numbers go through the count cache (`TransientCountStore`). `CountInvalidation` also
  forgets the collections above a touched one, and reads the three condition rows.

## 7. C2.4 The other settings

- Conditions: `CollectionQuery` learns "has not" (`NOT IN`, `NOT EXISTS`). A row's picker
  offers "Any council", "Any camp", "Any lodge", "Any state", "Any subject", and names by
  typing. Conditions add to "Categories to show" and are inherited to any depth.
- Featured cards come first in their grid, then the order of the Collection Tree.
- The link reads "Browse the complete A to Z list of councils" and opens the General Index
  directory of the collection's source.
- The search box reads "Search for a council". On a page of names in groups it searches that
  collection (names with memories first, as built); on every other page its answer is the
  General Index directory.
- Card preview and Collection Preview show the card with its real number and, under it, the
  first page of what the collection opens, for every mode, before publishing.

## 8. C2.5 The General Index

`/explore/index/` lists the directories the site holds names for: Councils, Camps, Lodges,
States, Events, Awards, Historical Programs (the last three are approved subjects, sorted
by the kind the Taxonomy plugin gives them; with that plugin off they are one directory,
Subjects). `/explore/index/?smd_kind=council` is one directory: letters, a search box
(`smd_q`), 48 names to a page, the filter by kind, every name on record. A name with no
memory says "Nothing saved yet". Each name links to its own page inside the first
published collection that lists its kind, and to `/explore/index/<kind>/<id>/` when no
collection does.

## 9. C2.6 Contract 1.3.0

- `presentation_modes()`: `[ { presentation, label } ]`.
- `entity_sources()`: per source `entity_type`, `label`, `total`, `with_public_documents`,
  `group_by: [ { method, label, groups } ]` (offered methods only), and `facts`: for each
  fact (`state`, `period`, `active_status`) how many names with memories have it filled in.
- `group_counts( source )`: `[ { group, label, names_with_documents, public_documents } ]`.
- `create_draft_collection`: `presentation`, `source.group_by`, `source.group_order`,
  `source.conditions`, `inherit_parent_source`, `when_empty`, `featured`, `directory_link`,
  `search_box`, placement `grouping`, `source.entity_type` `state`. `invalid` for a mode or
  grouping the site cannot show and for a primary A to Z list. Drafts only.
- `collections()` adds `presentation`.

## 10. Order of the work

1. Domain: `Presentation`, the new fields of `CollectionDefinition`, "has not" in `CollectionQuery`.
2. Meta, ACF fields, the save check, the starter button removed.
3. The page builders and the chooser (C2.1), with the existing suites passing.
4. Groupings, group addresses, states as names (C2.2).
5. Counts and hiding what is empty (C2.3).
6. Conditions, featured, link, search box, previews (C2.4).
7. The General Index (C2.5).
8. The API (C2.6); Session 0 is told the moment it answers.
9. Tests, pictures, guide page, STATUS, decisions, README, version 0.5.0.

## 11. Tests

- `node tests/run-all.mjs` keeps every suite. While working: the checks inside WordPress
  (`tests/inside.test.php`) and the quick node suites. The click-through only when Session 0 says.
- New inside checks: the mode of every kind with nothing stored; the refusal of a primary
  A to Z list (screen, API, page); each grouping's groups against counts made without the
  plugin's classes (`tests/index-facts.php`); group counts add up to the whole, each memory
  once; a parent's number against a hand count; hiding and showing; conditions has / has
  not; the single-child rule; the General Index directories; the 1.3.0 API and a tree of
  drafts made parents first.
- New browser checks (`tests/modes.test.mjs`): each mode on a throwaway collection at 390
  and 1280 wide, a group's page, the General Index with letters, search, pages and filter;
  keyboard order and visible focus; axe; no sideways scroll.
- Click-through additions (`tests/clicks.test.mjs`): each setting changed on the edit screen
  and seen on the public page; pictures at 1440 and 390 of every new page and of the edit screen.
