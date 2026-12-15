<?php
namespace ScoutingMemories\Analysis\Application\Laboratory;

use ScoutingMemories\Analysis\Application\Recommendation\RecommendationSender;
use ScoutingMemories\Analysis\Application\Report\CandidateDetail;
use ScoutingMemories\Analysis\Domain\Recommendation\CandidatePlacement;
use ScoutingMemories\Analysis\Domain\Recommendation\CardFinding;
use ScoutingMemories\Analysis\Domain\Recommendation\CollectionState;
use ScoutingMemories\Analysis\Domain\Recommendation\Decision;
use ScoutingMemories\Analysis\Domain\Recommendation\LeftOutTerms;
use ScoutingMemories\Analysis\Domain\Recommendation\ProposalFactory;
use ScoutingMemories\Analysis\Domain\Scan\ScanStage;
use ScoutingMemories\Analysis\Domain\Text\FieldFlags;
use ScoutingMemories\Analysis\Infrastructure\Integration\ContractApi;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryCollections;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyVocabulary;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CandidateQueries;
use ScoutingMemories\Analysis\Infrastructure\WordPress\EverydayWordStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ExistingTerms;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryTitles;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermQueries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the Card Discovery Laboratory shows.
 *
 * One job: read. The list of candidates of the newest finished scan, everything about one
 * candidate (score, phrases, overlap, what is suggested for it and how far each suggestion
 * is, and for a card why it is suggested), its memories page by page, a preview of the
 * card it would make with the card text a visitor would read, and the list of
 * everyday words. Nothing here writes; deciding is DecisionService's job.
 */
final class LaboratoryView {

	public function __construct(
		private RunRepository $runs,
		private RecommendationRepository $recommendations,
		private CandidateQueries $candidates,
		private CandidateDetail $detail,
		private TermQueries $terms,
		private MemoryTitles $titles,
		private ExistingTerms $existing,
		private EverydayWordStore $everyday,
		private DiscoveryCollections $collections,
		private RecommendationSender $sender,
		private ContractApi $taxonomy_api,
		private ContractApi $discovery_api,
		private TaxonomyVocabulary $vocabulary,
		private ProposalFactory $proposals
	) {}

	/**
	 * What the page needs to draw its frame.
	 *
	 * @return array<string,mixed>
	 */
	public function overview(): array {
		$run     = $this->run();
		$waiting = $this->runs->latest_with_status( RunRepository::RUNNING );
		return array(
			'waiting'    => $waiting ? (int) $waiting['id'] : 0,
			'run'        => $run ? array(
				'run_id'           => (int) $run['id'],
				'mode_label'       => ScanStage::mode_labels()[ (string) $run['mode'] ] ?? (string) $run['mode'],
				'finished_at'      => (string) ( $run['finished_at'] ?? '' ),
				'documents'        => (int) $run['documents'],
				'public_documents' => (int) $run['public_documents'],
			) : null,
			'counts'     => $run ? $this->candidates->counts( (int) $run['id'] ) : array_fill_keys( CandidateQueries::SHOWS, 0 ),
			'placements' => CandidatePlacement::labels(),
			'states'     => Decision::labels(),
			'taxonomy'   => $this->plugin_state( $this->taxonomy_api, 'propose_entry', 'Approving a subject or a rule sends it there as a candidate entry or a draft rule.', 'Approving still works here; nothing is sent until it is switched on.' ),
			'discovery'  => $this->plugin_state( $this->discovery_api, 'create_draft_collection', 'An approved card can be made into a draft collection there.', 'Approving a card still works here; no draft collection can be made until Discovery offers it.' ),
		);
	}

	/**
	 * One page of candidates.
	 *
	 * @param array{show?:string,placement?:string,search?:string,limit?:int,offset?:int} $args
	 * @return array{total:int,rows:array<int,array<string,mixed>>}
	 */
	public function candidates( array $args ): array {
		$run = $this->run();
		if ( ! $run ) {
			return array(
				'total' => 0,
				'rows'  => array(),
			);
		}
		$page   = $this->candidates->page( (int) $run['id'], $args );
		$cards  = $this->recommendations->by_ids( $page['ids'] );
		$others = $this->recommendations->of_candidates( (int) $run['id'], array_column( $cards, 'subject_key' ) );
		$aside  = array_flip( array_column( $this->everyday->all(), 'subject_key' ) );

		$rows = array();
		foreach ( $cards as $card ) {
			$details = (array) $card['details'];
			$signals = (array) $card['signals'];
			$rows[]  = array(
				'recommendation_id' => (int) $card['recommendation_id'],
				'title'             => (string) $card['title'],
				'score'             => (int) $card['score'],
				'placement'         => (string) ( $details['placement'] ?? '' ),
				'placement_label'   => CandidatePlacement::label( (string) ( $details['placement'] ?? '' ) ),
				'public_memories'   => (int) ( $signals['public_documents'] ?? 0 ),
				'named'             => (int) ( $signals['primary_documents'] ?? 0 ),
				'repeated'          => (int) ( $signals['secondary_documents'] ?? 0 ),
				'passing'           => (int) ( $details['passing_mentions'] ?? 0 ),
				'inside'            => (string) ( $details['parent_phrase'] ?? '' ),
				'goes_with'         => (string) ( $details['related_to'] ?? '' ),
				'is_subject_value'  => ! empty( $details['is_subject_value'] ),
				'everyday'          => isset( $aside[ (string) $card['subject_key'] ] ),
				'suggestions'       => array_map(
					static fn( array $one ): array => array(
						'type'   => (string) $one['type'],
						'status' => (string) $one['status'],
					),
					$others[ (string) $card['subject_key'] ] ?? array()
				),
			);
		}
		return array(
			'total' => $page['total'],
			'rows'  => $rows,
		);
	}

	/**
	 * Everything about one candidate. $recommendation_id may be any of its recommendations.
	 *
	 * @return array<string,mixed>|null Null when the newest finished scan has no such candidate.
	 */
	public function candidate( int $recommendation_id ): ?array {
		$run    = $this->run();
		$detail = $run ? $this->detail->by_id( $run, $recommendation_id ) : null;
		if ( ! $run || ! $detail ) {
			return null;
		}
		$details = (array) $detail['details'];
		$signals = (array) $detail['signals'];
		$stored  = $this->recommendations->of_candidates( (int) $run['id'], array( (string) $detail['subject_key'] ) )[ (string) $detail['subject_key'] ] ?? array();
		$card    = array();
		foreach ( $stored as $one ) {
			if ( 'discovery_card' === $one['type'] ) {
				$card = (array) $one['proposal'];
			}
		}

		$overlap_collections = array();
		$collections         = $this->collections->published();
		$published           = array_column( $collections, 'title', 'collection_id' );
		$subject             = $this->approved_today( (string) ( $details['approved_subject'] ?? '' ) );
		$listed_by           = array();
		foreach ( '' === $subject ? array() : $collections as $collection ) {
			foreach ( $collection['terms'] as $term ) {
				if ( ProposalFactory::TAXONOMY === $term['taxonomy'] && $subject === $term['slug'] ) {
					$listed_by[] = $collection['title'];
				}
			}
		}
		foreach ( (array) ( $signals['overlap'] ?? array() ) as $one ) {
			if ( isset( $one['collection_id'] ) ) {
				$overlap_collections[] = array(
					'collection_id' => (int) $one['collection_id'],
					'title'         => (string) ( $published[ (int) $one['collection_id'] ] ?? 'Collection ' . (int) $one['collection_id'] ),
					'shared'        => (int) ( $one['shared_documents'] ?? 0 ),
				);
			}
		}

		return array(
			'recommendation_id'   => (int) $detail['recommendation_id'],
			'subject_key'         => (string) $detail['subject_key'],
			'title'               => (string) $detail['title'],
			'phrase'              => (string) $detail['phrase'],
			'score'               => (int) $detail['score'],
			'score_parts'         => array_values( (array) $detail['score_parts'] ),
			'placement'           => (string) $detail['placement'],
			'placement_label'     => (string) $detail['placement_label'],
			'public_memories'     => (int) ( $signals['public_documents'] ?? 0 ),
			'named'               => (int) ( $signals['primary_documents'] ?? 0 ),
			'repeated'            => (int) ( $signals['secondary_documents'] ?? 0 ),
			'passing'             => (int) ( $details['passing_mentions'] ?? 0 ),
			'is_subject_value'    => ! empty( $details['is_subject_value'] ),
			'in_index'            => ! empty( $signals['registry_available'] ) ? (string) ( $details['index_match']['name'] ?? 'Yes' ) : '',
			'approved_subject'    => $subject,
			'listed_by'           => $listed_by,
			'phrases'             => array_values( (array) $detail['phrases'] ),
			'inside'              => (string) ( $details['parent_phrase'] ?? '' ),
			'inside_id'           => (int) ( $card['parent_recommendation_id'] ?? 0 ),
			'goes_with'           => (string) ( $details['related_to'] ?? '' ),
			'narrower'            => array_values( (array) ( $details['narrower'] ?? array() ) ),
			'other_spellings'     => array_values( (array) ( $details['other_spellings'] ?? array() ) ),
			'pieces'              => array_values( (array) ( $details['pieces'] ?? array() ) ),
			'found_with'          => array_values( (array) ( $details['found_with'] ?? array() ) ),
			'overlap_terms'       => array_values( (array) $detail['overlap_terms'] ),
			'overlap_collections' => $overlap_collections,
			'everyday'            => $this->everyday->has( (string) $detail['phrase'] ),
			'suggestions'         => array_map( array( $this, 'suggestion' ), $stored ),
			'preview'             => $this->preview( $run, $detail, $card ),
		);
	}

	/**
	 * The public memories of a candidate: those that name it first, then the most repeated.
	 *
	 * @return array{total:int,rows:array<int,array<string,mixed>>}|null
	 */
	public function memories( int $recommendation_id, int $limit, int $offset ): ?array {
		$run    = $this->run();
		$detail = $run ? $this->detail->by_id( $run, $recommendation_id ) : null;
		if ( ! $run || ! $detail ) {
			return null;
		}
		// A plural and its singular are one candidate, so its memories are those of both phrases.
		$phrases = (array) ( $detail['details']['term_ids'] ?? array( (int) $detail['term_id'] ) );
		$page    = $this->terms->memories_of_any( (int) $run['id'], $phrases, max( 1, min( 100, $limit ) ), max( 0, $offset ), true );
		$titles = $this->titles->of( array_column( $page['rows'], 'post_id' ) );
		$rows   = array();
		foreach ( $page['rows'] as $row ) {
			$rows[] = array(
				'post_id' => (int) $row['post_id'],
				'title'   => (string) ( $titles[ $row['post_id'] ]['title'] ?? 'Memory ' . $row['post_id'] ),
				'url'     => (string) ( $titles[ $row['post_id'] ]['url'] ?? '' ),
				'times'   => (int) $row['frequency'],
				'where'   => FieldFlags::describe( (int) $row['fields'] ),
				'named'   => FieldFlags::is_primary( (int) $row['fields'] ),
			);
		}
		return array(
			'total' => (int) $page['total'],
			'rows'  => $rows,
		);
	}

	/** @return array<int,array{phrase:string,title:string,added_at:string}> */
	public function everyday_words(): array {
		return array_map(
			static fn( array $word ): array => array(
				'phrase'   => $word['phrase'],
				'title'    => '' !== $word['title'] ? $word['title'] : $word['phrase'],
				'added_at' => $word['added_at'],
			),
			$this->everyday->all()
		);
	}

	/**
	 * One suggestion of a candidate, with the words a person reads.
	 *
	 * @param array<string,mixed> $recommendation
	 * @return array<string,mixed>
	 */
	public function suggestion( array $recommendation ): array {
		$type      = (string) $recommendation['type'];
		$proposal  = (array) $recommendation['proposal'];
		$details   = (array) ( $recommendation['details'] ?? array() );
		$reference = (string) $recommendation['sent_ref'];
		$note      = (string) ( $recommendation['sent_note'] ?? '' );
		// The approved subject of the dictionary that already covers this candidate, if any.
		$subject = $this->approved_today( (string) ( $details['approved_subject'] ?? '' ) );
		$named   = '' !== $subject && '' !== (string) ( $details['approved_subject_name'] ?? '' ) ? (string) $details['approved_subject_name'] : $subject;
		$summary = '';
		// Why it is suggested: said for a card, whose own text is written for visitors.
		$reason = '';
		switch ( $type ) {
			case 'subject':
			case 'taxonomy_term':
				if ( '' !== $subject ) {
					$summary = sprintf( 'The approved subject "%s" (key %s) already covers this phrase. Approving adds nothing to the historical dictionary; it only settles this line.', $named, $subject );
					break;
				}
				$parent = (string) ( $proposal['parent_entry_key'] ?? '' );
				// Sent on earlier and approved in the dictionary since: say what it is now.
				if ( str_starts_with( $reference, 'entry:' ) && 'approved' === (string) ( $this->vocabulary->find_entry( substr( $reference, 6 ) )['status'] ?? '' ) ) {
					$summary = sprintf( 'The entry "%s" (key %s)%s. It is an approved subject of the historical dictionary now.', (string) ( $proposal['canonical_name'] ?? '' ), substr( $reference, 6 ), '' !== $parent ? sprintf( ', inside "%s"', $parent ) : '' );
					break;
				}
				$summary = sprintf( 'A candidate entry "%s" (key %s)%s. It is unverified and unapproved until a historian approves it in the historical dictionary.', (string) ( $proposal['canonical_name'] ?? '' ), (string) ( $proposal['entry_key'] ?? '' ), '' !== $parent ? sprintf( ', inside "%s"', $parent ) : '' );
				break;
			case 'classification_rule':
				$phrases = array();
				foreach ( (array) ( $proposal['conditions']['any'] ?? array() ) as $condition ) {
					$phrases = array_merge( $phrases, array_map( 'strval', (array) ( $condition['value'] ?? array() ) ) );
				}
				$summary = sprintf( 'A draft rule: a memory that holds "%s" is suggested for this subject; the title or the Subject field makes it "mainly about". A draft rule files nothing by itself, and every result goes to review.', implode( '" or "', $phrases ) );
				if ( '' !== $subject ) {
					$summary .= sprintf( ' The subject is the approved subject "%s" (key %s).', $named, $subject );
				}
				break;
			case 'discovery_card':
				$fed_by = 'this subject';
				if ( '' !== $subject ) {
					$fed_by = sprintf( 'the approved subject "%s" (key %s)', $named, $subject );
					if ( 'taxonomy_term_directory' === (string) ( $proposal['collection_type'] ?? '' ) ) {
						$fed_by .= ', as a list of the subjects under it';
					}
				}
				// The card as it would be sent: its description is the card text a visitor reads.
				$proposal = $this->proposals->with_card_text( $proposal );
				$signals  = (array) ( $recommendation['signals'] ?? array() );
				$reason   = CardFinding::in_words( (string) ( $proposal['title'] ?? '' ), (int) ( $signals['primary_documents'] ?? 0 ), (int) ( $signals['secondary_documents'] ?? 0 ) );
				// Before its collection is made the number is an expectation. Once it is made, the
				// collection counts its own memories, so only what the scan counted is said.
				$summary = sprintf(
					str_starts_with( $reference, 'collection:' )
						? 'A card "%s" (%s) fed by %s. The newest scan counted %s public memories for it; its collection shows how many it lists now.'
						: 'A card "%s" (%s) fed by %s, expected to hold about %s public memories once they are filed.',
					(string) ( $proposal['title'] ?? '' ),
					CandidatePlacement::label( (string) ( $proposal['placement'] ?? '' ) ),
					$fed_by,
					number_format( (int) ( $proposal['expected_public_count'] ?? 0 ) )
				);
				break;
		}

		$edit_url         = '';
		$collection_state = '';
		$left_out         = array();
		if ( str_starts_with( $reference, 'collection:' ) ) {
			$collection_state = $this->collections->state_of( (int) substr( $reference, 11 ) );
			$edit_url         = CollectionState::GONE === $collection_state ? '' : (string) admin_url( 'post.php?post=' . (int) substr( $reference, 11 ) . '&action=edit' );
			$left_out = LeftOutTerms::from_note( $note );
		}
		return array(
			'recommendation_id' => (int) $recommendation['recommendation_id'],
			'type'              => $type,
			'label'             => Decision::kinds()[ $type ] ?? $type,
			'summary'           => $summary,
			'reason'            => $reason,
			'status'            => (string) $recommendation['status'],
			'status_label'      => Decision::labels()[ (string) $recommendation['status'] ] ?? (string) $recommendation['status'],
			'decided_at'        => (string) $recommendation['decided_at'],
			'sent_ref'          => $reference,
			'sent_to'           => $this->sent_to( $reference, $note, $subject, $named ),
			// What the person still has to do about what was sent; '' when nothing.
			'notice'            => LeftOutTerms::in_words( $left_out ),
			'left_out'          => $left_out,
			'edit_url'          => $edit_url,
			// What its collection is today: "published", "draft", "gone", "unknown"; '' when it has none.
			'collection_state'  => $collection_state,
			'proposal'          => $proposal,
		);
	}

	/**
	 * Where something was sent, in words.
	 *
	 * @param string $note    What was kept beside the decision when it was sent.
	 * @param string $subject The key of the approved subject that covers the candidate; '' for none.
	 * @param string $named   That subject's name.
	 */
	/**
	 * The scan noted an approved subject when it ran. Whether it is approved TODAY is asked of
	 * the dictionary now: the key when it is (or when the dictionary cannot be asked), '' when not.
	 */
	private function approved_today( string $entry_key ): string {
		if ( '' === $entry_key || 'on' !== $this->vocabulary->state() ) {
			return $entry_key;
		}
		return 'approved' === (string) ( $this->vocabulary->find_entry( $entry_key )['status'] ?? '' ) ? $entry_key : '';
	}

	private function sent_to( string $reference, string $note, string $subject, string $named ): string {
		if ( str_starts_with( $reference, 'entry:' ) ) {
			$key = substr( $reference, 6 );
			if ( '' !== $subject && $key === $subject ) {
				return sprintf( 'The historical dictionary already holds it as the approved subject "%s" (key %s).', $named, $subject );
			}
			if ( Decision::NOTE_HELD === $note ) {
				$entry = $this->vocabulary->find_entry( $key );
				$name  = (string) ( $entry['canonical_name'] ?? '' );
				return sprintf( 'The historical dictionary already holds this name, in the entry %s. That entry is used from here on: for the rule and for the narrower subjects.', '' !== $name ? sprintf( '"%s" (key %s)', $name, $key ) : sprintf( 'with the key %s', $key ) );
			}
			// What the entry is today, asked of the dictionary now.
			$entry  = $this->vocabulary->find_entry( $key );
			$status = (string) ( $entry['status'] ?? '' );
			if ( ! $entry ) {
				return 'on' === $this->vocabulary->state()
					? sprintf( 'It was sent to the historical dictionary as the entry "%s". The dictionary holds no entry with that key now.', $key )
					: sprintf( 'It was sent to the historical dictionary as the entry "%s". Scouting Memories Taxonomy is switched off, so what the entry is now is not known.', $key );
			}
			if ( 'approved' === $status ) {
				return sprintf( 'In the historical dictionary as the entry "%s". It is an approved subject now.', $key );
			}
			if ( 'candidate' === $status ) {
				return sprintf( 'In the historical dictionary as the entry "%s". It is a candidate entry, not approved yet.', $key );
			}
			return sprintf( 'In the historical dictionary as the entry "%s". Its state there is "%s" now.', $key, $status );
		}
		if ( str_starts_with( $reference, 'rule:' ) ) {
			// The shared contract has no way to ask what a rule is today, so nothing is claimed.
			return sprintf( 'It was sent to the classification rules as the rule "%s", as a draft. What the rule is today is shown on the page Classification Rules.', substr( $reference, 5 ) );
		}
		if ( str_starts_with( $reference, 'collection:' ) ) {
			$id = (int) substr( $reference, 11 );
			return sprintf( 'A discovery collection was made for it. %s', CollectionState::sentence( $this->collections->state_of( $id ), $id ) );
		}
		return '';
	}

	/**
	 * What the card would look like and how much it would hold.
	 *
	 * @param array<string,mixed> $run
	 * @param array<string,mixed> $detail
	 * @param array<string,mixed> $card   The card's proposal (contract 5.6).
	 * @return array<string,mixed>
	 */
	private function preview( array $run, array $detail, array $card ): array {
		$memories = $this->terms->public_memories( (int) $run['id'], array( (int) $detail['term_id'] ) )[ (int) $detail['term_id'] ] ?? array();
		$kinds    = array();
		foreach ( $this->existing->sharing( array_keys( $memories ), array( 'category' ), 12 ) as $category ) {
			$kinds[] = array(
				'name'  => (string) $category['name'],
				'count' => (int) $category['shared'],
			);
		}
		$listed_now = isset( $card['source'] ) ? $this->collections->public_count( (array) $card['source'] ) : null;

		return array(
			'title'          => (string) ( $card['title'] ?? $detail['title'] ),
			// The card text as it would be sent: none. A historian writes it in the draft.
			'description'    => ProposalFactory::NO_CARD_TEXT,
			'expected_count' => (int) ( $card['expected_public_count'] ?? count( $memories ) ),
			'kinds'          => $kinds,
			'listed_now'     => $listed_now,
			// The subject the card is fed by: the approved subject that covers the candidate,
			// or the key the dictionary gave when the candidate's own subject was sent.
			'entry_key'      => '' !== (string) ( $detail['details']['approved_subject'] ?? '' ) ? (string) $detail['details']['approved_subject'] : $this->sender->entry_key_of( (string) $detail['subject_key'] ),
		);
	}

	/** @return array{state:string,version:string,ready:bool,message:string} */
	private function plugin_state( ContractApi $api, string $method, string $on, string $off ): array {
		$why = $api->why_unavailable( $method );
		return array(
			'state'   => $api->state(),
			'version' => $api->reported_version(),
			'ready'   => null === $why,
			'message' => null === $why ? sprintf( '%s is switched on. %s', $api->name(), $on ) : $why['errors'][0]['message'] . ' ' . $off,
		);
	}

	/** @return array<string,mixed>|null The newest finished scan. */
	private function run(): ?array {
		return $this->runs->latest_with_status( RunRepository::COMPLETED );
	}
}
