<?php
namespace ScoutingMemories\Analysis\Application\Coverage;

use ScoutingMemories\Analysis\Domain\Coverage\Aboutness;
use ScoutingMemories\Analysis\Domain\Coverage\FilingRows;
use ScoutingMemories\Analysis\Domain\Coverage\MemorySets;
use ScoutingMemories\Analysis\Domain\Coverage\NamePatterns;
use ScoutingMemories\Analysis\Domain\Text\Normalizer;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DocumentStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\FilingStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryReader;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermQueries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a description of a set of memories into the public memories in it.
 *
 * One job: answer "which public memories of this scan are these?" from this plugin's own
 * tables, for the ways a collection can say what it lists: a term, any term of a taxonomy,
 * the terms and conditions of the shared contract (section 5.6), and a list of phrases
 * (told apart: the memories that are about them, and the passing mentions). A set is an
 * array with post numbers as keys (see Domain\Coverage\MemorySets).
 */
final class SetResolver {

	private const KINDS = array( 'category', 'state', 'council', 'camp', 'lodge', 'sm_subject', FilingRows::DECADE );

	private int $run_id = 0;

	/** @var array<string,array<string,array<int,true>>> Kind => name key => memories. */
	private array $sets = array();

	/** @var array<string,array<string,array{name_key:string,term_name:string}>> Kind => term slug => its name. */
	private array $slugs = array();

	/** @var array<int,true> */
	private array $public = array();

	/** @var array<int,string[]>|null Public memory => its title and Subject field values, cleaned; null until asked. */
	private ?array $typed = null;

	public function __construct(
		private FilingStore $filings,
		private DocumentStore $documents,
		private TermQueries $phrases,
		private MemoryReader $reader,
		private Normalizer $normalizer
	) {}

	/** Reads what the memories of a scan are filed under, once. */
	public function load( int $run_id ): void {
		if ( $run_id === $this->run_id ) {
			return;
		}
		$this->run_id = $run_id;
		$this->sets   = $this->filings->sets( $run_id, self::KINDS );
		$this->slugs  = $this->filings->slugs( $run_id, self::KINDS );
		$this->public = $this->documents->public_ids( $run_id );
		$this->typed  = null;
	}

	/** @return array<int,true> Every public memory of the scan. */
	public function everything(): array {
		return $this->public;
	}

	/** @return array<string,array<int,true>> Name key => memories, for one kind. */
	public function names( string $kind ): array {
		return $this->sets[ $kind ] ?? array();
	}

	/** What a name of a kind is called by its term ("general_herkimer_council_400"); '' when unknown. */
	public function term_name( string $kind, string $name_key ): string {
		foreach ( $this->slugs[ $kind ] ?? array() as $term ) {
			if ( $term['name_key'] === $name_key ) {
				return $term['term_name'];
			}
		}
		return '';
	}

	/** @return string[] The names of every term counted under one name. */
	public function term_names( string $kind, string $name_key ): array {
		return array_values( array_unique( array_column( array_filter( $this->slugs[ $kind ] ?? array(), static fn( array $term ): bool => $term['name_key'] === $name_key ), 'term_name' ) ) );
	}

	/** @return string[] The term slugs counted under one name. */
	public function slugs_of( string $kind, string $name_key ): array {
		$slugs = array();
		foreach ( $this->slugs[ $kind ] ?? array() as $slug => $term ) {
			if ( $term['name_key'] === $name_key ) {
				$slugs[] = (string) $slug;
			}
		}
		sort( $slugs, SORT_STRING );
		return $slugs;
	}

	/** @return array<int,true> The memories that carry any term of a taxonomy. */
	public function any( string $kind ): array {
		return MemorySets::any( $this->names( $kind ) );
	}

	/** @return array<int,true> The memories that carry one term; "*" means any term of the taxonomy. */
	public function term( string $kind, string $slug ): array {
		if ( '*' === $slug ) {
			return $this->any( $kind );
		}
		$name_key = $this->slugs[ $kind ][ $slug ]['name_key'] ?? $slug;
		return $this->sets[ $kind ][ $name_key ] ?? array();
	}

	/**
	 * The memories the source of a line names (shared contract 5.6). What a published collection lists is worked out by CollectionMembers.
	 *
	 * @param array<string,mixed> $source terms, match, entity_type, conditions.
	 * @return array<int,true>
	 */
	public function source( array $source ): array {
		$sets = array();
		foreach ( (array) ( $source['terms'] ?? array() ) as $term ) {
			if ( is_array( $term ) && isset( $term['taxonomy'], $term['slug'] ) ) {
				$sets[] = $this->term( (string) $term['taxonomy'], (string) $term['slug'] );
			}
		}
		$entity_type = (string) ( $source['entity_type'] ?? '' );
		if ( $sets ) {
			$set = 'all' === ( $source['match'] ?? 'any' ) ? MemorySets::every( $sets ) : MemorySets::any( $sets );
		} elseif ( '' !== $entity_type ) {
			$set = $this->any( $entity_type );
		} else {
			$set = (array) ( $source['conditions'] ?? array() ) ? $this->public : array();
		}
		foreach ( (array) ( $source['conditions'] ?? array() ) as $condition ) {
			if ( ! is_array( $condition ) || ! isset( $condition['taxonomy'], $condition['slug'] ) ) {
				continue;
			}
			$with = $this->term( (string) $condition['taxonomy'], (string) $condition['slug'] );
			$set  = ! empty( $condition['has'] ) ? MemorySets::both( $set, $with ) : MemorySets::without( $set, $with );
		}
		return $set;
	}

	/**
	 * The memories that name one of some phrases.
	 *
	 * @param string[] $phrases As the scan keeps them: lower case, one space between words.
	 * @param string[] $exclude Phrases that rule a memory out when it names one of them.
	 * @param string[] $with    Phrases of which a memory must also name one in its title or Subject field; none for no such demand.
	 * @param array<string,string> $patterns Words for a person => a regular expression: names written with a number, looked for in the titles and Subject fields.
	 * @return array{about:array<int,true>,passing:array<int,true>,pdf_once:int,found:array<string,array<int,true>>,by_pattern:array<string,array<int,true>>}
	 *         "about": named in the title or the Subject field. "passing": only in the
	 *         description, the excerpt or repeated in the PDF text. "pdf_once": the most public
	 *         memories any one of the phrases is in once or twice in PDF text only. "found":
	 *         phrase => the public memories that name it in the title or the Subject field;
	 *         "by_pattern": the same for each pattern.
	 */
	public function phrases( array $phrases, array $exclude = array(), array $with = array(), array $patterns = array() ): array {
		$rows   = $this->phrases->find_many( $this->run_id, array_values( array_unique( $phrases ) ) );
		$ids    = array();
		foreach ( $rows as $phrase => $row ) {
			$ids[ (int) $row['id'] ] = (string) $phrase;
		}
		$fields = array();
		$found  = array_fill_keys( array_values( array_unique( $phrases ) ), array() );
		foreach ( $this->phrases->public_memories( $this->run_id, array_keys( $ids ) ) as $term_id => $memories ) {
			foreach ( $memories as $post_id => $pair ) {
				$fields[ $post_id ] = ( $fields[ $post_id ] ?? 0 ) | $pair[1];
				if ( Aboutness::is_about( $pair[1] ) ) {
					$found[ $ids[ $term_id ] ][ $post_id ] = true;
				}
			}
		}
		// A scan keeps no phrase that it met in one memory only. Such a phrase is looked for in the titles and Subject fields themselves.
		$rare  = array_filter( array_diff( array_map( 'strval', array_keys( $found ) ), $ids ), 'strlen' );
		$found = array_replace( $found, $rare ? $this->by_pattern( array_combine( $rare, array_map( array( NamePatterns::class, 'of_phrase' ), $rare ) ) ) : array() );

		$by_pattern = $patterns ? $this->by_pattern( $patterns ) : array();
		// A name found by a pattern is in the title or the Subject field: the memory is about it.
		$split = Aboutness::split( MemorySets::any( array_merge( array_values( $found ), array_values( $by_pattern ) ) ), $fields );
		if ( $with ) {
			$in               = $this->phrases( $with )['about'];
			$split['about']   = MemorySets::both( $split['about'], $in );
			$split['passing'] = MemorySets::both( $split['passing'], $in );
		}
		if ( $exclude ) {
			$out              = $this->phrases( $exclude )['about'];
			$split['about']   = MemorySets::without( $split['about'], $out );
			$split['passing'] = MemorySets::without( $split['passing'], $out );
		}
		return array(
			'about'      => $split['about'],
			'passing'    => $split['passing'],
			'pdf_once'   => $rows ? max( array_column( $rows, 'public_passing_documents' ) ) : 0,
			'found'      => $found,
			'by_pattern' => $by_pattern,
		);
	}

	/**
	 * @param array<string,string> $patterns Words for a person => regular expression.
	 * @return array<string,array<int,true>> The same words => the public memories whose title or Subject field holds such a name.
	 */
	private function by_pattern( array $patterns ): array {
		if ( null === $this->typed ) {
			$this->typed = array();
			foreach ( array_chunk( array_keys( $this->public ), 500 ) as $ids ) {
				foreach ( $this->reader->read( $ids ) as $post_id => $record ) {
					$this->typed[ $post_id ] = array_map( array( $this->normalizer, 'phrase' ), array_merge( array( $record->document->title ), $record->document->subject ) );
				}
			}
		}
		$sets = array_fill_keys( array_keys( $patterns ), array() );
		foreach ( $this->typed as $post_id => $texts ) {
			foreach ( NamePatterns::found_in( $texts, $patterns ) as $words ) {
				$sets[ $words ][ $post_id ] = true;
			}
		}
		return $sets;
	}

	/**
	 * For each memory of a set, the names of one kind it is filed under.
	 *
	 * @param array<int,mixed> $set
	 * @return array<int,string[]>
	 */
	public function filed_under( array $set, string $kind ): array {
		$by = array();
		foreach ( $this->names( $kind ) as $name_key => $memories ) {
			foreach ( array_intersect_key( $memories, $set ) as $post_id => $unused ) {
				$by[ $post_id ][] = (string) $name_key;
			}
		}
		return $by;
	}
}
