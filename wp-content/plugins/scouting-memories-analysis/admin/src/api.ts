import type { Answer, Boot, Candidate, CandidateRow, DecisionAnswer, DraftsAnswer, EverydayWord, HierarchyLine, HierarchyTree, LineAnswer, ManualInput, MemoryRow, Overview, Show, TickedAction, TickedAnswer } from './types';

declare global {
	interface Window {
		smaLaboratory?: Boot;
	}
}

/** What the page was given as it loaded. */
export const boot: Boot = window.smaLaboratory ?? { root: '', nonce: '', mayDecide: false, scanUrl: '#', reportsUrl: '#' };

/**
 * One request to the plugin's own addresses. It is sent with the signed-in person's cookie
 * and the one-time key WordPress asks for; the server checks the person's right again.
 * Whatever goes wrong comes back as an answer with ok = false and a message to show.
 */
async function request<T extends Answer>(method: 'GET' | 'POST', path: string, params: Record<string, unknown> = {}): Promise<T> {
	let url = boot.root.replace(/\/$/, '') + path;
	const init: RequestInit = {
		method,
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': boot.nonce, Accept: 'application/json' },
	};
	if (method === 'GET') {
		const query = new URLSearchParams();
		for (const [name, value] of Object.entries(params)) {
			if (value !== '' && value !== 0) {
				query.set(name, String(value));
			}
		}
		const text = query.toString();
		if (text !== '') {
			url += (url.includes('?') ? '&' : '?') + text;
		}
	} else {
		(init.headers as Record<string, string>)['Content-Type'] = 'application/json';
		init.body = JSON.stringify(params);
	}

	try {
		const response = await fetch(url, init);
		const data: unknown = await response.json().catch(() => null);
		if (data !== null && typeof data === 'object' && 'ok' in data) {
			return data as T;
		}
		// WordPress's own refusals (signed out, key too old) have a message but no "ok".
		const message = data !== null && typeof data === 'object' && 'message' in data ? String((data as { message: unknown }).message) : `The server answered ${response.status}.`;
		return { ok: false, errors: [{ code: 'invalid', message: `${message} Load the page again; if you were signed out, sign in first.` }] } as T;
	} catch {
		return { ok: false, errors: [{ code: 'invalid', message: 'The server could not be reached. Nothing was changed. Try again.' }] } as T;
	}
}

export const api = {
	overview: () => request<Answer & { overview: Overview; may_decide: boolean }>('GET', '/laboratory'),
	candidates: (args: { show: Show; placement: string; search: string; page: number; per_page: number }) => request<Answer & { total: number; rows: CandidateRow[]; per_page: number }>('GET', '/candidates', args),
	candidate: (id: number) => request<Answer & { candidate: Candidate }>('GET', `/candidates/${id}`),
	memories: (id: number, page: number) => request<Answer & { total: number; rows: MemoryRow[]; per_page: number }>('GET', `/candidates/${id}/memories`, { page }),
	decide: (id: number, decision: 'approved' | 'rejected' | 'new') => request<DecisionAnswer>('POST', `/recommendations/${id}/decision`, { decision }),
	send: (id: number) => request<DecisionAnswer>('POST', `/recommendations/${id}/send`),
	everydayWords: () => request<Answer & { words: EverydayWord[] }>('GET', '/everyday-words'),
	setAside: (recommendationId: number) => request<Answer & { phrase?: string }>('POST', '/everyday-words', { recommendation_id: recommendationId }),
	putBack: (phrase: string) => request<Answer>('POST', '/everyday-words/put-back', { phrase }),
	withTicked: (ids: number[], action: TickedAction) => request<TickedAnswer>('POST', '/candidates/ticked', { ids, action }),
	putBackTicked: (phrases: string[]) => request<TickedAnswer>('POST', '/everyday-words/put-back-ticked', { phrases }),
	hierarchy: () => request<Answer & HierarchyTree>('GET', '/hierarchy'),
	hierarchyLine: (key: string) => request<Answer & { line: HierarchyLine }>('GET', `/hierarchy/lines/${key}`),
	decideLine: (key: string, decision: 'approved' | 'rejected' | 'new') => request<LineAnswer>('POST', `/hierarchy/lines/${key}/decision`, { decision }),
	proposeLine: (key: string) => request<LineAnswer>('POST', `/hierarchy/lines/${key}/propose`),
	makeLineAgain: (key: string) => request<LineAnswer>('POST', `/hierarchy/lines/${key}/make-again`),
	removeLine: (key: string) => request<Answer & { title?: string }>('POST', `/hierarchy/lines/${key}/remove`),
	addLine: (input: ManualInput) => request<Answer & { key?: string }>('POST', '/hierarchy/manual', { ...input }),
	createDrafts: () => request<DraftsAnswer>('POST', '/hierarchy/drafts'),
};

/** The first message of an answer that did not work. */
export function why(answer: Answer): string {
	return answer.errors[0]?.message ?? 'That did not work. Nothing was changed.';
}

export function number(value: number): string {
	return value.toLocaleString('en-US');
}
