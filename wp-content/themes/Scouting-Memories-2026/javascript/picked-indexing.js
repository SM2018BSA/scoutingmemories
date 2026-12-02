/**
 * The indexing picked in the memory search form (state, council, lodge, camp, dates), handed to
 * the text search box above it.
 *
 * One job: keep the text search form in step with those picks. Nothing happens while its
 * "Add the picked indexing" box is unticked (how it starts): the search form below works on its
 * own. Once the box is ticked, every pick shows above the search field as a tag (the keyword
 * cloud) and is copied into the text search form as a hidden field, so it travels with the
 * search. Filling the cloud searches nothing: the picks are used when words are typed.
 *
 * The picks are read from the form's own lists and date fields, which is what that form sends
 * too. On the search page there is no such form: the picks came with the address, the server
 * printed the hidden fields and the tags, and here they are only switched off and on with the
 * tick box.
 *
 * The text search form carries the places this fills:
 *   [data-picked-fields]  holds the hidden fields
 *   [data-picked-line]    the cloud's row, hidden while the box is unticked
 *   [data-picked-cloud]   the list of tags; its data-tag-class is one tag's class list
 *   [data-picked-empty]   the words shown while the box is ticked and nothing is picked
 */

/* Each list: the hidden field's name, the id of its <select>, what a visitor reads for it. */
const LISTS = [
	['sm_state', 'select_state', 'State'],
	['sm_council', 'select_council', 'Council'],
	['sm_lodge', 'select_lodge', 'Lodge'],
	['sm_camp', 'select_camp', 'Camp'],
];

const HIDDEN = 'hidden';

/**
 * What is picked in the memory search form right now.
 *
 * @param {HTMLFormElement} source The memory search form.
 * @return {{fields: Object, tags: string[]}} Hidden field name => value, and one tag per pick.
 */
function read(source) {
	const fields = {};
	const tags = [];
	for (const [name, id, word] of LISTS) {
		const list = source.querySelector(`#${id}`);
		const chosen = list
			? [...list.selectedOptions].filter((option) => option.value !== '')
			: [];
		if (chosen.length) {
			fields[name] = chosen.map((option) => option.value).join(',');
			chosen.forEach((option) =>
				tags.push(`${word}: ${option.textContent.trim()}`)
			);
		}
	}
	// The years count as picked once the visitor has changed one of them.
	const start = source.querySelector('#start_date');
	const end = source.querySelector('#end_date');
	if (
		start &&
		end &&
		(start.value !== start.defaultValue || end.value !== end.defaultValue)
	) {
		const years = [start.value.trim(), end.value.trim()];
		if (years.every((year) => /^\d{4}$/.test(year))) {
			[fields.sm_start_date, fields.sm_end_date] = years;
			tags.push(`Dates: ${years[0]} to ${years[1]}`);
		}
	}
	return { fields, tags };
}

/**
 * Keeps the text search form in step with the picks.
 *
 * @param {HTMLFormElement}       form    The text search form.
 * @param {HTMLInputElement|null} tickBox Its "Add the picked indexing" box.
 * @param {Function}              changed Called when what is added to the search has changed;
 *                                        its argument is true when the tick box did it.
 * @return {{fields: Function, sync: Function}} fields(): the picks to send now; sync(): bring the form up to date.
 */
export default function watchPicks(form, tickBox, changed) {
	const source = document.querySelector('form[x-data="memorySearch"]');
	const holder = form.querySelector('[data-picked-fields]');
	const line = form.querySelector('[data-picked-line]');
	const cloud = form.querySelector('[data-picked-cloud]');
	const empty = form.querySelector('[data-picked-empty]');
	if (!holder || !line || !cloud) {
		return { fields: () => ({}), sync: () => {} };
	}

	// Unticked, or no box at all: nothing is added.
	const ticked = () => !!tickBox && tickBox.checked;

	/* The picks to send now: from the form below, or (search page) from the fields the server printed. */
	const fields = () => {
		if (!ticked()) {
			return {};
		}
		if (source) {
			return read(source).fields;
		}
		return Object.fromEntries(
			[...holder.querySelectorAll('input')].map((input) => [
				input.name,
				input.value,
			])
		);
	};

	let last = JSON.stringify(fields());

	const sync = (event) => {
		if (source) {
			const now = ticked() ? read(source) : { fields: {}, tags: [] };
			holder.replaceChildren(
				...Object.entries(now.fields).map(([name, value]) => {
					const input = document.createElement('input');
					input.type = 'hidden';
					input.name = name;
					input.value = value;
					return input;
				})
			);
			cloud.replaceChildren(
				...now.tags.map((words) => {
					const tag = document.createElement('li');
					tag.className = cloud.dataset.tagClass || '';
					tag.textContent = words;
					return tag;
				})
			);
			if (empty) {
				empty.classList.toggle(HIDDEN, now.tags.length > 0);
			}
			line.classList.toggle(HIDDEN, !ticked());
		} else {
			// A switched-off field is not sent.
			holder.querySelectorAll('input').forEach((input) => {
				input.disabled = !ticked();
			});
			line.classList.toggle(
				HIDDEN,
				!ticked() || holder.children.length === 0
			);
		}

		const now = JSON.stringify(fields());
		if (now !== last) {
			last = now;
			changed(!!event && event.target === tickBox);
		}
	};

	if (source) {
		// A pick or a typed year. The lists also change on their own (picking a state fills the
		// council list and empties what was picked in it), which sends no event: those are seen
		// through the lists' own changes.
		source.addEventListener('change', sync);
		source.addEventListener('input', sync);
		let waiting = false;
		const lists = new MutationObserver(() => {
			if (!waiting) {
				waiting = true;
				window.requestAnimationFrame(() => {
					waiting = false;
					sync();
				});
			}
		});
		for (const [, id] of LISTS) {
			const list = source.querySelector(`#${id}`);
			if (list) {
				lists.observe(list, {
					childList: true,
					subtree: true,
					attributes: true,
				});
			}
		}
	}
	if (tickBox) {
		tickBox.addEventListener('change', sync);
	}
	sync();

	return { fields, sync };
}
