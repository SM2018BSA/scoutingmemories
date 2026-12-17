/**
 * The My Account page's Subjects tab, as Alpine data: the Historical Dictionaries of the
 * Scouting Memories Taxonomy plugin (theme/template-parts/account/subjects.php).
 *
 * One job: talk to that plugin's REST routes (namespace sm-taxonomy/v1) with fetch and hold
 * what the template shows. It lists, searches and filters the subjects, adds one, renames
 * it, adds and removes its other names, approves, marks as checked, deprecates, returns to
 * candidate, merges into another and removes a candidate. The plugin checks every request
 * against the logged-in person; nothing here decides who may do what.
 *
 * The template hands over, as data attributes on the element with x-data="subjectDictionary":
 *   data-endpoint  the REST address of the namespace
 *   data-nonce     the REST nonce of the logged-in person
 *   data-messages  the sentences this script says, already translated (JSON)
 */

const PER_PAGE = 50;

/** A sentence with %1$s, %2$s ... filled in. */
function say(sentence, ...values) {
	return String(sentence || '').replace(/%(\d)\$s/g, (all, n) =>
		String(values[Number(n) - 1] ?? '')
	);
}

function subjectDictionary() {
	return {
		// What the template handed over.
		endpoint: '',
		nonce: '',
		text: {},

		// The list.
		entries: [],
		domains: {},
		total: 0,
		page: 0,
		search: '',
		domain: '',
		status: 'all',
		loading: false,
		loaded: false,
		// Which list request is the newest: an older answer that arrives late is dropped.
		asked: 0,

		// What is said: `message` politely, `error` at once.
		message: '',
		error: '',
		busy: false,

		// Adding a subject.
		adding: false,
		draft: { name: '', domain: 'general', aliases: '' },

		// The open subject.
		current: null,
		rename: { name: '', keepOld: true },
		newAlias: '',
		mergeInto: '',
		mergeChoices: [],
		confirming: '',

		init() {
			const given = this.$el.dataset;
			this.endpoint = (given.endpoint || '').replace(/\/$/, '');
			this.nonce = given.nonce || '';
			try {
				this.text = JSON.parse(given.messages || '{}');
			} catch {
				this.text = {};
			}
			// The list is fetched when the tab is first seen, not on every page view.
			const seen = new IntersectionObserver((entries) => {
				if (entries.some((entry) => entry.isIntersecting)) {
					seen.disconnect();
					this.load(true);
				}
			});
			seen.observe(this.$el);
		},

		/** One request to the plugin. Always answers { ok, errors, ... }. */
		async send(method, path, data) {
			let url = this.endpoint + path;
			const init = {
				method,
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': this.nonce, Accept: 'application/json' },
			};
			if (method === 'GET' && data) {
				const query = new URLSearchParams();
				for (const [name, value] of Object.entries(data)) {
					if (value !== undefined && value !== null && value !== '') {
						query.set(name, String(value));
					}
				}
				if (query.toString()) {
					url += (url.includes('?') ? '&' : '?') + query.toString();
				}
			} else if (method !== 'GET') {
				init.headers['Content-Type'] = 'application/json';
				init.body = JSON.stringify(data || {});
			}
			try {
				const response = await fetch(url, init);
				let body = {};
				try {
					body = await response.json();
				} catch {
					body = {};
				}
				if (typeof body.ok === 'boolean' && Array.isArray(body.errors)) {
					return body;
				}
				const refused = response.status === 401 || response.status === 403;
				return {
					ok: false,
					errors: [
						{
							message: refused
								? this.text.notAllowed
								: say(this.text.failed, response.status),
						},
					],
				};
			} catch {
				return { ok: false, errors: [{ message: this.text.offline }] };
			}
		},

		/** The plugin's own words for what went wrong. */
		problem(answer) {
			return (answer.errors || [])
				.map((one) => one.message)
				.filter(Boolean)
				.join(' ');
		},

		get pages() {
			return Math.max(1, Math.ceil(this.total / PER_PAGE));
		},

		domainName(slug) {
			return this.domains[slug] || slug;
		},

		statusName(status) {
			return (this.text.statuses || {})[status] || status;
		},

		/** The list, from its first page when `fresh`. */
		async load(fresh = false) {
			if (fresh) {
				this.page = 0;
			}
			const ticket = ++this.asked;
			this.loading = true;
			this.error = '';
			this.message = '';
			const answer = await this.send('GET', '/entries', {
				status: this.status,
				domain: this.domain,
				search: this.search.trim(),
				limit: PER_PAGE,
				offset: this.page * PER_PAGE,
			});
			if (ticket !== this.asked) {
				return;
			}
			this.loading = false;
			this.loaded = true;
			if (!answer.ok) {
				this.error = this.problem(answer);
				return;
			}
			this.entries = answer.entries || [];
			this.total = Number(answer.total ?? this.entries.length);
			if (answer.domains && Object.keys(answer.domains).length) {
				this.domains = answer.domains;
			}
			this.message = this.entries.length
				? say(this.text.showing, this.entries.length, this.total)
				: this.text.none;
		},

		go(step) {
			const next = this.page + step;
			if (next >= 0 && next < this.pages) {
				this.page = next;
				this.load();
			}
		},

		startAdding() {
			this.close();
			this.adding = true;
			this.draft = {
				name: '',
				domain: this.domain || 'general',
				aliases: '',
					};
			this.$nextTick(() => this.$refs.addName && this.$refs.addName.focus());
		},

		async add() {
			if (!this.draft.name.trim()) {
				this.error = this.text.needName;
				return;
			}
			this.busy = true;
			this.error = '';
			this.message = '';
			const answer = await this.send('POST', '/entries', {
				canonical_name: this.draft.name.trim(),
				domain: this.draft.domain,
				aliases: this.draft.aliases
					.split('\n')
					.map((line) => line.trim())
					.filter(Boolean),
			});
			this.busy = false;
			if (!answer.ok) {
				this.error = this.problem(answer);
				return;
			}
			const name = this.draft.name.trim();
			this.adding = false;
			await this.load(true);
			await this.open(answer.entry_key);
			this.message = say(this.text.added, name);
		},

		/** Opens one subject with all its facts. */
		async open(key) {
			this.adding = false;
			this.confirming = '';
			this.error = '';
			this.busy = true;
			const answer = await this.send('GET', '/entries/' + encodeURIComponent(key));
			this.busy = false;
			if (!answer.ok) {
				this.error = this.problem(answer);
				return;
			}
			this.current = answer.entry;
			this.rename = { name: this.current.canonical_name, keepOld: true };
			this.newAlias = '';
			this.mergeInto = '';
			this.mergeChoices = [];
			this.$nextTick(() => this.$refs.details && this.$refs.details.focus());
		},

		close() {
			this.current = null;
			this.confirming = '';
		},

		/** Runs one change on the open subject, then shows it and the list again. */
		async change(path, data, done) {
			if (!this.current) {
				return;
			}
			const key = this.current.entry_key;
			const name = this.current.canonical_name;
			this.busy = true;
			this.error = '';
			this.message = '';
			const answer = await this.send(
				'POST',
				'/entries/' + encodeURIComponent(key) + path,
				data
			);
			this.busy = false;
			this.confirming = '';
			if (!answer.ok) {
				this.error = this.problem(answer);
				return;
			}
			await this.load();
			if (path === '/remove' || path === '/merge') {
				this.close();
			} else {
				await this.open(key);
			}
			this.message = say(done, name, answer.name || '');
		},

		saveName() {
			if (!this.rename.name.trim()) {
				this.error = this.text.needName;
				return;
			}
			this.change(
				'/rename',
				{ name: this.rename.name.trim(), keep_old: this.rename.keepOld },
				this.text.renamed
			);
		},

		addAlias() {
			if (!this.newAlias.trim()) {
				return;
			}
			this.change(
				'/words',
				{ kind: 'alias', value: this.newAlias.trim() },
				this.text.saved
			);
		},

		removeAlias(value) {
			this.change(
				'/words/remove',
				{ kind: 'alias', value },
				this.text.saved
			);
		},

		/** The subjects of the same kind it may be merged into. */
		async loadMergeChoices() {
			if (!this.current || this.mergeChoices.length) {
				return;
			}
			const answer = await this.send('GET', '/entries', {
				status: 'approved',
				domain: this.current.domain,
				limit: 500,
			});
			if (answer.ok) {
				this.mergeChoices = (answer.entries || []).filter(
					(one) => one.entry_key !== this.current.entry_key
				);
			}
		},

		merge() {
			if (!this.mergeInto) {
				return;
			}
			this.change('/merge', { into: this.mergeInto }, this.text.merged);
		},
	};
}

export default function registerSubjects(Alpine) {
	Alpine.data('subjectDictionary', subjectDictionary);
}
