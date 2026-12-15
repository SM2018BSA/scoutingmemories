<?php
namespace ScoutingMemories\Analysis\Application\Hierarchy;

use ScoutingMemories\Analysis\Application\Recommendation\RecommendationSender;
use ScoutingMemories\Analysis\Domain\Contract\Answer;
use ScoutingMemories\Analysis\Domain\Contract\ContractVersion;
use ScoutingMemories\Analysis\Domain\Hierarchy\DraftOrder;
use ScoutingMemories\Analysis\Domain\Recommendation\CollectionState;
use ScoutingMemories\Analysis\Domain\Recommendation\Decision;
use ScoutingMemories\Analysis\Domain\Recommendation\LeftOutTerms;
use ScoutingMemories\Analysis\Infrastructure\Integration\ContractApi;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryCollections;
use ScoutingMemories\Analysis\Infrastructure\WordPress\HierarchyStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Create the draft collections".
 *
 * One job: hand every approved line of the recommended hierarchy to the Discovery plugin
 * as a DRAFT collection, a parent before the collections under it, each child with the
 * number of its parent's collection. A line whose collection exists today (published
 * under the same name, or made before and not removed since) is not made again; the lines under it go inside
 * the one that exists. Nothing is published: a person reads each draft and publishes it.
 *
 * This plugin writes only to its own tables here. The Discovery plugin makes the drafts
 * through its own API and checks the person's rights itself.
 */
final class DraftTree {

	/** The shared contract that carries a parent, a way of showing and groupings (5.6, 5.8). */
	public const NEEDS_CONTRACT = '1.3.0';

	public function __construct(
		private RunRepository $runs,
		private HierarchyStore $store,
		private RecommendationSender $sender,
		private ContractApi $discovery,
		private DiscoveryCollections $collections
	) {}

	/**
	 * Why no draft can be made right now; null when they can.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>}|null
	 */
	public function why_unavailable(): ?array {
		$unavailable = $this->discovery->why_unavailable( 'create_draft_collection' );
		if ( $unavailable ) {
			return $unavailable;
		}
		if ( ! ContractVersion::fits( $this->discovery->reported_version(), self::NEEDS_CONTRACT ) ) {
			return Answer::refusal(
				'version_mismatch',
				sprintf(
					'%s follows shared contract %s. A collection inside another, with its way of being shown, needs %s. Nothing was made. The approvals are kept: press "Create the draft collections" again once that plugin is updated.',
					$this->discovery->name(),
					$this->discovery->reported_version(),
					self::NEEDS_CONTRACT
				)
			);
		}
		return null;
	}

	/**
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,made?:array<int,array<string,mixed>>,there?:array<int,array<string,mixed>>,waiting?:array<int,array<string,mixed>>,refused?:array<int,array<string,mixed>>,message?:string}
	 */
	public function create(): array {
		$run = $this->runs->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run ) {
			return Answer::refusal( 'conflict', 'No scan has finished yet. Run a scan first.' );
		}
		$unavailable = $this->why_unavailable();
		if ( $unavailable ) {
			return $unavailable;
		}
		$lines = $this->store->lines( (int) $run['id'] );
		unset( $lines[ HierarchyBuilder::ACCOUNT ] );

		$collections = array(); // Line key => the number of its collection.
		$ordered     = array();
		foreach ( $lines as $key => $line ) {
			$collections[ $key ] = $this->collection_of( $line );
			$ordered[]           = array(
				'key'           => (string) $key,
				'parent_key'    => (string) ( $line['details']['parent_key'] ?? '' ),
				'approved'      => Decision::APPROVED === $line['status'],
				'collection_id' => $collections[ $key ],
				'shown'         => DraftOrder::shown_by_series( (string) ( $line['details']['examine'] ?? '' ), (int) ( $collections[ (string) ( $line['details']['parent_key'] ?? '' ) ] ?? 0 ) ),
			);
		}
		if ( ! array_filter( $ordered, static fn( array $one ): bool => $one['approved'] && 0 === $one['collection_id'] && ! $one['shown'] ) ) {
			return Answer::refusal( 'conflict', 'No approved line is waiting for a draft collection. Press "Approve" on the lines you want first.' );
		}

		$made    = array();
		$there   = array();
		$waiting = array();
		$refused = array();
		$shown   = array();
		$failed  = array(); // Line key => true: its draft was refused, so the lines under it wait.
		foreach ( DraftOrder::plan( $ordered ) as $step ) {
			$key    = $step['key'];
			$line   = $lines[ $key ];
			$parent = $step['parent_key'];
			$named  = array(
				'key'   => $key,
				'title' => (string) $line['title'],
			);
			if ( DraftOrder::THERE === $step['step'] ) {
				if ( Decision::APPROVED === $line['status'] ) {
					$there[] = $named + array( 'collection_id' => $collections[ $key ] );
				}
				continue;
			}
			if ( DraftOrder::SHOWN === $step['step'] ) {
				$shown[] = $named + array( 'parent_title' => (string) ( $lines[ $parent ]['title'] ?? '' ) );
				continue;
			}
			if ( DraftOrder::WAITS === $step['step'] || ( DraftOrder::MAKE === $step['step'] && '' !== $parent && isset( $failed[ $parent ] ) ) ) {
				$failed[ $key ] = true;
				$waiting[]      = $named + array( 'parent_title' => (string) ( $lines[ $parent ]['title'] ?? '' ) );
				continue;
			}
			if ( DraftOrder::MAKE !== $step['step'] ) {
				continue;
			}
			$line['proposal']['parent_collection_id'] = '' !== $parent ? (int) ( $collections[ $parent ] ?? 0 ) : 0;
			$answer                                   = $this->sender->send( $line );
			if ( ! $answer['ok'] ) {
				$failed[ $key ] = true;
				$refused[]      = $named + array( 'message' => str_replace( RecommendationSender::SOMEONE_ELSE, 'It stays approved here. An administrator makes the draft collections on this tab.', (string) ( $answer['errors'][0]['message'] ?? '' ) ) );
				continue;
			}
			$collections[ $key ] = (int) substr( (string) ( $answer['reference'] ?? '' ), 11 );
			$made[]              = $named + array(
				'collection_id' => $collections[ $key ],
				'parent_id'     => (int) $line['proposal']['parent_collection_id'],
				'edit_url'      => (string) ( $answer['edit_url'] ?? '' ),
				'already_there' => ! empty( $answer['already_there'] ),
				'left_out'      => LeftOutTerms::in_words( (array) ( $answer['skipped_terms'] ?? array() ) ),
			);
		}

		$this->collections->forget();
		return array(
			'ok'      => (bool) $made || ! $refused,
			'errors'  => $made || ! $refused ? array() : array(
				array(
					'code'    => 'invalid',
					'message' => sprintf( 'No draft collection was made. "%s": %s', $refused[0]['title'], $refused[0]['message'] ),
				),
			),
			'made'    => $made,
			'there'   => $there,
			'waiting' => $waiting,
			'refused' => $refused,
			'shown'   => $shown,
			'message' => self::in_words( $made, $there, $waiting, $refused, $shown ),
		);
	}

	/**
	 * The collection a line has today: published under its name, or made before. 0 for none,
	 * and for one that was removed since (Discovery is asked now).
	 */
	private function collection_of( array $line ): int {
		$sent = (string) $line['sent_ref'];
		$id   = str_starts_with( $sent, 'collection:' ) ? (int) substr( $sent, 11 ) : (int) ( $line['details']['exists_as']['collection_id'] ?? 0 );
		return $id > 0 && CollectionState::GONE !== $this->collections->state_of( $id ) ? $id : 0;
	}

	/**
	 * @param array<int,array<string,mixed>> $made
	 * @param array<int,array<string,mixed>> $there
	 * @param array<int,array<string,mixed>> $waiting
	 * @param array<int,array<string,mixed>> $refused
	 */
	private static function in_words( array $made, array $there, array $waiting, array $refused, array $shown = array() ): string {
		$parts = array();
		if ( $made ) {
			$parts[] = sprintf(
				'%s made, parents first: %s. Nothing is published. Read each draft before you publish it: open Scouting Memories Discovery, Collections.',
				1 === count( $made ) ? '1 draft collection was' : number_format( count( $made ) ) . ' draft collections were',
				self::titles( $made )
			);
		}
		if ( $there ) {
			$parts[] = sprintf( 'Not made again, because a collection with that name exists: %s.', self::titles( $there ) );
		}
		if ( $waiting ) {
			$parts[] = sprintf(
				'Waiting, because the line above has no collection yet: %s. Approve the line above (%s) and press the button again.',
				self::titles( $waiting ),
				implode( ', ', array_unique( array_map( static fn( array $one ): string => '"' . $one['parent_title'] . '"', $waiting ) ) )
			);
		}
		if ( $shown ) {
			$parts[] = sprintf( 'Not made, because the collection "%s" exists and shows each of them as an edition already: %s.', $shown[0]['parent_title'], self::titles( $shown ) );
		}
		foreach ( $refused as $one ) {
			$parts[] = sprintf( 'Not made: "%s". %s', $one['title'], $one['message'] );
		}
		return implode( ' ', $parts );
	}

	/** @param array<int,array<string,mixed>> $lines */
	private static function titles( array $lines ): string {
		return implode( ', ', array_map( static fn( array $one ): string => '"' . $one['title'] . '"', $lines ) );
	}
}
