// The words a person reads for the contract's short codes.

export const relationshipLabels: Record<string, string> = {
  primary: 'Mainly about this subject',
  secondary: 'Partly about this subject',
  incidental: 'A passing mention',
  ambiguous: 'Unclear: the same words fit more than one subject',
};

// What a job found, counted by how much each memory is about the subject.
/** A number with its word: "1 result", "3 results". */
export const count = (n: number, one: string, many: string): string => `${n} ${n === 1 ? one : many}`;

/** What a job found, when it found exactly one of a kind. */
export const foundOneLabels: Record<string, string> = {
  incidental: 'passing mention',
};

export const foundLabels: Record<string, string> = {
  primary: 'mainly about a subject',
  secondary: 'partly about a subject',
  incidental: 'passing mentions',
  ambiguous: 'unclear',
};

export const reasonLabels: Record<string, string> = {
  fuzzy_match: 'Near-spelling match (may be a PDF reading slip)',
  date_conflict: "The memory's dates do not fit the subject's dates",
  unknown_entity: 'Names a year that is not in the dictionary',
  rule_not_validated: 'The rule is still a draft',
  entry_not_approved: 'The subject is still a candidate',
  ambiguous_match: 'The same words fit more than one subject',
  corrected: 'Corrected by a historian',
  text_only: 'Found in the text only',
  chosen_in_form: 'Ticked by the person who added the memory',
};

export const fieldLabels: Record<string, string> = {
  title: 'Title',
  subject: 'Subject field',
  content: 'Text',
  excerpt: 'Summary',
  ocr: 'PDF text',
  terms: 'Tags',
  years: "Memory's dates",
  places: 'Places',
  counts: 'How often',
};

export const statusLabels: Record<string, string> = {
  pending: 'Waiting to start',
  extracting: 'Reading memories',
  normalizing: 'Reading memories',
  matching: 'Reading memories',
  validating: 'Reading memories',
  applying: 'Filing',
  awaiting_review: 'Waiting for a historian',
  completed: 'Finished',
  failed: 'Stopped by a problem',
  cancelled: 'Cancelled',
};

export const conditionTypeLabels: Record<string, string> = {
  phrase: 'These exact words',
  alias_of_entry: "Any name of a subject (empty: this rule's own subject)",
  regex: 'A pattern (regular expression)',
  near: 'These words near those words',
  fuzzy: 'These words, allowing a misspelling',
  has_term: 'The memory has this tag (taxonomy:slug, or taxonomy:* for any tag of that kind)',
  year_between: "The memory's dates lie within these years",
  place_is: 'The memory names this place (sf:council:571)',
};

export const fieldChoiceLabels: Record<string, string> = {
  any: 'Anywhere',
  title: 'Title',
  subject: 'Subject field',
  content: 'Text',
  ocr: 'PDF text',
};

export const scoringLabels: Record<string, string> = {
  base: 'Starting score',
  title_bonus: 'Added when found in the title',
  subject_bonus: 'Added when found in the Subject field',
  proximity_bonus: 'Added when the words were found near each other',
  supporting_bonus: 'Added when a supporting word is there too',
  primary_at: '"Mainly about" from this score',
  secondary_at: '"Partly about" from this score',
};

// The state of a memory (a WordPress post), in plain words.
export const memoryStatusLabels: Record<string, string> = {
  publish: 'published',
  pending: 'waiting for review',
  draft: 'a draft',
  private: 'private',
  future: 'scheduled',
};
