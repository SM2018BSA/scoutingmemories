<?php
namespace ScoutingMemories\Analysis\Domain\Hierarchy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The scan's number of a line and the number visitors see in its collection, in words.
 *
 * One job: say which number is which and, when they differ, why. The scan counts what is
 * about a subject; a collection lists what is filed. Both are right, and a person who sees
 * two numbers without a word of explanation would think one of them wrong.
 */
final class TwoNumbers {

	// What the collection lists, which decides why the two may differ.
	public const SUBJECT = 'subject'; // The memories filed under one approved subject.
	public const SERIES  = 'series';  // The memories filed under the subjects of a series.
	public const NAMES   = 'names';   // The memories of the names on record.
	public const TERMS   = 'terms';   // The memories that carry terms.
	public const LEADS   = 'leads';   // The collections under it; no memories of its own.

	/** "1 public memory", "39 public memories", "no public memory". */
	public static function memories( int $count ): string {
		return 0 === $count ? 'no public memory' : ( 1 === $count ? '1 public memory' : number_format( $count ) . ' public memories' );
	}

	/**
	 * The short form for a row of the tree.
	 *
	 * @param int|null $visitors Null when the number visitors see is not known here.
	 */
	public static function in_short( int $scan, ?int $visitors ): string {
		if ( null === $visitors ) {
			return sprintf( 'The scan found %s; the number visitors see is on its card', self::plain( $scan ) );
		}
		return $scan === $visitors
			? sprintf( 'The scan found %s; visitors see the same number', self::plain( $scan ) )
			: sprintf( 'The scan found %s; visitors see %s', self::plain( $scan ), 0 === $visitors ? 'none' : number_format( $visitors ) );
	}

	/**
	 * The whole explanation.
	 *
	 * @param string                                               $lists    One of the constants above.
	 * @param int|null                                             $visitors Null when the number visitors see is not known here.
	 * @param array{filed:int,not_filed:int,only_filed:int}|null $split    How the scan's memories and the filed ones went together when the scan ran.
	 * @param string                                               $label    "council", "camp" or "lodge", for a list of names.
	 */
	public static function in_words( string $lists, int $scan, ?int $visitors, ?array $split = null, string $label = '' ): string {
		$found = self::memories( $scan );
		if ( self::LEADS === $lists ) {
			return sprintf( 'The newest scan found %s under it. Its card on the website shows visitors a number too: the memories of the published collections under it, each counted once. Scouting Memories Discovery does not pass that number on to this screen. It can differ from the number of the scan.', $found );
		}
		if ( null === $visitors ) {
			return sprintf( 'The newest scan found %s about it. How many its collection shows visitors is not known now: Scouting Memories Discovery does not say.', $found );
		}
		if ( $scan === $visitors ) {
			return sprintf( 'The newest scan found %1$s about it. Its collection shows visitors the same number now: %2$s.', $found, number_format( $visitors ) );
		}
		return sprintf( 'The newest scan found %1$s about it. Its collection shows visitors %2$s now. ', $found, 0 === $visitors ? 'none' : number_format( $visitors ) )
			. self::why( $lists, $scan, $visitors, $split, $label );
	}

	private static function why( string $lists, int $scan, int $visitors, ?array $split, string $label ): string {
		if ( self::SUBJECT === $lists || self::SERIES === $lists ) {
			$why = self::SERIES === $lists
				? 'The collection lists the memories that are filed under the subjects of the series; the scan counts the memories that name one of them in the title or the Subject field as well.'
				: 'The collection lists the memories that are filed under its subject; the scan counts the memories that name the subject in the title or the Subject field.';
			if ( ! $split || $split['filed'] !== $visitors ) {
				return $why . ' Memories were filed or taken out since that scan.';
			}
			if ( $split['not_filed'] > 0 ) {
				$why .= sprintf( 1 === $split['not_filed'] ? ' %s memory the scan found is not filed under it.' : ' %s memories the scan found are not filed under it.', number_format( $split['not_filed'] ) );
			}
			if ( $split['only_filed'] > 0 ) {
				$why .= sprintf( 1 === $split['only_filed'] ? ' %s memory that is filed under it does not name it there.' : ' %s memories that are filed under it do not name it there.', number_format( $split['only_filed'] ) );
			}
			return $why;
		}
		if ( self::NAMES === $lists ) {
			return sprintf( 'The collection counts the memories of the %1$ss it can place by their record in the index of names; the scan counts every memory that carries a %1$s.', $label );
		}
		if ( self::TERMS === $lists && $visitors > $scan ) {
			return 'The scan leaves out a memory whose council, camp or lodge says only "none"; the collection counts it.';
		}
		return 'Memories were added, changed or taken away since that scan.';
	}

	private static function plain( int $count ): string {
		return 0 === $count ? 'none' : ( 1 === $count ? '1 memory' : number_format( $count ) . ' memories' );
	}
}
