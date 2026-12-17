/**
 * The dictionary's REST routes over real HTTP, as the My Account page's Subjects tab calls them:
 * signed in, with the wp_rest nonce in X-WP-Nonce. A historian adds, renames, approves, returns
 * to candidate and removes a throwaway entry; a subscriber is refused with 403; a request
 * without the nonce is refused. Leaves nothing behind.
 *
 *   node wp-content/plugins/scouting-memories-taxonomy/tests/browser/rest-dictionary.mjs
 */
import { signedIn } from 'file:///E:/WEB/docs/historical-discovery-system/tests/browser/signed-in.mjs';

const KEY = 'smt-test-http';
let pass = 0;
let fail = 0;
function check(what, ok, shown) {
	ok ? pass++ : fail++;
	console.log((ok ? 'PASS  ' : 'FAIL  ') + what + (ok || shown === undefined ? '' : '  => ' + JSON.stringify(shown).slice(0, 700)));
}
process.on('uncaughtException', (error) => {
	if (error instanceof TypeError && /valid_from/.test(String(error.message))) return;
	console.error(error);
	process.exit(1);
});
/** One request from inside the signed-in page. */
async function call(s, method, path, body, withNonce = true) {
	return s.page.evaluate(async ([method, path, body, withNonce]) => {
		const nonce = withNonce ? await (await fetch('/wp-admin/admin-ajax.php?action=rest-nonce', { credentials: 'same-origin' })).text() : '';
		const r = await fetch('/wp-json/sm-taxonomy/v1' + path, {
			method,
			credentials: 'same-origin',
			headers: Object.assign({ 'Content-Type': 'application/json' }, withNonce ? { 'X-WP-Nonce': nonce } : {}),
			body: body ? JSON.stringify(body) : undefined,
		});
		return { status: r.status, data: await r.json().catch(() => null) };
	}, [method, path, body, withNonce]);
}

let s = await signedIn('smtest_subscriber');
try {
	await s.page.goto(s.base + '/', { waitUntil: 'load' });
	const got = [await call(s, 'GET', '/entries'), await call(s, 'GET', '/entries/national-jamborees'), await call(s, 'POST', '/entries', { canonical_name: 'Quillbrook Http', domain: 'general', entry_key: KEY }), await call(s, 'POST', '/entries/national-jamborees/rename', { name: 'X' })];
	check('a subscriber is refused with 403 on reading and on changing', got.every((g) => g.status === 403), got.map((g) => g.status));
} finally {
	await s.stop();
}

s = await signedIn('smtest_historian');
try {
	await s.page.goto(s.base + '/', { waitUntil: 'load' });
	let g = await call(s, 'POST', '/entries', { canonical_name: 'Quillbrook Http', domain: 'general', entry_key: KEY }, false);
	check('without the nonce, a change is refused', g.status === 401 || g.status === 403, g);
	g = await call(s, 'POST', '/entries', { canonical_name: 'Quillbrook Http', domain: 'general', entry_key: KEY, aliases: ['Quillbrook Web'] });
	check('POST /entries adds a candidate', g.status === 200 && g.data.ok && g.data.entry_key === KEY, g);
	g = await call(s, 'GET', '/entries?status=candidate&search=' + KEY);
	check('GET /entries?status=candidate&search= finds it, with total and memories', g.status === 200 && g.data.total === 1 && g.data.entries[0].memories === 0 && g.data.entries[0].verification_status === 'unverified', g);
	g = await call(s, 'POST', '/entries/' + KEY + '/rename', { name: 'Quillbrook Http Day', keep_old: true });
	check('rename', g.status === 200 && g.data.name === 'Quillbrook Http Day' && g.data.kept === true, g);
	g = await call(s, 'POST', '/entries/' + KEY + '/approve');
	check('approve', g.status === 200 && g.data.ok, g);
	g = await call(s, 'GET', '/entries/' + KEY);
	check('GET /entries/{key}: approved, its names, memories 0', g.status === 200 && g.data.entry.status === 'approved' && g.data.entry.aliases.includes('Quillbrook Http') && g.data.entry.memories === 0, g);
	g = await call(s, 'POST', '/entries/' + KEY + '/candidate');
	check('back to candidate', g.status === 200 && g.data.ok, g);
	g = await call(s, 'DELETE', '/entries/' + KEY + '/words', { kind: 'alias', value: 'Quillbrook Web' });
	check('DELETE words', g.status === 200 && g.data.ok, g);
	g = await call(s, 'POST', '/entries/' + KEY + '/remove');
	check('remove the candidate', g.status === 200 && g.data.ok, g);
	g = await call(s, 'GET', '/entries/' + KEY);
	check('it is gone: 404', g.status === 404, g);
	const asked = (p) => /\/wp-json\/sm-taxonomy\/v1\/entries/.test(p.detail) && /^http (401|403|404)$/.test(p.kind);
	check('no PHP warning, no script error, no failed request but the refusals asked for', (await s.phpErrors()).length === 0 && s.problems.filter((p) => !asked(p)).length === 0, [await s.phpErrors(), s.problems]);
} finally {
	await s.stop();
}
console.log(`\n${pass} passed, ${fail} failed\n\n${fail ? fail + ' CHECKS FAILED' : 'ALL CHECKS PASSED'}`);
process.exit(fail ? 1 : 0);
