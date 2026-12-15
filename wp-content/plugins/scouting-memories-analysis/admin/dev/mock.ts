/**
 * A stand-in for the server, for looking at the page on this computer (npm run dev).
 *
 * It answers the page's requests from a handful of made-up candidates kept in memory, with
 * the same rules as the server: a rule needs its subject first, a card's draft collection
 * needs Discovery, what was sent can no longer be changed. Nothing here is part of the
 * built page: laboratory.js does not contain this file.
 */
import type { Candidate, CandidateRow, EverydayWord, Overview, Status, Suggestion, SuggestionType } from '../src/types';

interface Made {
	candidate: Candidate;
	everyday: boolean;
}

let nextId = 100;
const LABELS: Record<SuggestionType, string> = {
	subject: 'Add it to the historical dictionary',
	taxonomy_term: 'Add it to the historical dictionary, inside a wider subject',
	classification_rule: 'A draft rule that finds its memories',
	discovery_card: 'A discovery card',
};
const STATES: Record<Status, string> = { new: 'Not decided', approved: 'Approved', rejected: 'Rejected', sent: 'Sent on' };

function make(title: string, score: number, placement: [string, string], named: number, repeated: number, inside = '', narrower: string[] = []): Made {
	const phrase = title.toLowerCase();
	const key = phrase.replace(/[^a-z0-9]+/g, '-');
	const suggestion = (type: SuggestionType, summary: string): Suggestion => ({
		recommendation_id: nextId++,
		type,
		label: LABELS[type],
		summary,
		reason: type === 'discovery_card' ? `${named} public memories name "${title}" in the title or the Subject field. ${repeated} more repeat it in their description or PDF text.` : '',
		status: 'new',
		status_label: STATES.new,
		decided_at: '',
		sent_ref: '',
		sent_to: '',
		notice: '',
		edit_url: '',
		collection_state: '',
	});
	const suggestions = [
		suggestion(inside ? 'taxonomy_term' : 'subject', `A candidate entry "${title}" (key ${key})${inside ? `, inside "${inside}"` : ''}. It is unverified and unapproved until a historian approves it in the historical dictionary.`),
		suggestion('classification_rule', `A draft rule: a memory that holds "${phrase}" is suggested for this subject; the title or the Subject field makes it "mainly about". A draft rule files nothing by itself, and every result goes to review.`),
		suggestion('discovery_card', `A card "${title}" (${placement[1]}) fed by this subject, expected to hold about ${named + repeated} public memories once they are filed.`),
	];
	return {
		everyday: false,
		candidate: {
			recommendation_id: suggestions[2].recommendation_id,
			subject_key: key,
			title,
			phrase,
			score,
			score_parts: [
				{ points: Math.round(score * 0.45), why: `${named} public memories name it in the title or the Subject field.` },
				{ points: Math.round(score * 0.25), why: `${named + repeated} of the ${named + repeated} public memories that hold it are about it; the rest mention it in passing.` },
				{ points: Math.round(score * 0.15), why: `It is in ${named + repeated} of 2030 public memories, so it tells memories apart.` },
				{ points: score - Math.round(score * 0.45) - Math.round(score * 0.25) - Math.round(score * 0.15), why: `${repeated} more public memories repeat it in their description or PDF text.` },
			],
			placement: placement[0],
			placement_label: placement[1],
			public_memories: named + repeated,
			named,
			repeated,
			passing: Math.round(repeated / 2),
			is_subject_value: score > 70,
			in_index: '',
			approved_subject: '',
			listed_by: [],
			phrases: [{ term: phrase, document_frequency: named + repeated, tfidf: 12.55 }, ...narrower.map((one, index) => ({ term: one, document_frequency: 14 - index * 5, tfidf: 11.73 - index }))],
			inside,
			inside_id: 0,
			goes_with: '',
			narrower,
			other_spellings: phrase.endsWith('s') ? [] : [`${phrase}s`],
			pieces: [],
			found_with: ['collection', 'national', 'scouts'],
			overlap_terms: [
				{ taxonomy: 'Camp', name: 'camp russell', shared: Math.round(named * 0.8), memories: 843 },
				{ taxonomy: 'Council', name: 'general herkimer', shared: Math.round(named * 0.7), memories: 851 },
			],
			overlap_collections: [],
			everyday: false,
			suggestions,
			preview: {
				title,
				description: '',
				expected_count: named + repeated,
				kinds: [
					{ name: 'Memorabilia', count: Math.round((named + repeated) * 0.7) },
					{ name: 'History', count: Math.round((named + repeated) * 0.6) },
					{ name: 'Photographs', count: Math.round((named + repeated) * 0.1) },
				],
				listed_now: null,
				entry_key: key,
			},
		},
	};
}

const made: Made[] = [
	make('Jamboree', 78, ['primary', 'A main card'], 42, 8, '', ['national jamboree', 'jubilee jamboree']),
	make('Order of the Arrow', 74, ['primary', 'A main card'], 61, 22),
	make('National Jamboree', 58, ['nested', 'Inside another card'], 12, 2, 'jamboree'),
	make('Wood Badge', 55, ['secondary', 'A smaller card'], 9, 4),
	make('Meeting', 41, ['secondary', 'A smaller card'], 18, 30),
	make('Neckerchief', 33, ['future', 'Needs more content first'], 3, 1),
];
made[2].candidate.inside_id = made[0].candidate.recommendation_id;
const words: EverydayWord[] = [];
const dictionary = new Set<string>();
/**
 * How the look is set: in the address (?discovery, ?readonly), or on the html element
 * (data-look="discovery readonly") for a preview pane that shows one file and no address.
 */
function wants(what: string): boolean {
	return new URLSearchParams(location.search).has(what) || (document.documentElement.dataset.look ?? '').split(' ').includes(what);
}
const discoveryOn = wants('discovery');

function find(id: number): { one: Made; suggestion: Suggestion } | null {
	for (const one of made) {
		const suggestion = one.candidate.suggestions.find((item) => item.recommendation_id === id);
		if (suggestion) {
			return { one, suggestion };
		}
	}
	return null;
}

function shows(one: Made, show: string): boolean {
	const states = one.candidate.suggestions.map((item) => item.status);
	switch (show) {
		case 'open':
			return !one.everyday && states.includes('new');
		case 'approved':
			return !one.everyday && (states.includes('approved') || states.includes('sent'));
		case 'rejected':
			return !one.everyday && states.every((state) => state === 'rejected');
		case 'everyday':
			return one.everyday;
		default:
			return true;
	}
}

function overview(): Overview {
	const count = (show: string): number => made.filter((one) => shows(one, show)).length;
	return {
		waiting: 0,
		run: { run_id: 29, mode_label: 'Everything, with PDF text (full)', finished_at: '2026-12-03 13:44:12', documents: 2050, public_documents: 2030 },
		counts: { open: count('open'), approved: count('approved'), rejected: count('rejected'), everyday: count('everyday'), all: made.length },
		placements: { primary: 'A main card', secondary: 'A smaller card', nested: 'Inside another card', related: 'Belongs with another card', future: 'Needs more content first' },
		states: STATES,
		taxonomy: { state: 'on', version: '1.1.0', ready: true, message: 'Scouting Memories Taxonomy is switched on. Approving a subject or a rule sends it there as a candidate entry or a draft rule.' },
		discovery: discoveryOn
			? { state: 'on', version: '1.1.0', ready: true, message: 'Scouting Memories Discovery is switched on. An approved card can be made into a draft collection there.' }
			: { state: 'off', version: '', ready: false, message: 'Scouting Memories Discovery is not switched on. Approving a card still works here; no draft collection can be made until Discovery offers it.' },
	};
}

function row(one: Made): CandidateRow {
	const c = one.candidate;
	return {
		recommendation_id: c.recommendation_id,
		title: c.title,
		score: c.score,
		placement: c.placement,
		placement_label: c.placement_label,
		public_memories: c.public_memories,
		named: c.named,
		repeated: c.repeated,
		passing: c.passing,
		inside: c.inside,
		goes_with: c.goes_with,
		is_subject_value: c.is_subject_value,
		everyday: one.everyday,
		suggestions: c.suggestions.map((item) => ({ type: item.type, status: item.status })),
	};
}

function set(suggestion: Suggestion, status: Status): void {
	suggestion.status = status;
	suggestion.status_label = STATES[status];
	suggestion.decided_at = status === 'new' ? '' : '2026-12-03 14:02:10';
}

/** Sends an approved suggestion on, with the server's order rules. */
function send(one: Made, suggestion: Suggestion): { ok: boolean; errors: { code: string; message: string }[]; already_there?: boolean; held_under?: string; edit_url?: string; skipped_terms?: { taxonomy: string; slug: string }[] } {
	const key = one.candidate.subject_key;
	const refuse = (code: string, message: string) => ({ ok: false, errors: [{ code, message }] });
	if (suggestion.status === 'sent') {
		return { ok: true, errors: [], already_there: true };
	}
	if (suggestion.type === 'discovery_card') {
		if (!discoveryOn) {
			return refuse('not_found', 'Scouting Memories Discovery is not switched on.');
		}
		set(suggestion, 'sent');
		suggestion.sent_ref = 'collection:9001';
		suggestion.sent_to = 'A draft discovery collection, number 9001.';
		suggestion.edit_url = '#draft-collection-9001';
		// As on the server: a subject that is not in the dictionary has no term yet, so the
		// Discovery plugin leaves it out of the draft and says so.
		if (!dictionary.has(key)) {
			suggestion.notice = `The draft collection was made without its subject "${key}": that subject does not exist on the site yet, so the Discovery plugin left it out. Open the draft collection and pick a subject there. Until one is picked, the collection lists nothing.`;
			return { ok: true, errors: [], edit_url: suggestion.edit_url, skipped_terms: [{ taxonomy: 'sm_subject', slug: key }] };
		}
		return { ok: true, errors: [], edit_url: suggestion.edit_url, skipped_terms: [] };
	}
	if (suggestion.type === 'classification_rule') {
		if (!dictionary.has(key)) {
			return refuse('conflict', `The subject "${one.candidate.title}" is not in the historical dictionary yet. Approve the subject first, then send this rule.`);
		}
		// A rule's key begins with the key the dictionary knows its subject by.
		const under = key === 'national-jamboree' ? 'national-jamborees' : key;
		set(suggestion, 'sent');
		suggestion.sent_ref = `rule:${under}/title-or-subject`;
		suggestion.sent_to = `In the classification rules as the draft rule "${under}/title-or-subject".`;
		return { ok: true, errors: [] };
	}
	// As on the server: the dictionary is asked for the name before the wider subject is
	// asked for. It already holds "National Jamboree" as another name of its entry "National
	// Jamborees", so nothing is added and that entry's key is used.
	if (key === 'national-jamboree') {
		dictionary.add(key);
		set(suggestion, 'sent');
		suggestion.sent_ref = 'entry:national-jamborees';
		suggestion.sent_to = 'The historical dictionary already holds this name, in the entry "National Jamborees" (key national-jamborees). That entry is used from here on: for the rule and for the narrower subjects.';
		return { ok: true, errors: [], already_there: true, held_under: 'national-jamborees' };
	}
	if (one.candidate.inside && !dictionary.has(one.candidate.inside)) {
		return refuse('conflict', `The wider subject "${one.candidate.inside}" is not in the historical dictionary yet. Approve that one first, then send this one.`);
	}
	dictionary.add(key);
	set(suggestion, 'sent');
	suggestion.sent_ref = `entry:${key}`;
	suggestion.sent_to = `In the historical dictionary as the candidate entry "${key}".`;
	return { ok: true, errors: [] };
}

function answer(method: string, path: string, query: URLSearchParams, body: Record<string, unknown>): unknown {
	const notFound = { ok: false, errors: [{ code: 'not_found', message: 'The newest finished scan has no such candidate. Load the page again: a new scan may have finished.' }] };
	let match: RegExpMatchArray | null;

	if (path === '/hierarchy') {
		// The made-up server holds no hierarchy: the tab then says that no scan has finished.
		return { ok: true, errors: [], run: null, built: false, lines: [], counts: {}, rules: [], may_decide: !wants('readonly') };
	}
	if (path === '/laboratory') {
		return { ok: true, errors: [], overview: overview(), may_decide: !wants('readonly') };
	}
	if (path === '/candidates') {
		const search = (query.get('search') ?? '').toLowerCase();
		const placement = query.get('placement') ?? '';
		const found = made.filter((one) => shows(one, query.get('show') ?? 'open') && (placement === '' || one.candidate.placement === placement) && one.candidate.title.toLowerCase().includes(search));
		return { ok: true, errors: [], total: found.length, rows: found.map(row), per_page: 25 };
	}
	if ((match = path.match(/^\/candidates\/(\d+)\/memories$/))) {
		const one = made.find((item) => item.candidate.recommendation_id === Number(match![1]));
		if (!one) {
			return notFound;
		}
		const page = Number(query.get('page') ?? 1);
		const total = one.candidate.public_memories;
		const rows = Array.from({ length: Math.max(0, Math.min(20, total - (page - 1) * 20)) }, (_, index) => {
			const number = (page - 1) * 20 + index + 1;
			return { post_id: 3000 + number, title: `${one.candidate.title}: memory ${number}`, url: `#memory-${3000 + number}`, times: number <= one.candidate.named ? 2 : 4, where: number <= one.candidate.named ? 'Title, Description' : 'PDF text', named: number <= one.candidate.named };
		});
		return { ok: true, errors: [], total, rows, per_page: 20 };
	}
	if ((match = path.match(/^\/candidates\/(\d+)$/))) {
		const found = find(Number(match[1]));
		return found ? { ok: true, errors: [], candidate: { ...found.one.candidate, everyday: found.one.everyday } } : notFound;
	}
	if ((match = path.match(/^\/recommendations\/(\d+)\/(decision|send)$/)) && method === 'POST') {
		const found = find(Number(match[1]));
		if (!found) {
			return notFound;
		}
		const { one, suggestion } = found;
		if (match[2] === 'send') {
			const sending = send(one, suggestion);
			return { ok: sending.ok, errors: sending.errors, suggestion, sending };
		}
		const decision = String(body.decision) as Status;
		if (suggestion.status === 'sent') {
			return { ok: false, errors: [{ code: 'conflict', message: 'This has already been sent on, so it can no longer be changed here. Change it where it was sent.' }] };
		}
		set(suggestion, decision);
		const sending = decision === 'approved' && suggestion.type !== 'discovery_card' ? send(one, suggestion) : null;
		return { ok: true, errors: [], suggestion, sending };
	}
	if (path === '/candidates/ticked' && method === 'POST') {
		const ids = (body.ids as number[]) ?? [];
		let changed = 0;
		let left = 0;
		let sent = 0;
		for (const id of ids) {
			const found = find(id);
			if (!found) {
				continue;
			}
			if (body.action === 'set_aside') {
				found.one.everyday = true;
				words.push({ phrase: found.one.candidate.phrase, title: found.one.candidate.title, added_at: '2026-12-03 14:05:00' });
				changed++;
				continue;
			}
			for (const suggestion of found.one.candidate.suggestions) {
				const touch = body.action === 'take_back' ? suggestion.status === 'approved' || suggestion.status === 'rejected' : suggestion.status === 'new';
				if (!touch) {
					left += suggestion.status === 'new' ? 0 : 1;
					continue;
				}
				set(suggestion, body.action === 'approve' ? 'approved' : body.action === 'reject' ? 'rejected' : 'new');
				changed++;
				if (body.action === 'approve' && suggestion.type !== 'discovery_card' && send(found.one, suggestion).ok) {
					sent++;
				}
			}
		}
		return { ok: true, errors: [], candidates: ids.length, changed, left, sent, waiting: 0, reasons: [], not_reached: [] };
	}
	if (path === '/everyday-words/put-back-ticked' && method === 'POST') {
		const phrases = (body.phrases as string[]) ?? [];
		let changed = 0;
		for (const phrase of phrases) {
			const index = words.findIndex((word) => word.phrase === phrase);
			if (index >= 0) {
				words.splice(index, 1);
				made.filter((one) => one.candidate.phrase === phrase).forEach((one) => (one.everyday = false));
				changed++;
			}
		}
		return { ok: true, errors: [], changed };
	}
	if (path === '/everyday-words' && method === 'GET') {
		return { ok: true, errors: [], words };
	}
	if (path === '/everyday-words' && method === 'POST') {
		const found = find(Number(body.recommendation_id));
		if (!found) {
			return notFound;
		}
		found.one.everyday = true;
		words.push({ phrase: found.one.candidate.phrase, title: found.one.candidate.title, added_at: '2026-12-03 14:05:00' });
		return { ok: true, errors: [], phrase: found.one.candidate.phrase };
	}
	if (path === '/everyday-words/put-back' && method === 'POST') {
		const index = words.findIndex((word) => word.phrase === body.phrase);
		if (index < 0) {
			return { ok: false, errors: [{ code: 'not_found', message: 'That word is not on the list of everyday words.' }] };
		}
		words.splice(index, 1);
		made.filter((one) => one.candidate.phrase === body.phrase).forEach((one) => (one.everyday = false));
		return { ok: true, errors: [] };
	}
	return notFound;
}

// A whole address, so the stand-in also works when the page is opened as a file.
const ROOT = 'http://mock.invalid/api';
window.smaLaboratory = { root: ROOT, nonce: 'mock', mayDecide: true, scanUrl: '#scan', reportsUrl: '#reports' };

window.fetch = async (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
	const url = new URL(String(input));
	const body = typeof init?.body === 'string' ? (JSON.parse(init.body) as Record<string, unknown>) : {};
	const data = answer(init?.method ?? 'GET', url.pathname.slice(new URL(ROOT).pathname.length), url.searchParams, body);
	await new Promise((resolve) => setTimeout(resolve, 120));
	return new Response(JSON.stringify(data), { status: 200, headers: { 'Content-Type': 'application/json' } });
};
