# Scouting Memories Discovery: decisions

Decisions that belong to this plugin alone. Decisions that span the three plugins are in
`E:\WEB\docs\historical-discovery-system\10-ARCHITECTURAL-DECISIONS.md`.

## D-01 Collections are posts of their own type

`sm_collection`, hierarchical, address word `explore`. Parent and child, order, title, text,
picture, draft/published, revisions and the Trash all come from WordPress. Nothing new was
built for them.

## D-02 Settings are plain post meta; ACF only draws the boxes

Every setting is registered with `register_post_meta` (with a cleaning rule) and read with
`get_post_meta`. Advanced Custom Fields (free) draws the boxes from field groups registered
in PHP, using the same names. A collection keeps working if ACF is switched off. No ACF Pro
field (repeater, flexible content, options page) is used.

## D-03 The right to manage collections is given by role as the page loads

`user_has_cap` grants the `sm_collection` capabilities to the roles listed in
`config/integration-configuration.php` (`manager_roles`, now `administrator`). Nothing is
written to the roles in the database, so switching the plugin off leaves no trace there.

## D-04 Lodges, camps and councils are read through one port

`Domain\HistoricalEntity\EntityProvider` is the port. `ScoutingFormsEntityAdapter` is its
one adapter: it calls Scouting Forms' `ArchiveRepository` (`getLodges`, `getCamps`,
`getCouncils`, `getStates`). No record is copied or cached. A record is known by its
Scouting Forms entry number, which is what appears in the address.

Since version 0.4.0 the port also answers two more questions, both read only: `states()`
(the index's states, by name) and `of_council( type, council )` (the lodges or camps whose
record names a council). See D-23.

## D-05 A record is joined to its memories by name, the way the site already does it

A record's `slug` field in Scouting Forms equals the name of its term (Lodge, Camps or
Council taxonomy). The adapter looks the term up by that exact name. No term number is
written anywhere in code or settings. The count on a card is the term's own count of
published memories.

## D-06 The six categories are found by address word and relabelled, never renamed

`history`, `photographs`, `movies`, `oral-history`, `memorabilia`, `museums` are looked up
by slug. "Movies" is shown as "Video" and "Museums" as "Scout Museums" by a label in
`config/integration-configuration.php`. The terms themselves are untouched.

## D-07 One query builder, public memories only

`WordPressQueryAdapter` is the only place a memory query is made. Every query asks for
published posts of type `post`, with no password, without the Members plugin's
`_members_access_role` setting. Private, draft, pending, password-protected and
role-limited memories never appear and are never counted in a list.

## D-08 Its own addresses, placed above WordPress's

Rules under `/explore/…` carry `smd_entity_type`, `smd_entity_id`, `smd_term`,
`smd_category`, `smd_page` and `smd_index`. They are rebuilt once, when option
`smd_rewrite_version` is missing or old (it is now `2`). `page`, `category`, `entity`,
`term` and `index` cannot be used as a collection's address word.

## D-09 Pages are drawn on the server with the theme's own parts

PHP templates, the theme's class lists (`Scouting_Memories_2026_UI`), the theme's memory
card (`template-parts/content/content-search.php`) and the theme's page links. Tailwind
utility classes only, each one already in the theme's stylesheet (`tests/classes.test.mjs`).
No JavaScript is needed for any public page. No React, no jQuery.

## D-10 No button makes a ready set of collections (withdrawn in 0.5.0)

Until 0.4.0 Scouting Memories → Settings had the button **Add the starter collections**.
System decision AD-29 took it away: this plugin decides no hierarchy. The button, its
address and its code are gone in 0.5.0. The collections it made keep their posts, their
addresses and their mark `_smd_starter_key` (only read, never written).

## D-11 A list of subjects is a kind of collection, and a subject is known by its address name

`taxonomy_term_directory` lists the terms under one chosen term (`smd_parent_term`,
`taxonomy:term number`, `taxonomy:0` for the top level). A subject's page is
`/explore/<collection>/term/<slug>/`: the slug is the term's own, so nothing is stored per
subject. A term is accepted only when it sits under the collection's chosen term, at any
depth; any other answers "not found". Memories filed under a subject inside a subject count
for the one above too, as WordPress does it.

## D-12 Pickers ask as you type

**Categories to show** and **List the subjects under** are ACF Free selects with `ajax` on.
The plugin answers `acf/fields/select/query/key=<field>` itself, for people who may manage
collections only, from the approved taxonomies only (the categories and `sm_subject`; never
lodge, camp, council or state). No list of thousands of terms is ever sent to a browser.

## D-13 Counts are remembered, and forgotten the moment they could be wrong

One transient per collection holds that collection's counts, for a day at most.
`CountInvalidation` listens to every way a count can change (section 12 of the shared
contract, plus a memory's password and its Members role limit) and drops what depends on
it, or everything when it cannot tell. Only numbers are remembered, never a memory or a list.

## D-14 The API makes drafts, last in their place

`create_draft_collection` sets `post_status` to `draft` in one line that no input reaches,
and gives the new collection the position after every collection already in that place, so
accepting a recommendation never reorders cards that were arranged by hand. A term the
recommendation names that does not exist is reported back in `skipped_terms` (contract 6.2,
from 1.2.0), never made; the list is empty when nothing was left out.

## D-22 A card's title and text are plain text, escaped only where they are printed

A recommendation's `title` and `description` are the words a visitor reads (contract 5.6;
decision AD-25 of the Historical Discovery System). `create_draft_collection` stores them as
the characters themselves: `Domain/Text/PlainText` turns every HTML entity into its
character and takes every tag out (a script or a style with what is inside it), and nothing
is escaped before it is stored. Escaping happens once, in the template or the screen that
prints the text. Why: a text that is escaped when it is stored is escaped a second time when
it is printed into a form field, and the person then sees `&quot;` and saves it.

The card and the **Card text** field read the stored text through the same class. That costs
nothing for a text that is already plain, and it makes a text that was stored with entities
(a draft made before this decision) show right, and be stored right at its next save.

A draft made from a recommendation is marked with the setting `_smd_from_recommendation`.
While it is a draft, its edit screen asks the person to read the card title and the card
text before publishing: a program wrote them, and a person answers for what visitors read.

## D-20 A recommended list of subjects leaves out the subjects with no memories

From contract 1.2.0 the Analysis plugin sends a card for a subject that has subjects under
it (National Jamborees and its years) as the kind `taxonomy_term_directory`, with that one
subject as the only term of its source. `create_draft_collection` sets **List the subjects
under** to that subject and writes **Leave out subjects with no memories yet** as switched
on (`smd_hide_empty_terms` = `1`), for every draft of this kind.

Why on: the dictionary holds a subject for every year whether or not the archive has a
memory of it (in the whole-system test of 2026-12-07, 23 years, 19 with public memories). A
card with nothing behind it is a dead end for a visitor, and a draft made from a
recommendation should be fit to publish as it stands. The year appears by itself the moment
its first memory is published, because the counts are forgotten then (D-13).

Why written, not left to the default: a recommendation (contract 5.6) has no word for this
setting, so Discovery decides it. A collection with no stored value already reads as "on",
but a stored value says plainly what the draft was given, shows the same on the edit screen,
and stays as it is should the default ever change. The person who reviews the draft can
switch it off there; nothing a caller sends can.

## D-15 The tree is arranged in the browser and checked on the server

The Collection Tree is the one screen that needs more than WordPress gives, so it is Vue 3
(document 06 of the master documents), built to two files kept with the plugin. It uses the
browser's own dragging and plain buttons; no drag library. The browser only proposes: the
whole arrangement is posted with a normal form, `TreePlan` (no WordPress in it) refuses
anything that cannot be, and only then are `post_parent` and `menu_order` written, for
exactly the collections that moved. A place whose collections did not move keeps the
position numbers it has.

## D-16 The card preview is the real page, not a copy of it

The preview is a bare page of the site itself (`/explore/?smd_preview=<number>`) holding one
card drawn by the same template part and the theme's stylesheet, shown in a frame in the
dashboard. It answers only a signed-in person who may edit that collection, is never cached
and never indexed. The dashboard therefore needs no copy of the theme's styles.

## D-17 The general index keeps nothing

`/explore/index/` is worked out on each view from the published collections and their own
lists, so it cannot go stale and there is nothing to rebuild. It lists collections, and the
lodges, camps, councils and subjects in them that have at least one public memory.

## D-18 One shared menu, added by whoever loads first

As section 14 of the shared contract: the menu `scouting-memories` and its Dashboard,
Diagnostics and Settings pages are added only when missing, and each plugin prints its own
part through `sm_hds_dashboard`, `sm_hds_diagnostics` and `sm_hds_settings`. This plugin
adds its own entries with the prefix `smd-` and moves them to sit together after Dashboard.

## D-19 The answer to a button stays on the page

The sentences after **Save the tree** and **Add the starter collections** are printed by
`Presentation/Admin/ResultMessage`, where the button is, in a form that WordPress and
message-gathering plugins (PublishPress Capabilities on this site) leave in place.

The same holds for a collection's own screen and the list of collections (D-21).

## D-21 A collection is edited on WordPress's plain screen, in the plugin's own words

Found by clicking through every screen in a signed-in browser on 2026-12-08:

- **The plain edit screen, not the block editor.** In the block editor the settings boxes
  sit in a folded-away drawer at the bottom whose handle lies under another control and could
  not be clicked. The collection type is therefore registered with `show_in_rest` off, which
  gives the plain screen where every box is in sight. Nothing reads collections over REST
  (the tree and the pickers use the dashboard's own requests).
- **The kind and every setting that depends on it sit in one box** (**What is inside**). ACF
  hides and shows a setting by another setting only when both are in the same box; with the
  kind in one box and its settings in another, every setting of every kind showed at once.
  The field keys and the saved names did not change, so nothing saved earlier is lost.
- **WordPress's own parts carry a collection's words** (`Presentation/Admin/CollectionEditScreen`):
  the title box says **Card title**; the short text is asked for right under it as **Card
  text** (WordPress's "Excerpt" box is taken off the screen; the field keeps its name, so
  WordPress saves it as before); the big box is headed **Text at the top of its page**; the
  box with **Parent** and **Order** is **Its place among the cards**.
- **Every answer speaks of a collection and stays on the page.** After Save Draft, Publish,
  Update, Move to Trash, Restore and Delete Permanently the sentence is the plugin's own
  ("The collection is published. Visitors can see it now.") and is printed through
  `ResultMessage`, with a link to the page or its preview. WordPress's own wording ("Post
  published.") is not used.
- **A draft can be a parent.** **Parent** offers every collection that is not in the Trash:
  a card is often placed under a collection that is still being prepared. The Collection
  Tree page already allowed this.
- **Diagnostics names the other plugins as a person knows them** (Scouting Memories
  Analysis, Scouting Memories Taxonomy), not by folder.

The class saves nothing itself: WordPress saves the title, the texts and the state exactly
as for any post, and the settings are still cleaned where they are registered (D-02).

## D-23 A list of lodges, camps or councils opens by state, and leaves out the ones with no memories

Decision AD-26 of the system (document 10), taken by Session 0 on 2026-12-11 after the owner
saw `/explore/council-district-and-troop-memories/` as one list of 2,323 councils and
rejected it: the lists must open organized. It is all inside this plugin; the shared
contract does not change. Built in version 0.4.0. Since 0.5.0 "by state" is one of three
ways of grouping (D-25) and the two switches are read only for a collection that has
nothing stored for the newer settings (D-24).

- **The first page shows states, not records.** Under the heading: one line ("324 councils
  have memories, in 43 states."), the search box, and one small card for each state that has
  at least one record with a memory: the state's name and "30 councils". No record, no A to Z
  row and no page links are on it. Records with a memory and no state are under one last
  card, **State not recorded**. With no record that has a memory, the page says so in one
  sentence ("No councils have memories yet.").
- **A state has a page of its own**, `/explore/<collection>/state/<state>/` (and
  `/page/<n>/`): trail Explore › the collection › the state, heading "Councils in Texas", and
  that state's records with memories as the small cards, by name. The A to Z row and the page
  links show only when the list is longer than one page (48).
- **The state's word in the address is its name** (`texas`, `new-york`), not its two-letter
  code: in the index two codes are used twice (AS, ME) and every name is used once.
  `not-recorded` is the word for the records with no state. A state the index does not hold,
  or that holds no record of the list's type, answers "not found". A state whose records all
  have no memory still has its page (it says "No council in Guam has a memory yet." and
  offers to show them); it only has no card on the first page.
- **Records with no memories are left out everywhere unless asked for.** Where some are left
  out, one plain line under the list says how many and offers them: "89 more councils in
  Texas have nothing saved yet. **Show them too**". The choice is in the address
  (`?smd_all=1`), so it can be bookmarked and Back works; the page then says "89 councils in
  Texas have nothing saved yet and are shown too. **Leave them out**". The tick box of
  before ("Don't show … with no memories", `smd_with`) is gone: it was the other way round.
- **The search box is on the first page and on a state's page.** From the first page it
  looks in every state, and each card in the result names its state ("Texas · 1925 – 2023");
  the trail gains a last step, **Search**, so the collection's name leads back to the states.
  From a state's page it looks in that state. Either way only records with memories, with
  the same line offering the others that match.
- **A record's own page says where it sits**: its trail is Explore › the collection › its
  state › the record, the state leading to that state's page.
- **A council's page lists what is part of it.** Under the six categories, a section **Part
  of this council** with **Lodges** and **Camps**: the ones whose record names this council
  and that have a memory, each leading to its own page in the first published collection that
  lists that type. A type with no published list is left out; with nothing to show the whole
  section is left out. A camp whose record names several councils (the index keeps those as a
  list) is a camp of each of them.
- **Two settings decide it, for a historian, not the code**: in **What is inside**, for a
  list of lodges, camps or councils, **Open the list by state** (`smd_list_by_state`) and
  **Leave out the ones with no memories** (`smd_hide_without_memories`). Both are on when
  nothing is stored, so collections made before this version changed without anybody editing
  them. With "by state" off the page is one list as before, still honouring the second
  setting (and a state's address answers "not found"). With "leave out" off every record is
  listed and counted, and nothing is offered.
- **The card on the Explore page counts what the list shows**: "324 councils" with "leave
  out" on, "2,323 councils" with it off. A count of records the list does not show would
  send a visitor looking for them.

Where it lives, one job each: `Domain/HistoricalEntity/StateReference`, `EntityStateGroup`
and `EntityStateIndex` (records sorted into their states; no WordPress in them);
`EntityDirectoryPage` (one page of a list: what matches, what was left out);
`Application/HistoricalEntity/EntityDirectoryService` (the first page and a state's page of
a collection, and every sentence on them); `Application/HistoricalEntity/CouncilPartsService`
(the section on a council's page); `CollectionUrls::state()`; `RewriteRegistration`
(`RULES_VERSION` is `3`, query word `smd_state`); template parts `entity-directory.php` and
`entity-parts.php`. Nothing is saved about a record, no term is made, and no JavaScript is
needed.

The counts are WordPress's own: a record's number of memories is its term's published
count (D-05). So "has a memory" here means "has a published memory", as on the cards.

## D-24 One setting says how a collection is shown; one class draws each way

Corrective brief C2.1 (system decisions AD-27 to AD-30). `smd_presentation` holds one of
seven values. `PageChooser` picks the class; each class in
`src/Application/Navigation/Pages/` draws one way of showing a collection, and the pages of
names (`GroupedDirectoryPage`, `AlphabeticalDirectoryPage`) are in
`src/Application/Directory/`. `LandingPageService` stays as the thin entry so addresses and
tests keep working. A collection with nothing stored is read by contract 5.8's table from
its older kind; no code rewrites a collection's settings. The older kind
(`smd_collection_type`, `smd_entity_type`) is written again on each save from the edit
screen, so the other plugins that still read it see the same collection.

A collection with no parent is never an A to Z list: the choice is not offered on its edit
screen, a forced save is refused there (ACF's own check, so nothing is stored), and the API
refuses it too.

## D-25 Names are grouped only by facts the site holds

`Grouping` (domain) has three kinds: `StateGrouping`, `PeriodGrouping` (decades; a name is
in every decade it spans) and `ActiveStatusGrouping`. `GroupingCatalogue` offers a way for
a kind of name only when the index holds that fact and at least two groups have memories.
Region, merged into, programme and organisation type are not held and are not offered. A
state keeps its address `/state/<state>/`; the other groups use `/group/<group>/`. The edit
screen fills its two lists when the box is drawn, so the index is not read on every page
view.

## D-26 Content first, and numbers are memories

A collection, group, name or subject with no public memory is left out unless
`smd_when_empty` is `show`. Every number is a count of distinct public memories
(`MemberCounts`, `NameTally`); a parent's number is the number of distinct memories of
everything under it, not a sum. Counts go through the count store and are forgotten on the
same signals as before, and on `sm_taxonomy_assignments_changed`. A grid with one card, or
a group whose only name on record is one, links straight through.

## D-27 Conditions are three plain rows

ACF Free has no repeater, so a collection has `smd_condition_1 … _3`, each with a has / has
not switch. A condition names a term, or "any term" of a taxonomy. Conditions of the
collections above are added to a collection's own, to any depth, unless it switches
inheriting off.

## D-30 One lodge, camp, council or state can be a collection's source

Session 0's clarification of contract 5.6 (2026-12-11): `source.terms` may name any taxonomy
a memory carries. `TaxonomyRepository::source_taxonomies()` is the list (the categories, the
subjects and the place taxonomies); the API's reader and the edit screen's picker both use
it. The picker offers a place name only once letters are typed, by the name the index
writes. "One subject's own page" with one such term shows the facts of that index record.
`approved()` is unchanged: the place taxonomies are still not offered as a list of subjects.

## D-28 The General Index is the home of the complete lists

`/explore/index/` lists every name on record by kind (councils, camps, lodges, states,
events, awards, historical programs, collections; only kinds the site holds names of), with
letters, a search, pages and a filter by kind. A name with no memory says "Nothing saved
yet". It is the one place where names on record are listed whether or not they have
memories. `IndexDirectoryService` works it out on each view and keeps nothing; the older
`GeneralIndexService` is gone.

## D-29 An unpublished collection is previewed with real content

WordPress's preview address of a draft collection shows its page to a person who may edit
it: `CollectionRepository::show_drafts()` lets the drafts under it count as its children for
that one request, links between them are preview links, and no count made that way is
remembered. The card preview shows the same number. A visitor gets "not found" or "not
allowed".

## Where this differs from the first plan, and why

| The plan said | What was built | Why |
|---|---|---|
| Separate settings for "source taxonomy" and "source terms" | One picker whose choices are `taxonomy:term number` | ACF Free has no dependent picker; one list avoids a wrong pair |
| Seven or more kinds of collection | Seven ways of showing (D-24); the five older kinds are still read | The corrective brief of 2026-12-11 |
| Version 1.0.0 | 0.5.0 | Steps D1 to D6 and the corrective work C2.1 to C2.6 are built; it has not been online yet |
| A remembered count per collection and category (`smd_count_<collection>_<category>`) | One transient per collection holding all its counts | Far fewer rows, and one delete forgets a collection |
| Vue 3 admin screens | Vue 3 for the Collection Tree only; every other screen is WordPress's own with ACF boxes or plain PHP | Only the tree needs moving parts |
| Collections edited in the block editor | WordPress's plain edit screen | The settings boxes could not be reached in the block editor (D-21) |
| Drag to reorder with a library | The browser's own dragging, and buttons | Document 06 allows no other software; buttons also serve keyboards and screen readers |
| A list of lodges, camps or councils is one A to Z list with a tick box "Don't show … with no memories" | It opens by state and leaves out the ones with no memories; two settings switch that | The owner rejected the one long list (D-23) |

## Known limits

- The theme's memory card loads every setting of each listed memory (as the site's category
  pages do), including PDF text. Twelve memories a page keeps this small.
- A collection with a list of lodges, camps or councils loads that whole list to draw its
  card's count, its state cards or a state's page. `/explore/` took 0.22 seconds on this PC
  with three such cards.
- A record's state is the one its Scouting Forms record names. 41 councils with memories
  name none and are under **State not recorded**; correcting that is done in the index, not
  here.
- **Part of this council** lists the lodges and camps whose record names the council. A lodge
  or camp whose record names no council, or another one, is not listed there.
- A collection that lists lodges, camps or councils should not have a collection named
  `state` placed under it: that address word now means a state's page.
- A lodge's council and state are read from its Scouting Forms record. Where that record is
  out of date, the page shows what the record says.
- Rules made in the Advanced Access Manager plugin for single posts are not read. Only the
  Members plugin's role limit is.
- More limits, found while building D1 to D6, are listed in `docs/STATUS.md`.
