<?php
namespace ScoutingMemories\Analysis\Application\Hierarchy;

use ScoutingMemories\Analysis\Application\Coverage\SetResolver;
use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Coverage\Decades;
use ScoutingMemories\Analysis\Domain\Coverage\FilingRows;
use ScoutingMemories\Analysis\Domain\Coverage\MemorySets;
use ScoutingMemories\Analysis\Domain\Hierarchy\GroupingRule;
use ScoutingMemories\Analysis\Domain\Hierarchy\Presentation;
use ScoutingMemories\Analysis\Domain\Hierarchy\Verdict;
use ScoutingMemories\Analysis\Domain\Recommendation\ProposalFactory;
use ScoutingMemories\Analysis\Domain\Text\Normalizer;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryRegistry;
use ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyVocabulary;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Examines one line of the hierarchy against what the archive holds.
 *
 * One job: for a line of config/hierarchy-candidates.php (or one a historian wrote), find
 * the distinct public memories that are about it and say what follows: recommended, not
 * enough yet, or data that is missing; how it would be shown; and what it needs from the
 * historical dictionary. Every answer comes from this plugin's own tables. Nothing is
 * guessed and no name is made up: a line the site cannot count is said to be missing.
 *
 * A line that was examined is an array ("node") with: key, parent_key, title, examine,
 * origin, verdict, what (for the presentation), set (its memories), scope (the memories the
 * lines under it keep to; null for none), passing, reasons[], missing_data[], needs,
 * groups[], source, entity_type, registry, own_memories, filed, split (how the memories it
 * counts and the memories filed under its approved subject go together; null for none).
 */
final class CandidateExaminer {

	/** From this share of all memories in one group on, the groups are said to share most of them. */
	private const GROUPS_SHARE_MOST = 0.8;

	/** @var array<string,array<int,array<string,mixed>>> Parent entry key => the approved subjects under it. */
	private array $under = array();

	private bool $vocabulary_read = false;

	public function __construct(
		private SetResolver $sets,
		private DiscoveryRegistry $registry,
		private TaxonomyVocabulary $vocabulary,
		private ScoutingFormsIndex $index,
		private Normalizer $normalizer
	) {}

	/**
	 * @param array<string,mixed>      $line     One line of the candidates, without its children.
	 * @param array<string,mixed>|null $parent   The examined line above it.
	 * @param int                      $smallest The smallest sub-collection.
	 * @return array<string,mixed> The node.
	 */
	public function examine( array $line, ?array $parent, int $smallest ): array {
		$node = array(
			'key'          => (string) $line['key'],
			'parent_key'   => $parent ? (string) $parent['key'] : '',
			'title'        => (string) $line['title'],
			'examine'      => (string) ( $line['examine'] ?? 'card' ),
			'origin'       => (string) ( $line['origin'] ?? 'scan' ),
			'verdict'      => Verdict::NOT_ENOUGH,
			'what'         => Presentation::IS_LISTING,
			'set'          => array(),
			'scope'        => null,
			'passing'      => 0,
			'pdf_once'     => 0,
			'reasons'      => array(),
			'missing_data' => array(),
			'needs'        => array( 'kind' => 'none' ),
			'groups'       => array(),
			'found'        => array(),
			'patterns'     => array(),
			'source'       => array(
				'terms'       => array(),
				'match'       => 'any',
				'entity_type' => '',
			),
			'entity_type'  => (string) ( $line['entity_type'] ?? '' ),
			'registry'     => null,
			'own_memories' => false,
			'filed'        => null,
			'split'        => null,
			'inherit'      => ! isset( $line['inherit'] ) || (bool) $line['inherit'],
			'presentation' => (string) ( $line['presentation'] ?? '' ),
		);
		$within = $node['inherit'] && $parent && is_array( $parent['scope'] ) ? $parent['scope'] : null;

		switch ( $node['examine'] ) {
			case 'names':
				return $this->names( $node, $within, $smallest );
			case 'grouping':
				return $this->grouping( $node, $line, $within, $smallest );
			case 'terms':
				return $this->terms( $node, $line, $within, $smallest );
			case 'phrases':
				return $this->phrases( $node, $line, $within, $smallest );
			case 'series':
				return $this->series( $node, $line, $smallest );
			case 'registry_fact':
				return $this->registry_fact( $node, $line, $within );
		}
		return $this->card( $node, $line );
	}

	/**
	 * The approved subjects under an approved subject, each examined as a line of its own.
	 *
	 * @param array<string,mixed> $series The examined series.
	 * @return array<int,array<string,mixed>> Nodes, by name.
	 */
	public function editions( array $series, int $smallest ): array {
		$nodes = array();
		foreach ( $this->subjects_under( (string) ( $series['needs']['entry_key'] ?? '' ) ) as $entry ) {
			$key   = (string) $entry['entry_key'];
			$about = $this->about_subject( $entry );
			$node  = $this->examine(
				array(
					'key'     => 'edition-' . $key,
					'title'   => (string) $entry['canonical_name'],
					'examine' => 'edition',
				),
				$series,
				$smallest
			);
			$node['what']      = Presentation::IS_ONE;
			$node['set']       = $about['about'];
			$node['scope']     = $about['about'];
			$node['passing']   = count( $about['passing'] );
			$node['filed']     = count( $about['filed'] );
			$node['split']     = self::split( $about['about'], $about['filed'] );
			$node['source']    = self::subject_source( $key );
			$node['needs']     = array(
				'kind'      => 'approved_subject',
				'entry_key' => $key,
				'state'     => 'approved',
			);
			$node['verdict']   = Verdict::of( count( $about['about'] ), null, $smallest );
			$node['reasons'][] = self::filed_sentence( count( $about['filed'] ), count( $about['about'] ) );
			$node['reasons'][] = Verdict::in_words( $node['verdict'], count( $about['about'] ), null, $smallest );
			$nodes[]           = $node;
		}
		usort( $nodes, static fn( array $a, array $b ): int => strcmp( $a['title'], $b['title'] ) );
		return $nodes;
	}

	/** A card that leads to the collections under it; with conditions of its own it also lists memories. */
	private function card( array $node, array $line ): array {
		$node['what'] = Presentation::IS_CARD;
		$conditions   = self::conditions( $line );
		if ( $conditions ) {
			$node['source']['conditions'] = $conditions;
			$node['set']                  = $this->sets->source( $node['source'] );
			$node['scope']                = $node['set'];
			$node['own_memories']         = true;
			$node['reasons'][]            = sprintf( '%s public memories meet its own conditions.', number_format( count( $node['set'] ) ) );
		}
		return $node;
	}

	/** The councils, camps or lodges that have public memories. */
	private function names( array $node, ?array $within, int $smallest ): array {
		$kind  = $node['entity_type'];
		$label = strtolower( Config::taxonomy_labels()[ $kind ] ?? $kind );
		$set   = $this->sets->any( $kind );
		$set   = null === $within ? $set : MemorySets::both( $set, $within );
		$names = 0;
		foreach ( $this->sets->names( $kind ) as $memories ) {
			$names += MemorySets::shared( $memories, $set ) > 0 ? 1 : 0;
		}
		$states = count( array_unique( array_merge( array(), ...array_values( $this->sets->filed_under( $set, 'state' ) ) ) ) );

		$node['what']                  = Presentation::IS_NAMES;
		$node['set']                   = $set;
		$node['scope']                 = $set;
		$node['source']['entity_type'] = $kind;
		$node['registry']              = $this->registry_numbers( $kind, $names );
		$node['has_grouping']          = GroupingRule::allows( 'state', $this->registry->groups( $kind, 'state' ), $states );
		$node['verdict']               = Verdict::of( count( $set ), null === $within ? null : count( $within ), $smallest );
		$node['reasons'][]             = sprintf( '%1$s public memories carry a %2$s. Together they carry %3$s different %2$ss.', number_format( count( $set ) ), $label, number_format( $names ) );
		$node['reasons'][]             = Verdict::in_words( $node['verdict'], count( $set ), null === $within ? null : count( $within ), $smallest );
		$node['reasons'][]             = 'It needs no new tagging: the memories already carry these terms.';
		return $node;
	}

	/** Names in groups: by the state or by the decade the memories themselves carry. */
	private function grouping( array $node, array $line, ?array $within, int $smallest ): array {
		$kind   = $node['entity_type'];
		$method = (string) ( $line['group_by'] ?? 'state' );
		$label  = strtolower( Config::taxonomy_labels()[ $kind ] ?? $kind );
		$base   = $this->sets->any( $kind );
		$base   = null === $within ? $base : MemorySets::both( $base, $within );
		$by     = 'period' === $method ? FilingRows::DECADE : $method;
		$groups = array();
		foreach ( in_array( $method, GroupingRule::FROM_MEMORIES, true ) ? $this->sets->names( $by ) : array() as $group_key => $memories ) {
			if ( 'period' === $method && ! Decades::is_decade( (string) $group_key ) ) {
				continue;
			}
			$inside = MemorySets::both( $memories, $base );
			if ( ! $inside ) {
				continue;
			}
			$names = 0;
			foreach ( $this->sets->names( $kind ) as $of_name ) {
				$names += MemorySets::shared( $of_name, $inside ) > 0 ? 1 : 0;
			}
			$groups[] = array(
				'key'      => (string) $group_key,
				'label'    => 'period' === $method ? Decades::label( (string) $group_key ) : $this->group_label( $by, (string) $group_key ),
				'names'    => $names,
				'memories' => count( $inside ),
				'set'      => $inside,
			);
		}
		usort( $groups, static fn( array $a, array $b ): int => $b['memories'] <=> $a['memories'] ?: strcmp( $a['label'], $b['label'] ) );
		$set     = MemorySets::any( array_column( $groups, 'set' ) );
		$listed  = $this->registry->groups( $kind, $method );
		$allowed = GroupingRule::allows( $method, $listed, count( $groups ) );

		$node['what']    = Presentation::IS_GROUPS;
		$node['set']     = $set;
		$node['scope']   = $set;
		$node['groups']  = array_map(
			static fn( array $group ): array => array(
				'key'      => $group['key'],
				'label'    => $group['label'],
				'names'    => $group['names'],
				'memories' => $group['memories'],
			),
			$groups
		);
		$node['source']  = array(
			'terms'       => array(),
			'match'       => 'any',
			'entity_type' => $kind,
			'group_by'    => $method,
			'group_order' => 'period' === $method ? 'oldest' : 'name',
		);
		$node['verdict'] = $allowed ? Verdict::of( count( $set ), null, $smallest ) : ( $groups ? Verdict::NOT_ENOUGH : Verdict::MISSING );
		if ( $groups ) {
			$node['reasons'][] = sprintf(
				'%1$s of the %2$s public memories that carry a %3$s also carry a %4$s. That gives %5$s %6$s.',
				number_format( count( $set ) ),
				number_format( count( $base ) ),
				$label,
				'period' === $method ? 'year' : 'state',
				number_format( count( $groups ) ),
				1 === count( $groups ) ? 'group' : 'groups'
			);
		}
		$several = 'period' === $method ? MemorySets::shared( $base, $this->sets->names( FilingRows::DECADE )[ Decades::SEVERAL ] ?? array() ) : 0;
		if ( $several > 0 ) {
			$node['reasons'][] = sprintf( '%s more carry years that are more than %d decades apart. They fit no single period and are left out of the groups.', number_format( $several ), Config::coverage()['max_decades'] );
		}
		$refusal = GroupingRule::refusal( $method, $listed, count( $groups ) );
		if ( '' !== $refusal ) {
			$node[ $groups ? 'reasons' : 'missing_data' ][] = $refusal;
		} else {
			$node['reasons'][] = Verdict::in_words( $node['verdict'], count( $set ), null, $smallest );
			$node['reasons'][] = 'It needs no new tagging: the memories already carry these terms.';
			if ( $listed >= GroupingRule::FEWEST_GROUPS && $listed !== count( $groups ) ) {
				$node['reasons'][] = sprintf( 'Scouting Memories Discovery would show %1$s groups: it places a name by its record in the index, and %2$s of the names with memories have one that says so. The %3$s groups counted here come from the terms on the memories.', number_format( $listed ), number_format( $this->registry->grouped_names( $kind, $method ) ), number_format( count( $groups ) ) );
			}
			if ( $listed < GroupingRule::FEWEST_GROUPS ) {
				$node['needs'] = array(
					'kind'  => 'discovery_grouping',
					'words' => sprintf( 'Scouting Memories Discovery has not said yet that it can group %ss this way. Until it does, it may refuse the draft.', $label ),
				);
			}
		}
		return $node;
	}

	/** Memories that meet conditions on terms they already carry. */
	private function terms( array $node, array $line, ?array $within, int $smallest ): array {
		$node['source']['conditions'] = self::conditions( $line );
		$set                          = $this->sets->source( $node['source'] );
		$set                          = null === $within ? $set : MemorySets::both( $set, $within );
		$node['set']                  = $set;
		$node['scope']                = $set;
		$node['verdict']              = Verdict::of( count( $set ), null === $within ? null : count( $within ), $smallest );
		$node['reasons'][]            = sprintf( '%s public memories meet these conditions: %s.', number_format( count( $set ) ), $this->conditions_in_words( $node['source']['conditions'] ) );
		$node['reasons'][]            = Verdict::in_words( $node['verdict'], count( $set ), null === $within ? null : count( $within ), $smallest );
		$node['reasons'][]            = 'It needs no new tagging: the memories already carry these terms.';
		return $node;
	}

	/** A subject named by words. A memory is about it when a word is in its title or its Subject field. */
	private function phrases( array $node, array $line, ?array $within, int $smallest ): array {
		$phrases = $this->normal( (array) ( $line['phrases'] ?? array() ) );
		$exclude = $this->normal( (array) ( $line['exclude'] ?? array() ) );
		$with     = $this->normal( (array) ( $line['with'] ?? array() ) );
		$patterns = array_map( 'strval', (array) ( $line['patterns'] ?? array() ) );
		$found    = $this->sets->phrases( $phrases, $exclude, $with, $patterns );
		$scope   = $within;
		$own     = self::conditions( $line );
		if ( $own ) {
			$meeting = $this->sets->source( array( 'conditions' => $own ) );
			$scope   = null === $scope ? $meeting : MemorySets::both( $scope, $meeting );
		}
		$about   = null === $scope ? $found['about'] : MemorySets::both( $found['about'], $scope );
		$passing = null === $scope ? $found['passing'] : MemorySets::both( $found['passing'], $scope );
		$key     = ProposalFactory::entry_key( (string) ( $line['entry_key'] ?? $node['title'] ) );
		$entry   = $this->vocabulary->find_entry( $key );
		// Each word and pattern with the memories it brought in, after everything that was left out.
		$counted = static fn( array $sets ): array => array_map( static fn( array $set ): int => MemorySets::shared( $set, $about ), $sets );
		$words   = $counted( $found['found'] );
		$names   = $counted( $found['by_pattern'] );
		$used    = array_keys( array_filter( $words ) );

		$node['set']      = $about;
		$node['scope']    = $about;
		$node['passing']  = count( $passing );
		$node['pdf_once'] = $found['pdf_once'];
		$node['found']    = $words;
		$node['patterns'] = array_filter( $names );
		if ( $entry && 'approved' === ( $entry['status'] ?? '' ) ) {
			$filed         = $this->sets->term( ProposalFactory::TAXONOMY, $key );
			$node['split'] = self::split( $about, null === $scope ? $filed : MemorySets::both( $filed, $scope ) );
		}
		$node['source']   = self::subject_source( $key ) + ( $own ? array( 'conditions' => $own ) : array() );
		$node['needs']    = array(
			'kind'      => 'subject',
			'entry_key' => $key,
			'name'      => (string) ( $line['entry_name'] ?? $node['title'] ),
			'domain'    => (string) ( $line['domain'] ?? '' ),
			'state'     => $entry ? ( 'approved' === ( $entry['status'] ?? '' ) ? 'approved' : 'proposed' ) : 'not_asked',
			'phrases'   => $used ? $used : $phrases,
			'exclude'   => $exclude,
			'with'      => $with,
			'patterns'  => $patterns,
		);
		$node['verdict']  = $about ? Verdict::of( count( $about ), null === $within ? null : count( $within ), $smallest ) : Verdict::MISSING;
		$where            = $own ? ' among the memories that ' . $this->conditions_in_words( $own ) : ( null !== $within ? ' among the memories of the collection above it' : '' );
		if ( $about ) {
			$node['reasons'][] = sprintf( 1 === count( $about ) ? '%s public memory names it in the title or the Subject field%s.' : '%s public memories name it in the title or the Subject field%s.', number_format( count( $about ) ), $where );
			$node['reasons'][] = Verdict::in_words( $node['verdict'], count( $about ), null === $within ? null : count( $within ), $smallest );
		} else {
			$node['missing_data'][] = sprintf( 'No public memory names it in its title or its Subject field%s.', $where );
		}
		if ( $passing ) {
			$node['reasons'][] = sprintf( 1 === count( $passing ) ? '%s more mentions it only in the description or the PDF text. A passing mention does not count.' : '%s more mention it only in the description or the PDF text. A passing mention does not count.', number_format( count( $passing ) ) );
		}
		if ( '' !== (string) ( $line['missing'] ?? '' ) ) {
			$node['missing_data'][] = (string) $line['missing'];
		}
		return $node;
	}

	/** An approved subject and the approved subjects under it. */
	private function series( array $node, array $line, int $smallest ): array {
		$key   = (string) ( $line['entry_key'] ?? '' );
		$entry = $this->vocabulary->find_entry( $key );
		$node['what']   = Presentation::IS_SERIES;
		$node['source'] = self::subject_source( $key );
		$node['needs']  = array(
			'kind'      => 'approved_subject',
			'entry_key' => $key,
			'state'     => $entry && 'approved' === ( $entry['status'] ?? '' ) ? 'approved' : ( $entry ? 'proposed' : 'not_asked' ),
		);
		if ( 'approved' !== $node['needs']['state'] ) {
			$node['verdict']        = Verdict::MISSING;
			$node['missing_data'][] = sprintf( '"%s" is not an approved subject in the historical dictionary, so no memory is filed under it.', $node['title'] );
			return $node;
		}
		$own      = $this->about_subject( $entry );
		$about    = array( $own['about'] );
		$filed    = array( $own['filed'] );
		$passing  = array( $own['passing'] );
		$editions = $this->subjects_under( $key );
		$with     = 0;
		foreach ( $editions as $edition ) {
			$of        = $this->about_subject( $edition );
			$about[]   = $of['about'];
			$filed[]   = $of['filed'];
			$passing[] = $of['passing'];
			$with     += $of['about'] ? 1 : 0;
		}
		$set = MemorySets::any( $about );

		$node['set']       = $set;
		$node['scope']     = $set;
		$node['filed']     = MemorySets::distinct( $filed );
		$node['split']     = self::split( $set, MemorySets::any( $filed ) );
		$node['passing']   = count( MemorySets::without( MemorySets::any( $passing ), $set ) );
		$node['verdict']   = Verdict::of( count( $set ), null, $smallest );
		$node['reasons'][] = sprintf( 'It is an approved subject with %s approved subjects under it; %s of them have public memories. Only approved subjects are shown as editions.', number_format( count( $editions ) ), number_format( $with ) );
		$node['reasons'][] = self::filed_sentence( $node['filed'], count( $set ) );
		$node['reasons'][] = Verdict::in_words( $node['verdict'], count( $set ), null, $smallest );
		return $node;
	}

	/** Something only a record of the name could say: active or former, merged. */
	private function registry_fact( array $node, array $line, ?array $within ): array {
		$kind   = $node['entity_type'];
		$method = (string) ( $line['group_by'] ?? '' );
		$listed = $this->registry->groups( $kind, $method );
		$node['what']   = Presentation::IS_GROUPS;
		$node['source'] = array(
			'terms'       => array(),
			'match'       => 'any',
			'entity_type' => $kind,
			'group_by'    => $method,
			'group_order' => 'name',
		);
		if ( '' !== (string) ( $line['held'] ?? '' ) ) {
			$node['reasons'][] = (string) $line['held'];
		}
		$node['needs'] = array(
			'kind'  => 'discovery_grouping',
			'words' => 'It needs no term and no rule. It needs Scouting Memories Discovery to group these names this way, from the index of names.',
		);
		if ( ! $this->registry->is_known() ) {
			// The index holds the fact; for how many names with memories it is filled in, only Discovery can say.
			$node['verdict']   = '' !== (string) ( $line['held'] ?? '' ) ? Verdict::WAITS : Verdict::MISSING;
			$node[ Verdict::WAITS === $node['verdict'] ? 'reasons' : 'missing_data' ][] = 'Scouting Memories Discovery does not say yet for how many of these names it is filled in. This line waits for that list of names and is examined at the first scan after Discovery gives it.';
			if ( Verdict::MISSING === $node['verdict'] ) {
				array_unshift( $node['missing_data'], (string) ( $line['missing'] ?? 'The site does not hold what this needs.' ) );
			}
			return $node;
		}
		if ( GroupingRule::allows( $method, $listed, 0 ) ) {
			$set               = $this->sets->any( $kind );
			$set               = null === $within ? $set : MemorySets::both( $set, $within );
			$node['set']       = $set;
			$node['scope']     = $set;
			$groups            = $this->registry->group_counts( $kind, $method );
			$source            = (array) $this->registry->source( $kind );
			$node['groups']    = $groups;
			$node['verdict']   = Verdict::RECOMMENDED;
			$node['reasons'][] = sprintf( 'Scouting Memories Discovery lists this way of grouping, with %s groups that have memories.', number_format( $listed ) );
			if ( 'period' === $method ) {
				$node['source']['group_order'] = 'oldest';
			}
			if ( $groups && count( $groups ) <= 4 ) {
				$node['reasons'][] = implode(
					' ',
					array_map(
						static fn( array $group ): string => sprintf( '%s: %s names, %s public memories.', $group['label'], number_format( $group['names'] ), number_format( $group['memories'] ) ),
						$groups
					)
				);
			}
			$largest = $groups ? max( array_column( $groups, 'memories' ) ) : 0;
			$through = (int) ( $source['public_documents'] ?? 0 );
			if ( count( $groups ) > 2 && $through > 0 && $largest / $through >= self::GROUPS_SHARE_MOST ) {
				$node['reasons'][] = sprintf( 'The groups share most of their memories: a name is in every group it belongs to, and the largest group alone reaches %s of the %s memories. Read the draft before publishing it.', number_format( $largest ), number_format( $through ) );
			}
			if ( $through > 0 && $through !== count( $set ) ) {
				$node['reasons'][] = sprintf( 'Scouting Memories Discovery reaches %s public memories through the names on record; %s carry a term of this kind. The difference is terms that stand for no record of the index (see the report "Data to look at").', number_format( $through ), number_format( count( $set ) ) );
			}
			return $node;
		}
		$node['verdict']        = Verdict::MISSING;
		$node['missing_data'][] = (string) ( $line['missing'] ?? 'The site does not hold what this needs.' );
		$node['missing_data'][] = 'Scouting Memories Discovery lists no way to group these names by it: it is filled in for too few of the names that have memories.';
		return $node;
	}

	/**
	 * The public memories that are about an approved subject: they carry its term, or one of
	 * its names is in their title or Subject field.
	 *
	 * @param array<string,mixed> $entry A dictionary entry.
	 * @return array{about:array<int,true>,filed:array<int,true>,passing:array<int,true>}
	 */
	private function about_subject( array $entry ): array {
		$filed = $this->sets->term( ProposalFactory::TAXONOMY, (string) $entry['entry_key'] );
		$names = array_merge( array( (string) ( $entry['canonical_name'] ?? '' ) ), array_map( 'strval', (array) ( $entry['aliases'] ?? array() ) ) );
		$named = $this->sets->phrases( $this->normal( $names ) );
		$about = MemorySets::any( array( $filed, $named['about'] ) );
		return array(
			'about'   => $about,
			'filed'   => $filed,
			'passing' => MemorySets::without( $named['passing'], $about ),
		);
	}

	/** @return array<int,array<string,mixed>> The approved subjects whose parent is this one. */
	private function subjects_under( string $entry_key ): array {
		if ( ! $this->vocabulary_read ) {
			$this->vocabulary_read = true;
			for ( $offset = 0; $offset < 5000; $offset += 100 ) {
				$entries = $this->vocabulary->approved( 100, $offset );
				foreach ( (array) $entries as $entry ) {
					$this->under[ (string) ( $entry['parent_entry_key'] ?? '' ) ][] = $entry;
				}
				if ( ! $entries || count( $entries ) < 100 ) {
					break;
				}
			}
		}
		return '' === $entry_key ? array() : ( $this->under[ $entry_key ] ?? array() );
	}

	/**
	 * Names on record, from the Discovery plugin only; kept apart from the names that have memories.
	 *
	 * @return array{entity_type:string,with_memories:int,known:bool,total:int,with_documents:int,sentence:string}
	 */
	private function registry_numbers( string $kind, int $names_with_memories ): array {
		$label  = strtolower( Config::taxonomy_labels()[ $kind ] ?? $kind );
		$source = $this->registry->source( $kind );
		return array(
			'entity_type'    => $kind,
			'with_memories'  => $names_with_memories,
			'known'          => null !== $source,
			'total'          => (int) ( $source['total'] ?? 0 ),
			'with_documents' => (int) ( $source['with_public_documents'] ?? 0 ),
			'sentence'       => $source
				? sprintf( '%1$s %2$ss are on record; %3$s of them have at least one public memory.', number_format( (int) $source['total'] ), $label, number_format( (int) $source['with_public_documents'] ) )
				: sprintf( 'How many %ss are on record is not known yet: Scouting Memories Discovery does not say.', $label ),
		);
	}

	private function group_label( string $kind, string $name_key ): string {
		$term = $this->sets->term_name( $kind, $name_key );
		return '' === $term ? $name_key : $this->index->term_label( $kind, $term );
	}

	/**
	 * @param array<int,array{taxonomy:string,slug:string,has:bool}> $conditions
	 */
	public function conditions_in_words( array $conditions ): string {
		$words = array();
		foreach ( $conditions as $condition ) {
			$label   = strtolower( Config::taxonomy_labels()[ $condition['taxonomy'] ] ?? $condition['taxonomy'] );
			$words[] = '*' === $condition['slug']
				? ( $condition['has'] ? 'have any ' . $label : 'have no ' . $label )
				: sprintf( '%s the %s "%s"', $condition['has'] ? 'have' : 'do not have', $label, $this->group_label( $condition['taxonomy'], $this->name_key( $condition['taxonomy'], $condition['slug'] ) ) );
		}
		return implode( ' and ', $words );
	}

	private function name_key( string $kind, string $slug ): string {
		foreach ( $this->sets->names( $kind ) as $name_key => $unused ) {
			if ( in_array( $slug, $this->sets->slugs_of( $kind, (string) $name_key ), true ) ) {
				return (string) $name_key;
			}
		}
		return $slug;
	}

	/**
	 * The conditions of a line, in the contract's shape (three at most).
	 *
	 * @return array<int,array{taxonomy:string,slug:string,has:bool}>
	 */
	private static function conditions( array $line ): array {
		$out = array();
		foreach ( (array) ( $line['conditions'] ?? array() ) as $condition ) {
			$condition = array_values( (array) $condition );
			if ( count( $condition ) >= 2 && '' !== (string) $condition[0] && '' !== (string) $condition[1] ) {
				$out[] = array(
					'taxonomy' => (string) $condition[0],
					'slug'     => (string) $condition[1],
					'has'      => ! isset( $condition[2] ) || (bool) $condition[2],
				);
			}
		}
		return array_slice( $out, 0, 3 );
	}

	/** @return array{terms:array<int,array{taxonomy:string,slug:string}>,match:string,entity_type:string} */
	private static function subject_source( string $entry_key ): array {
		return array(
			'terms'       => array(
				array(
					'taxonomy' => ProposalFactory::TAXONOMY,
					'slug'     => $entry_key,
				),
			),
			'match'       => 'any',
			'entity_type' => '',
		);
	}

	/**
	 * @param array<int,true> $about The memories the scan counts.
	 * @param array<int,true> $filed The memories filed under the approved subject.
	 * @return array{filed:int,not_filed:int,only_filed:int}
	 */
	private static function split( array $about, array $filed ): array {
		return array(
			'filed'      => count( $filed ),
			'not_filed'  => count( MemorySets::without( $about, $filed ) ),
			'only_filed' => count( MemorySets::without( $filed, $about ) ),
		);
	}

	private static function filed_sentence( int $filed, int $about ): string {
		$more = max( 0, $about - $filed );
		return sprintf(
			1 === $filed ? '%s public memory is filed under it today.%s' : '%s public memories are filed under it today.%s',
			number_format( $filed ),
			$more > 0 ? sprintf( 1 === $more ? ' %s more names it in the title or the Subject field and is not filed under it yet.' : ' %s more name it in the title or the Subject field and are not filed under it yet.', number_format( $more ) ) : ''
		);
	}

	/**
	 * @param array<int,mixed> $phrases
	 * @return string[] As the scan keeps them, without empty ones or doubles.
	 */
	private function normal( array $phrases ): array {
		$out = array();
		foreach ( $phrases as $phrase ) {
			$normal = $this->normalizer->phrase( (string) $phrase );
			if ( '' !== $normal ) {
				$out[ $normal ] = true;
			}
		}
		return array_map( 'strval', array_keys( $out ) );
	}
}
