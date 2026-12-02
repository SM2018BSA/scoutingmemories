/**
 * The indexing picked in the memory search form (state, council, lodge, camp, dates), handed to
 * the text search box above it.
 *
 * One job: keep the text search form in step with those picks. While its "Add the indexing"
 * box is ticked, every pick is copied into the text search form as a hidden field (so it
 * travels with the search) and named in the line "Added to this search: State: California".
 *
 * The picks are read from the form's own lists and date fields, which is what that form sends
 * too. On the search page there is no such form: the picks came with the address, the server
 * printed the hidden fields and the line, and here they are only switched off and on with the
 * tick box.
 *
 * The text search form carries the three places this fills:
 *   [data-picked-fields]  holds the hidden fields
 *   [data-picked-line]    the line, hidden while nothing is picked
 *   [data-picked-text]    the words in it
 */

/* Each list: the hidden field's name, the id of its <select>, what a visitor reads for it. */
const LISTS = [
	['sm_state', 'select_state', 'State'],
	['sm_council', 'select_council', 'Council'],
	['sm_lodge', 'select_lodge', 'Lodge'],
	['sm_camp', 'select_camp', 'Camp'],
];

const HIDDEN = 'hidden';
const BETWEEN = ' · ';

/**
 * What is picked in the memory search form right now.
 *
 * @param {HTMLFormElement} source The memory search form.
 * @return {{fields: Object, labels: string[]}} Hidden field name => value, and the words to show.
 */
function read(source) {
	const fields = {};
	const labels = [];
	for (const [name, id, word] of LISTS) {
		const list = source.querySelector(`#${id}`);
		const chosen = list
			? [...list.selectedOptions].filter((option) => option.value !== '')
			: [];
		if (chosen.length) {
			fields[name] = chosen.map((option) => option.value).join(',');
			labels.push(
				`${word}: ${chosen.map((option) => option.textContent.trim()).join(', ')}`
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
			labels.push(`Dates: ${years[0]} to ${years[1]}`);
		}
	}
	return { fields, labels };
}

/**
 * Keeps the text search form in step with the picks.
 *
 * @param {HTMLFormElement}       form    The text search form.
 * @param {HTMLInputElement|null} tickBox Its "Add the indexing" box.
 * @param {Function}              changed Called when what is added to the search has changed.
 * @return {{fields: Function, sync: Function}} fields(): the picks to send now; sync(): bring the form up to date.
 */
export default function watchPicks(form, tickBox, changed) {
	const source = document.querySelector('form[x-data="memorySearch"]');
	const holder = form.querySelector('[data-picked-fields]');
	const line = form.querySelector('[data-picked-line]');
	const text = form.querySelector('[data-picked-text]');
	if (!holder || !line || !text) {
		return { fields: () => ({}), sync: () => {} };
	}

	const ticked = () => !tickBox || tickBox.checked;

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

	const sync = () => {
		if (source) {
			const now = ticked() ? read(source) : { fields: {}, labels: [] };
			holder.replaceChildren(
				...Object.entries(now.fields).map(([name, value]) => {
					const input = document.createElement('input');
					input.type = 'hidden';
					input.name = name;
					input.value = value;
					return input;
				})
			);
			text.textContent = now.labels.join(BETWEEN);
			line.classList.toggle(HIDDEN, now.labels.length === 0);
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
			changed();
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
