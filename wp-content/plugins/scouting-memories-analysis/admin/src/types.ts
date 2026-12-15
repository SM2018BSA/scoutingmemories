// What the plugin's own addresses (sm-analysis/v1) hand to the Laboratory.

/** What the page is given as it loads (LaboratoryScreen.php). */
export interface Boot {
	root: string;
	nonce: string;
	mayDecide: boolean;
	scanUrl: string;
	reportsUrl: string;
}

export interface ApiError {
	code: string;
	message: string;
}

/** Shared contract, section 5.7: every answer says whether it worked and, if not, why. */
export interface Answer {
	ok: boolean;
	errors: ApiError[];
}

export type Show = 'open' | 'approved' | 'rejected' | 'everyday' | 'all';
export type Status = 'new' | 'approved' | 'rejected' | 'sent';
export type SuggestionType = 'subject' | 'taxonomy_term' | 'classification_rule' | 'discovery_card';

export interface PluginState {
	state: 'on' | 'off' | 'version';
	version: string;
	ready: boolean;
	message: string;
}

export interface Overview {
	/** The number of a scan that has not finished yet; 0 when there is none. */
	waiting: number;
	run: null | {
		run_id: number;
		mode_label: string;
		finished_at: string;
		documents: number;
		public_documents: number;
	};
	counts: Record<Show, number>;
	placements: Record<string, string>;
	states: Record<Status, string>;
	taxonomy: PluginState;
	discovery: PluginState;
}

export interface CandidateRow {
	recommendation_id: number;
	title: string;
	score: number;
	placement: string;
	placement_label: string;
	public_memories: number;
	named: number;
	repeated: number;
	passing: number;
	inside: string;
	goes_with: string;
	is_subject_value: boolean;
	everyday: boolean;
	suggestions: { type: SuggestionType; status: Status }[];
}

export interface Suggestion {
	recommendation_id: number;
	type: SuggestionType;
	label: string;
	summary: string;
	/** Why it is suggested, for a card; '' for the other kinds. */
	reason: string;
	status: Status;
	status_label: string;
	decided_at: string;
	sent_ref: string;
	sent_to: string;
	/** What the person still has to do about what was sent; '' when nothing. */
	notice: string;
	edit_url: string;
	/** What its collection is today; '' when it has none. */
	collection_state: '' | 'published' | 'draft' | 'gone' | 'unknown';
}

export interface Candidate {
	recommendation_id: number;
	subject_key: string;
	title: string;
	phrase: string;
	score: number;
	score_parts: { points: number; why: string }[];
	placement: string;
	placement_label: string;
	public_memories: number;
	named: number;
	repeated: number;
	passing: number;
	is_subject_value: boolean;
	in_index: string;
	approved_subject: string;
	/** The published collections that list that approved subject. */
	listed_by: string[];
	phrases: { term: string; document_frequency: number; tfidf: number }[];
	inside: string;
	inside_id: number;
	goes_with: string;
	narrower: string[];
	other_spellings: string[];
	pieces: string[];
	found_with: string[];
	overlap_terms: { taxonomy: string; name: string; shared: number; memories: number }[];
	overlap_collections: { collection_id: number; title: string; shared: number }[];
	everyday: boolean;
	suggestions: Suggestion[];
	preview: {
		title: string;
		description: string;
		expected_count: number;
		kinds: { name: string; count: number }[];
		listed_now: number | null;
		entry_key: string;
	};
}

export interface MemoryRow {
	post_id: number;
	title: string;
	url: string;
	times: number;
	where: string;
	named: boolean;
}

export interface EverydayWord {
	phrase: string;
	title: string;
	added_at: string;
}

/** What sending an approved recommendation on answered. */
export interface Sending extends Answer {
	reference?: string;
	already_there?: boolean;
	/** The key of the dictionary entry that already holds the subject's name. */
	held_under?: string;
	edit_url?: string;
	/** The subjects a draft collection was made without. */
	skipped_terms?: { taxonomy: string; slug: string }[];
}

/** What can be done to every ticked candidate at once. */
export type TickedAction = 'approve' | 'reject' | 'take_back' | 'set_aside';

/** What one press of a "with the ticked" button did. */
export interface TickedAnswer extends Answer {
	candidates?: number;
	changed?: number;
	left?: number;
	sent?: number;
	waiting?: number;
	reasons?: { title: string; message: string }[];
	not_reached?: number[];
}

export interface DecisionAnswer extends Answer {
	suggestion?: Suggestion;
	sending?: Sending | null;
}

// ---- The tab "Recommended hierarchy" -------------------------------------------------------

export type Verdict = 'recommended' | 'not_enough' | 'missing' | 'seen' | 'waits';

export interface Part {
	label: string;
	memories: number;
}

export interface HierarchyNeeds {
	kind: 'none' | 'subject' | 'approved_subject' | 'discovery_grouping';
	words: string;
	state: '' | 'approved' | 'proposed' | 'not_asked';
	state_label: string;
	entry_key: string;
	phrases: string[];
	exclude: string[];
	/** One of these words must be there too. */
	with: string[];
	/** Names written with a number, in words: "a region with its number". */
	patterns: string[];
	may_propose: boolean;
}

export interface HierarchyLine {
	key: string;
	recommendation_id: number;
	title: string;
	parent_key: string;
	depth: number;
	examine: string;
	section: string;
	origin: 'scan' | 'manual';
	origin_label: string;
	placement: string;
	placement_label: string;
	verdict: Verdict;
	verdict_label: string;
	memories: number;
	/** What visitors see in its published collection now; null when it has none or it is not known here. */
	visitors: number | null;
	/** Both numbers, which is which, and why they differ: for the row and in full. */
	numbers_short: string;
	numbers_words: string;
	/** In the tree because it was approved or has a collection, though the scan would not recommend it today. */
	kept: boolean;
	kept_words: string;
	passing: number;
	pdf_once: number;
	filed: number | null;
	presentation: string;
	presentation_label: string;
	presentation_words: string;
	lists: string;
	status: Status;
	status_label: string;
	may_decide: boolean;
	may_take_back: boolean;
	may_remove: boolean;
	sent_ref: string;
	collection_id: number;
	collection_url: string;
	/** What its collection is today: '' when the line has none. */
	collection_state: '' | 'published' | 'draft' | 'gone' | 'unknown';
	collection_label: string;
	collection_words: string;
	/** True when the collection was made from this tab. */
	made_here: boolean;
	/** Its collection was removed, so it can be made wanted again. */
	may_make_again: boolean;
	/** The title of the series' collection that shows this edition; '' otherwise. */
	shown_inside: string;
	/** What that collection shows of this edition now, in a sentence. */
	inside_words: string;
	sent_note: string;
	exists_as: null | { collection_id: number; title: string };
	reasons: string[];
	missing_data: string[];
	needs: HierarchyNeeds;
	groups: { key: string; label: string; names: number; memories: number }[];
	groups_total: number;
	found: { phrase: string; memories: number; is_pattern: boolean }[];
	registry: null | { sentence: string; with_memories: number };
	under: null | { lines: number; distinct: number; added_up: number };
	siblings: { key: string; title: string; shared: number; share: number; much_the_same: boolean }[];
	published: { collection_id: number; title: string; memories: number; shared: number; share: number }[];
	by_category: Part[];
	by_decade: Part[];
	by_state: Part[];
	/** Only on a line that was asked for by itself. */
	memories_shown?: { post_id: number; title: string; url: string }[];
}

export interface OtherPlugin {
	state: 'on' | 'off' | 'version';
	can: boolean;
	words: string;
}

export interface HierarchyAccount {
	title: string;
	public: number;
	unplaced: number;
	nowhere: number;
	found_in: { key: string; title: string; shared: number }[];
	subjects: Part[];
	phrases: { phrase: string; memories: number; known_as: string }[];
	by_category: Part[];
	by_decade: Part[];
	by_state: Part[];
	memories: { post_id: number; title: string; url: string }[];
}

export interface ConditionKind {
	taxonomy: string;
	label: string;
	terms: { slug: string; label: string; memories: number }[];
}

export interface HierarchyTree {
	run: null | { run_id: number; finished_at: string; mode_label: string; with_pdf: boolean; public: number };
	built?: boolean;
	smallest?: number;
	lines: HierarchyLine[];
	counts?: Record<string, number>;
	/** The collections made from here and what each is today, in words. */
	made_words?: string;
	account?: HierarchyAccount | null;
	rules?: string[];
	modes?: { value: string; label: string }[];
	parents?: { value: string; label: string }[];
	kinds?: ConditionKind[];
	taxonomy?: OtherPlugin;
	discovery?: OtherPlugin;
	may_decide?: boolean;
	may_make_drafts?: boolean;
}

export interface ManualCondition {
	taxonomy: string;
	slug: string;
	has: boolean;
}

export interface ManualInput {
	title: string;
	parent_key: string;
	presentation: string;
	lists: 'collections' | 'terms' | 'phrases';
	conditions: ManualCondition[];
	phrases: string;
	inherit: boolean;
}

export interface LineAnswer extends Answer {
	line?: HierarchyLine;
	/** What the historical dictionary said when the line's subject and rule were proposed; null when it needs none. */
	proposal?: null | (Answer & { entry?: Answer & { already_there?: boolean }; rule?: Answer & { already_there?: boolean } });
	entry?: Answer & { already_there?: boolean };
	rule?: Answer & { already_there?: boolean };
}

export interface DraftsAnswer extends Answer {
	made?: { key: string; title: string; collection_id: number; parent_id: number; edit_url: string; left_out: string }[];
	there?: { key: string; title: string; collection_id: number }[];
	waiting?: { key: string; title: string; parent_title: string }[];
	refused?: { key: string; title: string; message: string }[];
	message?: string;
}
