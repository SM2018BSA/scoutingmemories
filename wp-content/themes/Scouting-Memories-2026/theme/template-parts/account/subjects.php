<?php
/**
 * My Account, Subjects tab: the Historical Dictionaries (the subjects memories are filed
 * under, such as Conclaves or the 1937 National Jamboree), kept from the front of the site.
 *
 * Presentation only. The behaviour is the Alpine part "subjectDictionary"
 * (javascript/subjects.js), which talks to the Scouting Memories Taxonomy plugin's REST
 * routes; who sees the tab and what the script needs come from the core plugin's
 * SubjectsTab class. The my-account template has already checked SubjectsTab::can_use().
 * The data-subjects attributes are only there for the tests.
 *
 * @package Scouting_Memories_2026
 */

use ScoutingMemories\Core\Dashboard\SubjectsTab;

$smem_data = SubjectsTab::page_data();

// The sentences the script says (javascript/subjects.js fills in %1$s, %2$s ...).
$smem_messages = array(
	/* translators: 1: number of subjects shown, 2: number of subjects in all. */
	'showing'    => __( 'Showing %1$s of %2$s subjects.', 'scouting-memories-2026' ),
	'none'       => __( 'No subjects found.', 'scouting-memories-2026' ),
	'needName'   => __( 'Write a name first.', 'scouting-memories-2026' ),
	/* translators: %1$s: the subject's name. */
	'added'      => __( 'Added: %1$s. It is a candidate until it is approved.', 'scouting-memories-2026' ),
	/* translators: %1$s: the subject's name. */
	'saved'      => __( 'Saved: %1$s', 'scouting-memories-2026' ),
	/* translators: 1: the old name, 2: the new name. */
	'renamed'    => __( 'Renamed: %1$s is now %2$s.', 'scouting-memories-2026' ),
	/* translators: %1$s: the subject's name. */
	'approved'   => __( 'Approved: %1$s', 'scouting-memories-2026' ),
	/* translators: %1$s: the subject's name. */
	'verified'   => __( 'Marked as checked: %1$s', 'scouting-memories-2026' ),
	/* translators: %1$s: the subject's name. */
	'candidate'  => __( 'Back to candidate: %1$s', 'scouting-memories-2026' ),
	/* translators: %1$s: the subject's name. */
	'deprecated' => __( 'Retired: %1$s. It is no longer offered, and nothing filed under it was changed.', 'scouting-memories-2026' ),
	/* translators: %1$s: the subject's name. */
	'removed'    => __( 'Removed: %1$s', 'scouting-memories-2026' ),
	/* translators: %1$s: the subject's name. */
	'merged'     => __( 'Merged: %1$s', 'scouting-memories-2026' ),
	'notAllowed' => __( 'You are not allowed to do that. If you have been away for a while, reload the page and log in again.', 'scouting-memories-2026' ),
	'offline'    => __( 'The site could not be reached. Check your connection and try again.', 'scouting-memories-2026' ),
	/* translators: %1$s: the error number the site answered with. */
	'failed'     => __( 'That did not work (error %1$s). Please try again.', 'scouting-memories-2026' ),
	'statuses'   => array(
		'candidate'  => __( 'Candidate', 'scouting-memories-2026' ),
		'approved'   => __( 'Approved', 'scouting-memories-2026' ),
		'deprecated' => __( 'Retired', 'scouting-memories-2026' ),
	),
);

$smem_btn_primary   = Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::BTN, Scouting_Memories_2026_UI::BTN_PRIMARY );
$smem_btn_secondary = Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::BTN, Scouting_Memories_2026_UI::BTN_SECONDARY );
$smem_btn_success   = Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::BTN, Scouting_Memories_2026_UI::BTN_SUCCESS );
$smem_btn_danger    = Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::BTN, Scouting_Memories_2026_UI::BTN_DANGER );
$smem_btn_small     = Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::BTN_SM, Scouting_Memories_2026_UI::BTN_SECONDARY );
$smem_card          = Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::CARD, 'mb-4 focus:outline-0' );
$smem_card_header   = Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::CARD_HEADER, 'flex items-center justify-between gap-2' );
$smem_heading       = 'mt-0 mb-0 font-slab text-xl leading-tight font-medium';
$smem_section_title = 'mt-0 mb-2 font-slab text-lg leading-tight font-medium';
?>
<div
	x-data="subjectDictionary"
	x-id="['subjects']"
	data-subjects="dictionary"
	data-endpoint="<?php echo esc_url( $smem_data['endpoint'] ); ?>"
	data-nonce="<?php echo esc_attr( $smem_data['nonce'] ); ?>"
	data-messages="<?php echo esc_attr( wp_json_encode( $smem_messages ) ); ?>"
>
	<p class="mb-4"><?php esc_html_e( 'The subjects memories are filed under, such as Conclaves or the 1937 National Jamboree. A new subject starts as a candidate; once approved, the site can file memories under it and show it on the Explore pages.', 'scouting-memories-2026' ); ?></p>

	<form class="mb-4 flex flex-wrap items-end gap-2" role="search" x-on:submit.prevent="load(true)">
		<div class="min-w-0 flex-auto">
			<label class="<?php echo esc_attr( Scouting_Memories_2026_UI::LABEL ); ?>" :for="$id('subjects') + '-search'"><?php esc_html_e( 'Search subjects', 'scouting-memories-2026' ); ?></label>
			<input class="<?php echo esc_attr( Scouting_Memories_2026_UI::FIELD ); ?>" type="search" x-model="search" :id="$id('subjects') + '-search'">
		</div>
		<div>
			<label class="<?php echo esc_attr( Scouting_Memories_2026_UI::LABEL ); ?>" :for="$id('subjects') + '-domain'"><?php esc_html_e( 'Kind', 'scouting-memories-2026' ); ?></label>
			<select class="<?php echo esc_attr( Scouting_Memories_2026_UI::SELECT ); ?>" x-model="domain" x-on:change="load(true)" :id="$id('subjects') + '-domain'">
				<option value=""><?php esc_html_e( 'All kinds', 'scouting-memories-2026' ); ?></option>
				<template x-for="(name, slug) in domains" :key="slug">
					<option :value="slug" x-text="name" :selected="slug === domain"></option>
				</template>
			</select>
		</div>
		<div>
			<label class="<?php echo esc_attr( Scouting_Memories_2026_UI::LABEL ); ?>" :for="$id('subjects') + '-status'"><?php esc_html_e( 'State', 'scouting-memories-2026' ); ?></label>
			<select class="<?php echo esc_attr( Scouting_Memories_2026_UI::SELECT ); ?>" x-model="status" x-on:change="load(true)" :id="$id('subjects') + '-status'">
				<option value="all"><?php esc_html_e( 'All', 'scouting-memories-2026' ); ?></option>
				<option value="approved"><?php esc_html_e( 'Approved', 'scouting-memories-2026' ); ?></option>
				<option value="candidate"><?php esc_html_e( 'Candidate', 'scouting-memories-2026' ); ?></option>
				<option value="deprecated"><?php esc_html_e( 'Retired', 'scouting-memories-2026' ); ?></option>
			</select>
		</div>
		<button class="<?php echo esc_attr( $smem_btn_primary ); ?>" type="submit" :disabled="loading"><?php esc_html_e( 'Search', 'scouting-memories-2026' ); ?></button>
		<button class="<?php echo esc_attr( $smem_btn_success ); ?>" type="button" data-subjects="add" x-on:click="startAdding()"><?php esc_html_e( 'Add a subject', 'scouting-memories-2026' ); ?></button>
	</form>

	<?php // What happened, said aloud by a screen reader: politely for news, at once for a problem. ?>
	<p class="mb-2 min-h-6 text-sm text-ink" role="status" aria-live="polite" data-subjects="status" x-text="message"></p>
	<p class="mb-2 text-red-dark" role="alert" data-subjects="error" :class="error ? '' : 'hidden'" x-text="error"></p>

	<?php // Adding a subject. ?>
	<template x-if="adding">
		<section class="<?php echo esc_attr( $smem_card ); ?>" data-subjects="add-form" :aria-labelledby="$id('subjects') + '-add'" x-on:keydown.escape.stop="adding = false">
			<div class="<?php echo esc_attr( $smem_card_header ); ?>">
				<h2 class="<?php echo esc_attr( $smem_heading ); ?>" :id="$id('subjects') + '-add'"><?php esc_html_e( 'Add a subject', 'scouting-memories-2026' ); ?></h2>
				<button class="<?php echo esc_attr( $smem_btn_small ); ?>" type="button" x-on:click="adding = false"><?php esc_html_e( 'Cancel', 'scouting-memories-2026' ); ?></button>
			</div>
			<form class="<?php echo esc_attr( Scouting_Memories_2026_UI::CARD_BODY ); ?>" x-on:submit.prevent="add()">
				<div class="mb-4">
					<label class="<?php echo esc_attr( Scouting_Memories_2026_UI::LABEL ); ?>" :for="$id('subjects') + '-new-name'"><?php esc_html_e( 'Name', 'scouting-memories-2026' ); ?></label>
					<input class="<?php echo esc_attr( Scouting_Memories_2026_UI::FIELD ); ?>" type="text" required x-ref="addName" x-model="draft.name" :id="$id('subjects') + '-new-name'" :disabled="busy">
				</div>
				<div class="mb-4">
					<label class="<?php echo esc_attr( Scouting_Memories_2026_UI::LABEL ); ?>" :for="$id('subjects') + '-new-domain'"><?php esc_html_e( 'Kind', 'scouting-memories-2026' ); ?></label>
					<select class="<?php echo esc_attr( Scouting_Memories_2026_UI::SELECT ); ?>" x-model="draft.domain" :id="$id('subjects') + '-new-domain'" :disabled="busy">
						<template x-for="(name, slug) in domains" :key="slug">
							<option :value="slug" x-text="name" :selected="slug === draft.domain"></option>
						</template>
					</select>
				</div>
				<div class="mb-4">
					<label class="<?php echo esc_attr( Scouting_Memories_2026_UI::LABEL ); ?>" :for="$id('subjects') + '-new-aliases'"><?php esc_html_e( 'Other names (one on each line)', 'scouting-memories-2026' ); ?></label>
					<textarea class="<?php echo esc_attr( Scouting_Memories_2026_UI::FIELD ); ?>" rows="3" x-model="draft.aliases" :id="$id('subjects') + '-new-aliases'" :aria-describedby="$id('subjects') + '-new-aliases-help'" :disabled="busy"></textarea>
					<p class="<?php echo esc_attr( Scouting_Memories_2026_UI::HELP ); ?>" :id="$id('subjects') + '-new-aliases-help'"><?php esc_html_e( 'Other ways the subject is written in memories, for example "NOAC" for National Order of the Arrow Conference.', 'scouting-memories-2026' ); ?></p>
				</div>
				<button class="<?php echo esc_attr( $smem_btn_primary ); ?>" type="submit" :disabled="busy"><?php esc_html_e( 'Add', 'scouting-memories-2026' ); ?></button>
			</form>
		</section>
	</template>

	<?php // One subject: its name, other names, notes, state and the changes that can be made. ?>
	<template x-if="current">
		<section class="<?php echo esc_attr( $smem_card ); ?>" data-subjects="details" tabindex="-1" x-ref="details" :aria-labelledby="$id('subjects') + '-details'" x-on:keydown.escape.stop="close()">
			<div class="<?php echo esc_attr( $smem_card_header ); ?>">
				<h2 class="<?php echo esc_attr( $smem_heading ); ?>" :id="$id('subjects') + '-details'" x-text="current.canonical_name"></h2>
				<button class="<?php echo esc_attr( $smem_btn_small ); ?>" type="button" x-on:click="close()"><?php esc_html_e( 'Close', 'scouting-memories-2026' ); ?></button>
			</div>
			<div class="<?php echo esc_attr( Scouting_Memories_2026_UI::CARD_BODY ); ?>">
				<p class="mb-4 text-sm">
					<span x-text="domainName(current.domain)"></span> ·
					<span x-text="statusName(current.status)"></span> ·
					<span x-text="current.verification_status === 'verified' ? <?php echo esc_attr( wp_json_encode( __( 'Checked by a historian', 'scouting-memories-2026' ) ) ); ?> : <?php echo esc_attr( wp_json_encode( __( 'Not checked yet', 'scouting-memories-2026' ) ) ); ?>"></span> ·
					<span x-text="current.memories + ' ' + (1 === Number(current.memories) ? <?php echo esc_attr( wp_json_encode( __( 'memory', 'scouting-memories-2026' ) ) ); ?> : <?php echo esc_attr( wp_json_encode( __( 'memories', 'scouting-memories-2026' ) ) ); ?>)"></span>
				</p>

				<form class="mb-6" x-on:submit.prevent="saveName()">
					<h3 class="<?php echo esc_attr( $smem_section_title ); ?>"><?php esc_html_e( 'Name', 'scouting-memories-2026' ); ?></h3>
					<div class="flex flex-wrap items-end gap-2">
						<div class="min-w-0 flex-auto">
							<label class="sr-only" :for="$id('subjects') + '-name'"><?php esc_html_e( 'Name', 'scouting-memories-2026' ); ?></label>
							<input class="<?php echo esc_attr( Scouting_Memories_2026_UI::FIELD ); ?>" type="text" x-model="rename.name" :id="$id('subjects') + '-name'" :disabled="busy || 'deprecated' === current.status">
						</div>
						<button class="<?php echo esc_attr( $smem_btn_primary ); ?>" type="submit" :disabled="busy || 'deprecated' === current.status || rename.name.trim() === current.canonical_name"><?php esc_html_e( 'Rename', 'scouting-memories-2026' ); ?></button>
					</div>
					<label class="mt-2 inline-flex items-center gap-2">
						<input type="checkbox" x-model="rename.keepOld" :disabled="busy">
						<?php esc_html_e( 'Keep the old name as another name', 'scouting-memories-2026' ); ?>
					</label>
				</form>

				<div class="mb-6">
					<h3 class="<?php echo esc_attr( $smem_section_title ); ?>"><?php esc_html_e( 'Other names', 'scouting-memories-2026' ); ?></h3>
					<p class="mb-2 text-sm" x-show="! (current.aliases || []).length"><?php esc_html_e( 'None yet.', 'scouting-memories-2026' ); ?></p>
					<ul class="mb-2 list-none pl-0">
						<template x-for="alias in (current.aliases || [])" :key="alias">
							<li class="mb-1 flex items-center justify-between gap-2 rounded-md border border-line px-3 py-1">
								<span x-text="alias"></span>
								<button class="<?php echo esc_attr( $smem_btn_small ); ?>" type="button" :disabled="busy" x-on:click="removeAlias(alias)" :aria-label="<?php echo esc_attr( wp_json_encode( __( 'Remove', 'scouting-memories-2026' ) ) ); ?> + ' ' + alias"><?php esc_html_e( 'Remove', 'scouting-memories-2026' ); ?></button>
							</li>
						</template>
					</ul>
					<form class="flex flex-wrap items-end gap-2" x-on:submit.prevent="addAlias()">
						<div class="min-w-0 flex-auto">
							<label class="sr-only" :for="$id('subjects') + '-alias'"><?php esc_html_e( 'Another name', 'scouting-memories-2026' ); ?></label>
							<input class="<?php echo esc_attr( Scouting_Memories_2026_UI::FIELD ); ?>" type="text" x-model="newAlias" :id="$id('subjects') + '-alias'" :disabled="busy" placeholder="<?php esc_attr_e( 'Another name', 'scouting-memories-2026' ); ?>">
						</div>
						<button class="<?php echo esc_attr( $smem_btn_secondary ); ?>" type="submit" :disabled="busy || ! newAlias.trim()"><?php esc_html_e( 'Add name', 'scouting-memories-2026' ); ?></button>
					</form>
				</div>

				<div class="mb-6">
					<h3 class="<?php echo esc_attr( $smem_section_title ); ?>"><?php esc_html_e( 'State', 'scouting-memories-2026' ); ?></h3>
					<div class="flex flex-wrap gap-2">
						<template x-if="'candidate' === current.status">
							<button class="<?php echo esc_attr( $smem_btn_success ); ?>" type="button" :disabled="busy" x-on:click="change('/approve', {}, text.approved)"><?php esc_html_e( 'Approve', 'scouting-memories-2026' ); ?></button>
						</template>
						<template x-if="'verified' !== current.verification_status && 'deprecated' !== current.status">
							<button class="<?php echo esc_attr( $smem_btn_secondary ); ?>" type="button" :disabled="busy" x-on:click="change('/verify', {}, text.verified)"><?php esc_html_e( 'Mark as checked', 'scouting-memories-2026' ); ?></button>
						</template>
						<template x-if="'candidate' !== current.status">
							<button class="<?php echo esc_attr( $smem_btn_secondary ); ?>" type="button" :disabled="busy" x-on:click="change('/candidate', {}, text.candidate)"><?php esc_html_e( 'Back to candidate', 'scouting-memories-2026' ); ?></button>
						</template>
						<template x-if="'approved' === current.status">
							<button class="<?php echo esc_attr( $smem_btn_danger ); ?>" type="button" :disabled="busy" x-on:click="confirming = 'deprecate'"><?php esc_html_e( 'Retire', 'scouting-memories-2026' ); ?></button>
						</template>
						<template x-if="'candidate' === current.status">
							<button class="<?php echo esc_attr( $smem_btn_danger ); ?>" type="button" :disabled="busy" x-on:click="confirming = 'remove'"><?php esc_html_e( 'Remove', 'scouting-memories-2026' ); ?></button>
						</template>
					</div>
					<template x-if="'deprecate' === confirming">
						<div class="mt-4 rounded-md border border-red/40 bg-red/10 p-4" role="group">
							<p class="mb-4"><?php esc_html_e( 'Retire this subject? It is no longer offered for new filings. Memories already filed under it keep it, and Back to candidate brings it back.', 'scouting-memories-2026' ); ?></p>
							<div class="flex flex-wrap gap-2">
								<button class="<?php echo esc_attr( $smem_btn_secondary ); ?>" type="button" x-init="$nextTick(() => $el.focus())" x-on:click="confirming = ''"><?php esc_html_e( 'No, keep it', 'scouting-memories-2026' ); ?></button>
								<button class="<?php echo esc_attr( $smem_btn_danger ); ?>" type="button" :disabled="busy" x-on:click="change('/deprecate', {}, text.deprecated)"><?php esc_html_e( 'Yes, retire it', 'scouting-memories-2026' ); ?></button>
							</div>
						</div>
					</template>
					<template x-if="'remove' === confirming">
						<div class="mt-4 rounded-md border border-red/40 bg-red/10 p-4" role="group">
							<p class="mb-4"><?php esc_html_e( 'Remove this candidate from the dictionary? Nothing was ever filed under it.', 'scouting-memories-2026' ); ?></p>
							<div class="flex flex-wrap gap-2">
								<button class="<?php echo esc_attr( $smem_btn_secondary ); ?>" type="button" x-init="$nextTick(() => $el.focus())" x-on:click="confirming = ''"><?php esc_html_e( 'No, keep it', 'scouting-memories-2026' ); ?></button>
								<button class="<?php echo esc_attr( $smem_btn_danger ); ?>" type="button" :disabled="busy" x-on:click="change('/remove', {}, text.removed)"><?php esc_html_e( 'Yes, remove it', 'scouting-memories-2026' ); ?></button>
							</div>
						</div>
					</template>
				</div>

				<template x-if="'deprecated' !== current.status">
					<form x-on:submit.prevent="confirming = 'merge'">
						<h3 class="<?php echo esc_attr( $smem_section_title ); ?>"><label :for="$id('subjects') + '-merge'"><?php esc_html_e( 'Merge into another subject', 'scouting-memories-2026' ); ?></label></h3>
						<p class="<?php echo esc_attr( Scouting_Memories_2026_UI::HELP ); ?>"><?php esc_html_e( 'For a duplicate: its names and its filed memories move to the subject you pick, and this one is retired.', 'scouting-memories-2026' ); ?></p>
						<div class="flex flex-wrap items-end gap-2">
							<select class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::SELECT, 'min-w-0 flex-auto' ) ); ?>" x-model="mergeInto" x-on:focus="loadMergeChoices()" x-on:pointerdown="loadMergeChoices()" :id="$id('subjects') + '-merge'" :disabled="busy">
								<option value=""><?php esc_html_e( 'Choose a subject of the same kind', 'scouting-memories-2026' ); ?></option>
								<template x-for="one in mergeChoices" :key="one.entry_key">
									<option :value="one.entry_key" x-text="one.canonical_name"></option>
								</template>
							</select>
							<button class="<?php echo esc_attr( $smem_btn_danger ); ?>" type="submit" :disabled="busy || ! mergeInto"><?php esc_html_e( 'Merge', 'scouting-memories-2026' ); ?></button>
						</div>
						<template x-if="'merge' === confirming">
							<div class="mt-4 rounded-md border border-red/40 bg-red/10 p-4" role="group">
								<p class="mb-4"><?php esc_html_e( 'Merge this subject into the one you picked?', 'scouting-memories-2026' ); ?></p>
								<div class="flex flex-wrap gap-2">
									<button class="<?php echo esc_attr( $smem_btn_secondary ); ?>" type="button" x-init="$nextTick(() => $el.focus())" x-on:click="confirming = ''"><?php esc_html_e( 'No', 'scouting-memories-2026' ); ?></button>
									<button class="<?php echo esc_attr( $smem_btn_danger ); ?>" type="button" :disabled="busy" x-on:click="merge()"><?php esc_html_e( 'Yes, merge', 'scouting-memories-2026' ); ?></button>
								</div>
							</div>
						</template>
					</form>
				</template>
			</div>
		</section>
	</template>

	<?php // The subjects, as a table that scrolls sideways on a small screen. ?>
	<div class="relative overflow-x-auto" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'Subjects: scrolls sideways', 'scouting-memories-2026' ); ?>" :aria-busy="loading ? 'true' : 'false'">
		<table class="<?php echo esc_attr( Scouting_Memories_2026_UI::TABLE ); ?>" data-subjects="list">
			<thead>
				<tr class="border-b border-line text-left">
					<th class="p-2" scope="col"><?php esc_html_e( 'Subject', 'scouting-memories-2026' ); ?></th>
					<th class="p-2" scope="col"><?php esc_html_e( 'Kind', 'scouting-memories-2026' ); ?></th>
					<th class="p-2" scope="col"><?php esc_html_e( 'State', 'scouting-memories-2026' ); ?></th>
					<th class="p-2 text-right" scope="col"><?php esc_html_e( 'Memories', 'scouting-memories-2026' ); ?></th>
					<th class="p-2" scope="col"><span class="sr-only"><?php esc_html_e( 'Open', 'scouting-memories-2026' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<template x-for="entry in entries" :key="entry.entry_key">
					<tr class="border-b border-line">
						<td class="p-2" x-text="entry.canonical_name"></td>
						<td class="p-2" x-text="domainName(entry.domain)"></td>
						<td class="p-2" x-text="statusName(entry.status)"></td>
						<td class="p-2 text-right" x-text="entry.memories ?? 0"></td>
						<td class="p-2 text-right"><button class="<?php echo esc_attr( $smem_btn_small ); ?>" type="button" :disabled="busy" x-on:click="open(entry.entry_key)" :aria-label="<?php echo esc_attr( wp_json_encode( __( 'Edit', 'scouting-memories-2026' ) ) ); ?> + ' ' + entry.canonical_name"><?php esc_html_e( 'Edit', 'scouting-memories-2026' ); ?></button></td>
					</tr>
				</template>
			</tbody>
		</table>
	</div>

	<nav class="mt-2 flex items-center gap-2" aria-label="<?php esc_attr_e( 'Pages of subjects', 'scouting-memories-2026' ); ?>" x-show="pages > 1">
		<button class="<?php echo esc_attr( $smem_btn_small ); ?>" type="button" :disabled="loading || page === 0" x-on:click="go(-1)"><?php esc_html_e( 'Previous', 'scouting-memories-2026' ); ?></button>
		<span class="text-sm" x-text="(page + 1) + ' / ' + pages"></span>
		<button class="<?php echo esc_attr( $smem_btn_small ); ?>" type="button" :disabled="loading || page + 1 >= pages" x-on:click="go(1)"><?php esc_html_e( 'Next', 'scouting-memories-2026' ); ?></button>
	</nav>
</div>
