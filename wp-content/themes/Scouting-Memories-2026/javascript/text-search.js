/**
 * The text search box's suggestions (template-parts/search/text-search.php).
 *
 * One job: while a visitor types, list the memories that match, each with its PDF's cover
 * picture, so one can be opened straight away. The first row is always the typed words
 * themselves ("Search for ..."), which opens the search page; pressing Enter picks it. The
 * list scrolls on its own when it is long, and a button under it also opens the search page.
 *
 * The suggestions come from WordPress's own search address (/wp-json/wp/v2/search), fetched
 * with `fetch`. The list is a Tom Select box. Tom Select's stylesheet is never loaded: every
 * part gets its look from the Tailwind classes below, through Tom Select's class options.
 *
 * Without scripts the box is a plain search field and still works.
 *
 * The form element carries the address:
 *   <form x-data="textSearch" data-suggest-url="...">
 */

import TomSelect from 'tom-select';
import watchPicks from './picked-indexing.js';

/* How many memories are suggested, and from how many typed letters on. */
const SUGGESTIONS = 12;
const MIN_LETTERS = 3;

/* The look of the box, part by part. The box itself takes the field's own classes. */
const LOOK = {
	wrapper: 'relative w-full text-left',
	// What the field's `focus:` classes do, for a box that holds the typing field.
	controlFocus:
		'cursor-text focus-within:border-[#86b7fe] focus-within:ring-4 focus-within:ring-blue/25',
	input: 'block w-full border-0 bg-transparent p-0 text-base leading-normal text-ink outline-0 placeholder:text-grey focus:ring-0 focus:outline-0',
	dropdown:
		'absolute top-full left-0 z-50 mt-1 w-full rounded-md border border-field-line bg-white text-left shadow-lg',
	// The list never grows past the screen: beyond this height it scrolls on its own.
	dropdownContent:
		'max-h-[min(24rem,50vh)] overflow-y-auto overscroll-contain',
	// Under the list, always in view: the way to the search page.
	footer: 'block w-full cursor-pointer rounded-b-md border-t border-field-line bg-light px-3 py-2 text-left text-base leading-normal font-medium text-blue underline hover:text-blue-link-hover focus-visible:ring-4 focus-visible:ring-blue/25 focus-visible:outline-0',
	// One row; Tom Select marks the one under the pointer or the keys "active".
	option: 'flex cursor-pointer items-start gap-3 border-b border-line px-3 py-2 text-left text-base leading-normal text-ink last:border-b-0 [&.active]:bg-light',
	// The picture box: the cover of the PDF, or a page icon when there is none.
	cover: 'h-16 w-12 shrink-0 border border-line bg-light object-cover',
	noCover:
		'flex h-16 w-12 shrink-0 items-center justify-center border border-line bg-light text-grey',
	words: 'min-w-0 flex-1',
	title: 'block font-medium break-words',
	line: 'block text-sm break-words text-grey',
	// The "Search for ..." row.
	searchIcon: 'flex h-6 w-12 shrink-0 items-center justify-center text-blue',
	note: 'px-3 py-2 text-left text-base leading-normal text-grey',
};

/* The field stays in the form (it is what gets sent) but is not shown. */
const HIDDEN_FIELD = 'sr-only';

/* Heroicons (MIT licence): document-text and magnifying-glass. */
const PAGE_ICON =
	'<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /></svg>';
const SEARCH_ICON =
	'<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true" focusable="false"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" /></svg>';

/**
 * WordPress sends titles with HTML entities (&#8211;); this gives the plain text.
 *
 * @param {string} html The title as sent.
 * @return {string} The title as text.
 */
function plain(html) {
	const holder = document.createElement('textarea');
	holder.innerHTML = html || '';
	return holder.value;
}

/**
 * Asks WordPress for the memories that match the typed words.
 *
 * @param {string}  address      The search address.
 * @param {string}  words        The typed words.
 * @param {boolean} withIndexing The "Add the indexing" box is ticked.
 * @param {Object}  picks        The indexing picked in the search form: field name => value.
 * @return {Promise<Array>} The suggestions: { url, title, cover, line }.
 */
async function suggest(address, words, withIndexing, picks) {
	const url = new URL(address, window.location.href);
	url.searchParams.set('search', words);
	url.searchParams.set('type', 'post');
	url.searchParams.set('subtype', 'post');
	url.searchParams.set('per_page', String(SUGGESTIONS));
	url.searchParams.set('sm_suggest', '1');
	// The picked indexing is added only while the box is ticked.
	if (withIndexing) {
		url.searchParams.set('sm_indexing', '1');
	}
	for (const [name, value] of Object.entries(picks)) {
		url.searchParams.set(name, value);
	}
	url.searchParams.set('_fields', 'id,title,url,sm_cover,sm_line');

	const response = await fetch(url, {
		headers: { Accept: 'application/json' },
	});
	if (!response.ok) {
		throw new Error(`Suggestions: the site answered ${response.status}`);
	}
	const found = await response.json();
	return (Array.isArray(found) ? found : []).map((one) => ({
		url: one.url,
		title: plain(one.title),
		cover: one.sm_cover || '',
		line: one.sm_line || '',
	}));
}

/**
 * Turns the search field into a Tom Select box that suggests memories.
 *
 * @param {HTMLFormElement}  form  The text search form.
 * @param {HTMLInputElement} field Its field.
 * @return {TomSelect} The box.
 */
function makeBox(form, field) {
	const address = form.dataset.suggestUrl || '';
	const fieldLook = field.className;
	const placeholder = field.getAttribute('placeholder') || '';
	// The "Add the indexing to this search" tick box.
	const indexing = form.querySelector(
		'input[type="checkbox"][name="sm_indexing"]'
	);
	let turn = 0;
	// The words in the box as the visitor last typed them.
	let typed = '';
	// The indexing picked in the search form below (set once the box is built).
	let picks = { fields: () => ({}), sync: () => {} };
	// What is picked has changed since the suggestions were last asked for.
	let stale = false;

	// On the search page the field arrives holding the searched words. They go into the typing
	// field (below), where they can be changed, not into the box as a picked choice.
	const searched = field.value.trim();
	field.value = '';

	// The box checks for an empty search itself (see the submit handler below).
	field.removeAttribute('required');
	// Tom Select copies the field's classes onto its wrapper; the look belongs on the box only.
	field.className = '';

	const box = new TomSelect(field, {
		maxItems: 1,
		valueField: 'url',
		labelField: 'title',
		searchField: ['title'],
		// The server chose the suggestions; none is filtered out here, and they keep its order.
		score: () => () => 1,
		sortField: '$order',
		maxOptions: SUGGESTIONS,
		// The typed words are a choice of their own, listed first: the full results page.
		create: (words) => ({ url: words, title: words, typed: true }),
		addPrecedence: true,
		persist: false,
		openOnFocus: false,
		closeAfterSelect: true,
		highlight: false,
		loadThrottle: 300,
		placeholder,
		shouldLoad: (words) => words.trim().length >= MIN_LETTERS,
		load(words, done) {
			const mine = ++turn;
			stale = false;
			suggest(
				address,
				words.trim(),
				!!indexing && indexing.checked,
				picks.fields()
			)
				.then((found) => {
					if (mine !== turn) {
						done();
						return;
					}
					// Only the suggestions for the words now typed are listed.
					this.clearOptions();
					done(found);
				})
				.catch((error) => {
					console.error(error);
					done();
				});
		},
		onItemAdd(value) {
			const picked = this.options[value];
			if (picked && !picked.typed) {
				window.location.assign(picked.url);
				return;
			}
			// The typed words themselves: the full results page.
			field.value = value;
			picks.sync();
			form.submit();
		},
		wrapperClass: LOOK.wrapper,
		controlClass: `${fieldLook} ${LOOK.controlFocus}`,
		dropdownClass: LOOK.dropdown,
		dropdownContentClass: LOOK.dropdownContent,
		optionClass: LOOK.option,
		itemClass: 'block truncate',
		controlInput: `<input type="text" inputmode="search" autocomplete="off" enterkeyhint="search" class="${LOOK.input}" />`,
		render: {
			option: (data, escape) => {
				const cover = data.cover
					? `<img class="${LOOK.cover}" src="${escape(data.cover)}" alt="" loading="lazy" width="48" height="64">`
					: `<span class="${LOOK.noCover}">${PAGE_ICON}</span>`;
				const line = data.line
					? `<span class="${LOOK.line}">${escape(data.line)}</span>`
					: '';
				return `<div>${cover}<span class="${LOOK.words}"><span class="${LOOK.title}">${escape(data.title)}</span>${line}</span></div>`;
			},
			option_create: (data, escape) =>
				`<div class="create ${LOOK.option}"><span class="${LOOK.searchIcon}">${SEARCH_ICON}</span><span class="${LOOK.words}"><span class="${LOOK.title}">Search for &ldquo;${escape(data.input)}&rdquo;</span><span class="${LOOK.line}">See all results</span></span></div>`,
			item: (data, escape) => `<div>${escape(data.title)}</div>`,
			loading: () => `<div class="${LOOK.note}">Searching&hellip;</div>`,
			no_results: null,
		},
	});
	field.classList.add(HIDDEN_FIELD);

	if (searched !== '') {
		typed = searched;
		box.setTextboxValue(searched);
	}

	// Under the list: a button that sends the typed words to the search page.
	box.dropdown.insertAdjacentHTML(
		'beforeend',
		`<button type="submit" class="${LOOK.footer}">See all results on the search page</button>`
	);
	// Pressing it must not take the cursor out of the box first: the list would close under the pointer.
	box.dropdown.lastElementChild.addEventListener('mousedown', (event) =>
		event.preventDefault()
	);

	// The whole list is brought into view when it opens or grows, so its end is never off the screen.
	const showList = () => box.dropdown.scrollIntoView({ block: 'nearest' });
	box.on('dropdown_open', showList);
	box.on('load', () => window.requestAnimationFrame(showList));

	// Tom Select empties its typing field when the visitor clicks elsewhere (the Search button,
	// for one). The words are kept here and put back, so the box never loses what was typed.
	box.control_input.addEventListener('input', () => {
		typed = box.control_input.value;
	});
	box.on('blur', () => {
		if (typed !== '' && !box.items.length) {
			box.setTextboxValue(typed);
		}
	});

	// Clicking back into a box that holds words must give it the cursor again. Tom Select stops
	// the browser's own focusing while its list is closed, and when the box is not empty it
	// leaves the focusing to the browser too, so such a box could never be clicked into again
	// (words kept above after a click elsewhere, or the searched words on the search page).
	box.control.addEventListener('click', () => {
		if (!box.isFocused && box.control_input.value !== '') {
			box.focus();
		}
	});

	// The indexing picked in the search form travels with the search. When it changes, the list
	// of suggestions is out of date: it is emptied now and asked for again when the visitor comes
	// back to the box (not at once: the cursor is in the search form at that moment).
	// Ticking or unticking the box is different: the visitor is at the text search, so the
	// suggestions for the words already typed are asked for again at once. Nothing is asked
	// for while no words are typed: filling the cloud is not a search.
	picks = watchPicks(form, indexing, (byTickBox) => {
		box.clearOptions();
		if (byTickBox && typed.trim().length >= MIN_LETTERS) {
			box.focus();
			box.setTextboxValue(typed);
			box.load(typed);
			return;
		}
		stale = true;
	});
	box.on('focus', () => {
		if (stale && typed.trim().length >= MIN_LETTERS) {
			box.setTextboxValue(typed);
			box.load(typed);
		}
	});

	// The Search button: send the words as typed, even when no row was picked.
	form.addEventListener('submit', (event) => {
		picks.sync();
		if (field.value.trim() !== '') {
			return;
		}
		if (typed.trim() === '') {
			event.preventDefault();
			box.focus();
			return;
		}
		field.value = typed.trim();
	});

	return box;
}

/**
 * Registers the text search box with Alpine.
 *
 * @param {Object} Alpine The Alpine object.
 */
export default function registerTextSearch(Alpine) {
	Alpine.data('textSearch', () => ({
		init() {
			const field = this.$el.querySelector('input[name="s"]');
			if (field && this.$el.dataset.suggestUrl) {
				makeBox(this.$el, field);
			}
		},
	}));
}
