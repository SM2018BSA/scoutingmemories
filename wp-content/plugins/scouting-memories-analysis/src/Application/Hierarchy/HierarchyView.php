<?php
namespace ScoutingMemories\Analysis\Application\Hierarchy;

use ScoutingMemories\Analysis\Application\Coverage\SetResolver;
use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Coverage\Decades;
use ScoutingMemories\Analysis\Domain\Hierarchy\DraftOrder;
use ScoutingMemories\Analysis\Domain\Hierarchy\Presentation;
use ScoutingMemories\Analysis\Domain\Hierarchy\TwoNumbers;
use ScoutingMemories\Analysis\Domain\Hierarchy\Verdict;
use ScoutingMemories\Analysis\Domain\Recommendation\CollectionState;
use ScoutingMemories\Analysis\Domain\Recommendation\Decision;
use ScoutingMemories\Analysis\Domain\Scan\ScanStage;
use ScoutingMemories\Analysis\Infrastructure\Integration\ContractApi;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryCollections;
use ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyVocabulary;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DecisionStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\HierarchyStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryTitles;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the tab "Recommended hierarchy" shows.
 *
 * One job: turn the kept lines of the newest finished scan into the words and numbers the
 * screen shows. It only reads. Whether a subject is approved, proposed or not asked yet is
 * read from the historical dictionary at that moment, never from what the scan kept.
 */
final class HierarchyView {

	private const PLACEMENTS = array(
		'primary'   => 'Main card',
		'secondary' => 'Collection',
		'nested'    => 'Sub-collection',
		'grouping'  => 'Grouping',
	);

	/** The taxonomies a person may set a condition on. */
	private const CONDITION_KINDS = array( 'category', 'state', 'council', 'camp', 'lodge', 'sm_subject' );

	public function __construct(
		private RunRepository $runs,
		private HierarchyStore $store,
		private SetResolver $sets,
		private MemoryTitles $titles,
		private TaxonomyVocabulary $vocabulary,
		private ContractApi $taxonomy_api,
		private ContractApi $discovery_api,
		private ScoutingFormsIndex $index,
		private Settings $settings,
		private DecisionStore $decisions,
		private DiscoveryCollections $collections
	) {}

	/**
	 * The whole tab.
	 *
	 * @return array<string,mixed>
	 */
	public function tree(): array {
		$run = $this->runs->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run ) {
			return array(
				'run'   => null,
				'lines' => array(),
			);
		}
		$stored  = $this->store->lines( (int) $run['id'] );
		$account = $stored[ HierarchyBuilder::ACCOUNT ] ?? null;
		unset( $stored[ HierarchyBuilder::ACCOUNT ] );
		$lines  = array_values( array_map( fn( array $line ): array => $this->line( $line ), $stored ) );
		$counts = array(
			'recommended' => 0,
			'not_enough'  => 0,
			'missing'     => 0,
			'waits'       => 0,
			'seen'        => 0,
			'approved'    => 0,
			'sent'        => 0,
			'to_draft'    => 0,
			'kept'        => 0, // Approved or with a collection, though the scan would not recommend it today.
		);
		$has    = array(); // Line key => 1 when the line has a collection today.
		$titles = array(); // Line key => its title.
		$made   = array(); // State of a collection made from here => how many.
		foreach ( $lines as $line ) {
			$has[ $line['key'] ]    = '' !== $line['collection_state'] && CollectionState::GONE !== $line['collection_state'] ? 1 : 0;
			$titles[ $line['key'] ] = $line['title'];
		}
		foreach ( $lines as $at => $line ) {
			$shown                        = DraftOrder::shown_by_series( $line['examine'], (int) ( $has[ $line['parent_key'] ] ?? 0 ) );
			$lines[ $at ]                 = $this->inside_a_series( $line, $shown && ! $has[ $line['key'] ] ? (string) ( $titles[ $line['parent_key'] ] ?? '' ) : '' );
			$group                        = $line['kept'] ? 'kept' : $line['verdict'];
			$counts[ $group ]             = ( $counts[ $group ] ?? 0 ) + 1;
			$counts['approved']          += Decision::APPROVED === $line['status'] ? 1 : 0;
			$counts['sent']              += Decision::SENT === $line['status'] ? 1 : 0;
			$counts['to_draft']          += Decision::APPROVED === $line['status'] && ! $has[ $line['key'] ] && ! $shown ? 1 : 0;
			if ( Decision::SENT === $line['status'] ) {
				$made[ $line['collection_state'] ] = ( $made[ $line['collection_state'] ] ?? 0 ) + 1;
			}
		}
		return array(
			'run'       => array(
				'run_id'      => (int) $run['id'],
				'finished_at' => (string) $run['finished_at'],
				'mode_label'  => ScanStage::mode_labels()[ (string) $run['mode'] ] ?? (string) $run['mode'],
				'with_pdf'    => ScanStage::MODE_FULL === $run['mode'],
				'public'      => (int) $run['public_documents'],
			),
			'built'     => (bool) $stored,
			'smallest'  => $this->settings->smallest_sub_collection(),
			'lines'     => $lines,
			'counts'    => $counts,
			// The collections made from here and what each is today, in words.
			'made_words' => CollectionState::count_line( $made ),
			'account'   => $account ? $this->account( $account ) : null,
			'rules'     => self::rules( $this->settings->smallest_sub_collection() ),
			'modes'     => self::options( Presentation::labels(), array( Presentation::ALPHABETICAL ) ),
			'parents'   => array_values(
				array_map(
					static fn( array $line ): array => array(
						'value' => $line['key'],
						'label' => str_repeat( '— ', $line['depth'] ) . $line['title'],
					),
					array_filter( $lines, static fn( array $line ): bool => ( Verdict::RECOMMENDED === $line['verdict'] || $line['kept'] ) && 'edition' !== $line['examine'] )
				)
			),
			'kinds'     => $this->condition_kinds( (int) $run['id'] ),
			'taxonomy'  => self::other_plugin( $this->taxonomy_api, 'propose_entry', 'Subjects and rules cannot be proposed from here now.' ),
			'discovery' => self::other_plugin( $this->discovery_api, 'create_draft_collection', 'Draft collections cannot be made from here now.' ),
		);
	}

	/**
	 * One line, with the memories that support it.
	 *
	 * @return array<string,mixed>|null Null when the newest finished scan has no such line.
	 */
	public function detail( string $key ): ?array {
		$run    = $this->runs->latest_with_status( RunRepository::COMPLETED );
		$stored = $run ? $this->store->line( (int) $run['id'], $key ) : null;
		if ( ! $stored ) {
			return null;
		}
		$line     = $this->line( $stored );
		$parent   = '' !== $line['parent_key'] ? $this->store->line( (int) $run['id'], $line['parent_key'] ) : null;
		$above    = $parent ? $this->line( $parent ) : null;
		// An edition of a series gets no collection of its own while the series' collection shows it.
		$inside   = $above && '' === $line['collection_state'] && '' !== $above['collection_state'] && CollectionState::GONE !== $above['collection_state'] && DraftOrder::shown_by_series( $line['examine'], 1 ) ? (string) $above['title'] : '';
		$line     = $this->inside_a_series( $line, $inside );
		$ids      = array_map( 'intval', (array) ( $stored['evidence']['sample_post_ids'] ?? array() ) );
		$titles   = $this->titles->of( $ids );
		$memories = array();
		foreach ( $ids as $post_id ) {
			$memories[] = array(
				'post_id' => $post_id,
				'title'   => (string) ( $titles[ $post_id ]['title'] ?? 'Memory ' . $post_id ),
				'url'     => (string) ( $titles[ $post_id ]['url'] ?? '' ),
			);
		}
		$line['memories_shown'] = $memories;
		return $line;
	}

	/**
	 * An edition of a series has no collection of its own: the series' collection lists it,
	 * when it holds a public memory. What that list shows of it now is asked of Discovery.
	 *
	 * @param array<string,mixed> $line   A line as the screen shows it.
	 * @param string              $inside The title of the series whose collection exists; '' for any other line.
	 * @return array<string,mixed>
	 */
	private function inside_a_series( array $line, string $inside ): array {
		$line['shown_inside'] = $inside;
		if ( '' === $inside ) {
			return $line;
		}
		$visitors             = $this->collections->public_count( $line['source'] );
		$line['visitors']     = $visitors;
		$line['inside_words'] = null === $visitors
			? sprintf( 'No collection of its own is made for it: the collection “%s” lists its editions.', $inside )
			: ( 0 === $visitors
				? sprintf( 'No collection of its own is made for it: the collection “%s” lists each edition that has a public memory. This one has none now, so visitors do not see it there.', $inside )
				: sprintf( 'No collection of its own is made for it: the collection “%1$s” lists it as one of its editions, with %2$s now.', $inside, TwoNumbers::memories( $visitors ) ) );
		if ( null !== $visitors && $visitors !== $line['memories'] ) {
			$line['numbers_words'] = TwoNumbers::in_words( TwoNumbers::SUBJECT, $line['memories'], $visitors, $line['split'] );
		}
		return $line;
	}

	/**
	 * What the collection of a line lists, which decides why its number may differ from the scan's.
	 *
	 * @param array<string,mixed> $source The line's source (contract 5.6).
	 */
	private static function lists_what( string $examine, array $source ): string {
		if ( 'series' === $examine ) {
			return TwoNumbers::SERIES;
		}
		if ( '' !== (string) ( $source['entity_type'] ?? '' ) ) {
			return TwoNumbers::NAMES;
		}
		return 'sm_subject' === ( $source['terms'][0]['taxonomy'] ?? '' ) ? TwoNumbers::SUBJECT : TwoNumbers::TERMS;
	}

	/**
	 * A kept line as the screen shows it.
	 *
	 * @param array<string,mixed> $stored A row of HierarchyStore.
	 * @return array<string,mixed>
	 */
	public function line( array $stored ): array {
		$details  = (array) $stored['details'];
		$proposal = (array) $stored['proposal'];
		$verdict  = (string) ( $details['verdict'] ?? '' );
		$status   = (string) $stored['status'];
		$mode     = (string) ( $proposal['presentation'] ?? '' );
		$needs    = $this->needs( (array) ( $details['needs'] ?? array() ) );
		$manual   = 'manual' === ( $details['origin'] ?? '' );
		$by       = (array) ( $details['by'] ?? array() );
		$sent_ref = (string) $stored['sent_ref'];
		$sent     = Decision::SENT === $status;
		// The line's collection: the one made from here, or a published one with its name. What
		// it is TODAY is asked of Discovery now; the scan's note of it may be days old.
		$found      = is_array( $details['exists_as'] ?? null ) ? $details['exists_as'] : null;
		$collection = str_starts_with( $sent_ref, 'collection:' ) ? (int) substr( $sent_ref, 11 ) : (int) ( $found['collection_id'] ?? 0 );
		$state      = $collection > 0 ? $this->collections->state_of( $collection ) : '';
		if ( ! $sent && CollectionState::GONE === $state ) {
			// A collection the scan saw under this name is no longer there: the line has none.
			$found      = null;
			$collection = 0;
			$state      = '';
		}
		$memories  = (int) ( $stored['signals']['public_documents'] ?? 0 );
		$smallest  = $this->settings->smallest_sub_collection();
		$examine   = (string) ( $details['examine'] ?? '' );
		$source    = (array) ( $proposal['source'] ?? array() );
		$split     = is_array( $details['split'] ?? null ) ? $details['split'] : null;
		$there     = '' !== $state && CollectionState::GONE !== $state;
		$kept      = ! in_array( $verdict, array( Verdict::RECOMMENDED, Verdict::SEEN ), true ) && ( $there || in_array( $status, array( Decision::APPROVED, Decision::SENT ), true ) );
		$published = CollectionState::PUBLISHED === $state;
		$visitors  = $published ? $this->collections->visitors_see( $collection ) : null;
		$lists     = $published && $this->collections->leads_only( $collection ) ? TwoNumbers::LEADS : self::lists_what( $examine, $source );
		return array(
			'key'                => (string) $stored['key'],
			'recommendation_id'  => (int) $stored['recommendation_id'],
			'title'              => (string) $stored['title'],
			'parent_key'         => (string) ( $details['parent_key'] ?? '' ),
			'depth'              => (int) ( $details['depth'] ?? 0 ),
			'examine'            => $examine,
			'section'            => (string) ( $details['section'] ?? '' ),
			'origin'             => $manual ? 'manual' : 'scan',
			'origin_label'       => $manual ? 'Added by a historian' : 'Worked out by the scan',
			'placement'          => (string) $stored['placement'],
			'placement_label'    => self::PLACEMENTS[ (string) $stored['placement'] ] ?? '',
			'verdict'            => $verdict,
			'verdict_label'      => Verdict::labels()[ $verdict ] ?? '',
			'memories'           => $memories,
			// The number visitors see now, beside the number of the scan, and what each one is.
			'visitors'           => $visitors,
			'numbers_short'      => $published ? TwoNumbers::in_short( $memories, $visitors ) : '',
			'numbers_words'      => $published ? TwoNumbers::in_words( $lists, $memories, $visitors, $split, strtolower( Config::taxonomy_labels()[ (string) ( $source['entity_type'] ?? '' ) ] ?? '' ) ) : '',
			'split'              => $split,
			'source'             => $source,
			// In the tree because a person approved it or it has a collection, though the scan would not recommend it today.
			'kept'               => $kept,
			'kept_words'         => $kept ? Verdict::kept_in_words( $verdict, $memories, $smallest, $there ? ( $published ? 'published' : 'draft' ) : '' ) : '',
			'passing'            => (int) ( $stored['signals']['secondary_documents'] ?? 0 ),
			'pdf_once'           => (int) ( $details['pdf_once'] ?? 0 ),
			'filed'              => $details['filed'] ?? null,
			'presentation'       => $mode,
			'presentation_label' => Presentation::labels()[ $mode ] ?? '',
			'presentation_words' => Presentation::in_words( $mode ),
			'lists'              => $this->lists_in_words( $proposal, $details ),
			'status'             => $status,
			'status_label'       => Decision::REJECTED === $status ? 'Not now' : ( Decision::labels()[ $status ] ?? $status ),
			'may_decide'         => Verdict::RECOMMENDED === $verdict && ! $sent,
			'may_take_back'      => in_array( $status, array( Decision::APPROVED, Decision::REJECTED ), true ),
			// Its collection was removed: it can be made wanted again, and is then made anew.
			'may_make_again'     => $sent && CollectionState::GONE === $state,
			'may_remove'         => $manual && Decision::SENT !== $status,
			'sent_ref'           => $sent_ref,
			'collection_id'      => $collection,
			'collection_url'     => $collection > 0 && CollectionState::GONE !== $state ? (string) admin_url( 'post.php?post=' . $collection . '&action=edit' ) : '',
			'collection_state'   => $state,
			'collection_label'   => '' !== $state ? CollectionState::label( $state ) : '',
			'collection_words'   => '' !== $state ? CollectionState::sentence( $state, $collection ) : '',
			'made_here'          => $sent,
			'shown_inside'       => '',
			'inside_words'       => '',
			'sent_note'          => (string) $stored['sent_note'],
			'exists_as'          => $found,
			'reasons'            => array_values( array_map( 'strval', (array) ( $details['reasons'] ?? array() ) ) ),
			'missing_data'       => array_values( array_map( 'strval', (array) ( $details['missing_data'] ?? array() ) ) ),
			'needs'              => $needs,
			'groups'             => array_values( (array) ( $details['groups'] ?? array() ) ),
			'groups_total'       => (int) ( $details['groups_total'] ?? 0 ),
			'found'              => self::found( (array) ( $details['found'] ?? array() ), (array) ( $details['by_pattern'] ?? array() ) ),
			'registry'           => $details['registry'] ?? null,
			'under'              => $details['under'] ?? null,
			'siblings'           => array_values( (array) ( $details['siblings'] ?? array() ) ),
			'published'          => array_values( (array) ( $details['published'] ?? array() ) ),
			'by_category'        => self::parts( (array) ( $by['category'] ?? array() ), static fn( string $slug ): string => ucwords( str_replace( '-', ' ', $slug ) ) ),
			'by_decade'          => self::parts( (array) ( $by['decade'] ?? array() ), array( Decades::class, 'label' ) ),
			'by_state'           => self::parts( (array) ( $by['state'] ?? array() ), fn( string $code ): string => $this->index->term_label( 'state', $code ) ),
		);
	}

	/**
	 * What a line needs from the historical dictionary, and how far that is today.
	 *
	 * @param array<string,mixed> $needs
	 * @return array{kind:string,words:string,state:string,state_label:string,entry_key:string,phrases:string[],exclude:string[],with:string[],patterns:string[],may_propose:bool}
	 */
	private function needs( array $needs ): array {
		$kind  = (string) ( $needs['kind'] ?? 'none' );
		$key   = (string) ( $needs['entry_key'] ?? '' );
		$state = (string) ( $needs['state'] ?? '' );
		$words = 'It needs nothing new: the memories already carry the terms it lists.';
		if ( 'subject' === $kind || 'approved_subject' === $kind ) {
			$entry = 'on' === $this->taxonomy_api->state() ? $this->vocabulary->find_entry( $key ) : null;
			if ( 'on' === $this->taxonomy_api->state() ) {
				$state = $entry ? ( 'approved' === ( $entry['status'] ?? '' ) ? 'approved' : 'proposed' ) : 'not_asked';
			}
			// The subject can be proposed while its rule was refused (a person who may add subjects
			// but not rules approved the line). The rule can then still be sent. Once the subject
			// is approved in the dictionary its rules are the dictionary's own business.
			$rule_waits = 'subject' === $kind && 'proposed' === $state && Decision::SENT !== ( $this->decisions->get( 'classification_rule', $key )['status'] ?? '' );
			$words = array(
				'approved'  => sprintf( 'Its subject "%s" is approved in the historical dictionary. Memories are listed once they are filed under it.', $key ),
				'proposed'  => sprintf( 'Its subject "%s" is proposed in the historical dictionary and waits there for approval. Until then the collection lists nothing.', $key ),
				'not_asked' => sprintf( 'It needs a subject "%s" in the historical dictionary, and a rule that finds its memories. Neither has been asked for yet.', $key ),
			)[ $state ] ?? '';
			if ( $rule_waits ?? false ) {
				$words .= ' The rule that finds its memories is not in the historical dictionary yet. An administrator or a manager makes it on Historical Dictionaries.';
			}
		} elseif ( 'discovery_grouping' === $kind ) {
			$words = (string) ( $needs['words'] ?? '' );
		}
		$labels = array(
			'approved'  => 'Already approved',
			'proposed'  => 'Proposed',
			'not_asked' => 'Not yet asked',
		);
		return array(
			'kind'        => $kind,
			'words'       => $words,
			'state'       => $state,
			'state_label' => $labels[ $state ] ?? '',
			'entry_key'   => $key,
			'phrases'     => array_values( array_map( 'strval', (array) ( $needs['phrases'] ?? array() ) ) ),
			'exclude'     => array_values( array_map( 'strval', (array) ( $needs['exclude'] ?? array() ) ) ),
			'with'        => array_values( array_map( 'strval', (array) ( $needs['with'] ?? array() ) ) ),
			'patterns'    => array_map( 'strval', array_keys( (array) ( $needs['patterns'] ?? array() ) ) ),
			'may_propose' => 'subject' === $kind && ( 'not_asked' === $state || ( $rule_waits ?? false ) ),
		);
	}

	/** What the collection would list, in one plain sentence. */
	private function lists_in_words( array $proposal, array $details ): string {
		$source     = (array) ( $proposal['source'] ?? array() );
		$conditions = array();
		foreach ( (array) ( $source['conditions'] ?? array() ) as $condition ) {
			$label        = strtolower( Config::taxonomy_labels()[ (string) $condition['taxonomy'] ] ?? (string) $condition['taxonomy'] );
			$conditions[] = '*' === $condition['slug']
				? ( ! empty( $condition['has'] ) ? 'have any ' . $label : 'have no ' . $label )
				: sprintf( '%s the %s "%s"', ! empty( $condition['has'] ) ? 'have' : 'do not have', $label, $this->index->term_label( (string) $condition['taxonomy'], (string) $condition['slug'] ) );
		}
		$also  = $conditions ? ' and ' . implode( ' and ', $conditions ) : '';
		$terms = (array) ( $source['terms'] ?? array() );
		$type  = (string) ( $source['entity_type'] ?? '' );
		if ( '' !== (string) ( $source['group_by'] ?? '' ) ) {
			return sprintf( 'The %ss that have public memories, in groups by %s.', $type, 'period' === $source['group_by'] ? 'period' : str_replace( '_', ' ', (string) $source['group_by'] ) );
		}
		if ( '' !== $type ) {
			return sprintf( 'The %ss that have public memories.', $type );
		}
		if ( $terms ) {
			$first = (array) $terms[0];
			$label = strtolower( Config::taxonomy_labels()[ (string) $first['taxonomy'] ] ?? (string) $first['taxonomy'] );
			return 'sm_subject' === $first['taxonomy']
				? sprintf( 'Public memories filed under the subject "%s"%s.', (string) $first['slug'], $also )
				: sprintf( 'Public memories that carry this %s%s.', $label, $also );
		}
		if ( $conditions ) {
			return sprintf( 'Public memories that %s.', implode( ' and ', $conditions ) );
		}
		return 'card' === ( $details['examine'] ?? '' ) ? 'The collections under it. It lists no memories of its own.' : '';
	}

	/**
	 * The account of the memories with no council, camp or lodge.
	 *
	 * @param array<string,mixed> $stored
	 * @return array<string,mixed>
	 */
	private function account( array $stored ): array {
		$account = (array) ( $stored['details']['account'] ?? array() );
		$by      = (array) ( $account['by'] ?? array() );
		$ids     = array_map( 'intval', (array) ( $stored['evidence']['sample_post_ids'] ?? array() ) );
		$titles  = $this->titles->of( $ids );
		return array(
			'title'       => (string) $stored['title'],
			'public'      => (int) ( $account['public'] ?? 0 ),
			'unplaced'    => (int) ( $account['unplaced'] ?? 0 ),
			'nowhere'     => (int) ( $account['nowhere'] ?? 0 ),
			'found_in'    => array_values( (array) ( $account['found_in'] ?? array() ) ),
			'subjects'    => array_values( (array) ( $account['subjects'] ?? array() ) ),
			'phrases'     => array_values( (array) ( $account['phrases'] ?? array() ) ),
			'by_category' => self::parts( (array) ( $by['category'] ?? array() ), static fn( string $slug ): string => ucwords( str_replace( '-', ' ', $slug ) ) ),
			'by_decade'   => self::parts( (array) ( $by['decade'] ?? array() ), array( Decades::class, 'label' ) ),
			'by_state'    => self::parts( (array) ( $by['state'] ?? array() ), fn( string $code ): string => $this->index->term_label( 'state', $code ) ),
			'memories'    => array_values(
				array_map(
					static fn( int $post_id ): array => array(
						'post_id' => $post_id,
						'title'   => (string) ( $titles[ $post_id ]['title'] ?? 'Memory ' . $post_id ),
						'url'     => (string) ( $titles[ $post_id ]['url'] ?? '' ),
					),
					$ids
				)
			),
		);
	}

	/**
	 * The names a person may set a condition on, each with its public memories.
	 *
	 * @return array<int,array{taxonomy:string,label:string,terms:array<int,array{slug:string,label:string,memories:int}>}>
	 */
	private function condition_kinds( int $run_id ): array {
		$this->sets->load( $run_id );
		$out = array();
		foreach ( self::CONDITION_KINDS as $kind ) {
			$terms = array();
			foreach ( $this->sets->names( $kind ) as $name_key => $memories ) {
				$slugs = $this->sets->slugs_of( $kind, (string) $name_key );
				$name  = $this->sets->term_name( $kind, (string) $name_key );
				if ( ! $slugs ) {
					continue;
				}
				$terms[] = array(
					'slug'     => $slugs[0],
					'label'    => in_array( $kind, Config::place_kinds(), true ) ? $this->index->term_label( $kind, $name ) : $name,
					'memories' => count( $memories ),
				);
			}
			usort( $terms, static fn( array $a, array $b ): int => strcasecmp( $a['label'], $b['label'] ) );
			$out[] = array(
				'taxonomy' => $kind,
				'label'    => Config::taxonomy_labels()[ $kind ] ?? $kind,
				'terms'    => $terms,
			);
		}
		return $out;
	}

	/** @return string[] How a recommendation is reached, one rule a line. */
	private static function rules( int $smallest ): array {
		return array(
			'Every number is a number of distinct public memories. A memory is counted once, however many terms it carries.',
			'A memory is about a subject when the subject is in its title or its Subject field, or the memory carries a term for it. A subject found only in the description or the PDF text is a passing mention: it is counted apart and never supports a collection.',
			sprintf( 'A collection under another is recommended when it holds at least %d public memories (the setting "Smallest sub-collection") and holds fewer than the collection above it. Below that number it is listed under "Not enough yet". A line that was approved, or that has a collection, stays in the tree all the same, with the mark "Not enough yet" and a sentence that says so.', $smallest ),
			'Beside a line with a published collection stand two numbers: what the newest scan found, and what visitors see in the collection now. They can differ, because the scan counts the memories that are about a subject and the collection lists the memories that are filed under it. Open the line to read why.',
			'When the site holds nothing to count a collection from, it is listed under "Data that is missing", with one sentence for each thing that is missing.',
			'Names are put in groups only when the memories themselves carry the state or the year, or Scouting Memories Discovery says the site holds that way of grouping. One group is no grouping.',
			sprintf( 'A name that holds %d%% or more of the memories of its kind is recommended as a card of its own, so that it does not crowd out the others.', (int) round( 100 * Config::coverage()['concentration_share'] ) ),
			sprintf( 'Two collections under one parent are flagged as much the same when the memories in both are %d%% or more of all the memories the two hold together. Neither is dropped.', (int) round( 100 * Config::hierarchy()['much_the_same_share'] ) ),
			'How many names a registry holds is never a reason and never counted. No word is recommended because it is frequent.',
			'A complete A to Z list is never recommended: those lists are in the General Index.',
			'Nothing is published from here. Approving a line and making its draft leaves a draft collection for a person to read and publish.',
		);
	}

	/**
	 * @param array<string,string> $labels
	 * @param string[]             $without
	 * @return array<int,array{value:string,label:string}>
	 */
	private static function options( array $labels, array $without = array() ): array {
		$out = array();
		foreach ( $labels as $value => $label ) {
			if ( ! in_array( $value, $without, true ) ) {
				$out[] = array(
					'value' => (string) $value,
					'label' => $label,
				);
			}
		}
		return $out;
	}

	/**
	 * @param array<string,int> $counts
	 * @return array<int,array{label:string,memories:int}>
	 */
	private static function parts( array $counts, callable $label ): array {
		$out = array();
		foreach ( $counts as $key => $memories ) {
			$out[] = array(
				'label'    => (string) $label( (string) $key ),
				'memories' => (int) $memories,
			);
		}
		return $out;
	}

	/**
	 * @param array<string,int> $found Phrase => public memories that name it in the title or the Subject field.
	 * @param array<string,int> $by_pattern The same for names written with a number: words for a person => public memories.
	 * @return array<int,array{phrase:string,memories:int,is_pattern:bool}> Most memories first.
	 */
	private static function found( array $found, array $by_pattern ): array {
		$found += $by_pattern;
		arsort( $found, SORT_NUMERIC );
		$out = array();
		foreach ( $found as $phrase => $memories ) {
			$out[] = array(
				'phrase'     => (string) $phrase,
				'memories'   => (int) $memories,
				'is_pattern' => isset( $by_pattern[ $phrase ] ),
			);
		}
		return $out;
	}

	/** @return array{state:string,can:bool,words:string} */
	private static function other_plugin( ContractApi $api, string $method, string $cannot ): array {
		$state = $api->state();
		$can   = $api->offers( $method );
		$words = '';
		if ( 'off' === $state ) {
			$words = sprintf( '%s is not switched on. %s', $api->name(), $cannot );
		} elseif ( ! $can ) {
			$words = sprintf( '%s cannot take this yet (it reports shared contract %s). %s', $api->name(), $api->reported_version(), $cannot );
		}
		return array(
			'state' => $state,
			'can'   => $can,
			'words' => $words,
		);
	}
}
