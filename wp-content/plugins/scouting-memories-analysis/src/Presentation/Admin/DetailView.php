<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

use ScoutingMemories\Analysis\Domain\Recommendation\Decision;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One phrase, or one candidate collection, on the Archive Analysis page.
 *
 * One job: draw what the report classes PhraseDetail and CandidateDetail hand over.
 */
final class DetailView {

	/** @param array<string,mixed>|null $detail */
	public function phrase( ?array $detail, int $paged ): void {
		if ( ! $detail ) {
			Message::show( Message::WARNING, 'The newest scan did not keep that phrase.' );
			return;
		}
		echo '<p><a href="' . esc_url( ScreenUrl::to( array( 'report' => 'subjects' ) ) ) . '">&larr; All phrases (Subject frequency)</a></p>';
		echo '<h2>' . esc_html( sprintf( 'Phrase: %s', $detail['phrase'] ) ) . '</h2>';
		echo '<table class="widefat striped sma-table sma-narrow"><tbody>';
		self::row( 'Memories that hold it', number_format( $detail['memories'] ) . ' (' . number_format( $detail['public_memories'] ) . ' public)' );
		self::row( 'Memories that are about it (listed below)', number_format( $detail['listed_memories'] ) . ' (' . number_format( $detail['listed_public_memories'] ) . ' public)' );
		self::row( 'Memories that only mention it in passing in PDF text', number_format( $detail['passing_mentions'] ) . ' (' . number_format( $detail['public_passing_mentions'] ) . ' public)' );
		self::row( 'Memories that name it in the title', number_format( $detail['in_titles'] ) );
		self::row( 'Memories that name it in the Subject field', number_format( $detail['in_subject_field'] ) );
		self::row( 'Memories with it in PDF text', number_format( $detail['in_pdf_text'] ) );
		self::row( 'Times in all', number_format( $detail['times_in_all'] ) );
		self::row( 'Weight', number_format( $detail['weight'], 2 ) );
		self::row( 'Already known as', '' !== $detail['known_as'] ? $detail['known_as'] : 'Nothing yet: not an approved subject, not a name in the index, not an everyday word' );
		echo '</tbody></table>';

		if ( $detail['found_with'] ) {
			echo '<h3>Often typed in the same memories</h3><p>';
			$links = array();
			foreach ( $detail['found_with'] as $partner ) {
				$links[] = '<a href="' . esc_url(
					ScreenUrl::to(
						array(
							'view' => 'phrase',
							'id'   => $partner['term_id'],
						)
					)
				) . '">' . esc_html( $partner['term'] ) . '</a> (' . number_format( $partner['memories'] ) . ')';
			}
			echo wp_kses_post( implode( ', ', $links ) ) . '</p>';
		}

		echo '<h3>The memories that are about it</h3>';
		echo '<p class="description">A memory is listed when it names the phrase in its title, Subject field, excerpt or description, or repeats it at least three times in its PDF text. Titles and Subject fields come first.</p>';
		echo '<div class="sma-table-frame"><table class="widefat striped sma-table"><thead><tr><th scope="col">Memory</th><th scope="col">Number</th><th scope="col">The public may see it</th><th scope="col">Times</th><th scope="col">Where</th></tr></thead><tbody>';
		foreach ( $detail['memory_rows'] as $row ) {
			echo '<tr><td>' . self::link( $row['title'], $row['url'] ) . '</td><td>' . (int) $row['post_id'] . '</td><td>' . ( $row['is_public'] ? 'Yes' : 'No' ) . '</td><td>' . (int) $row['times'] . '</td><td>' . esc_html( $row['where'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- link() escapes.
		}
		echo '</tbody></table></div>';
		ReportView::pages(
			(int) $detail['listed_memories'],
			$paged,
			ArchiveAnalysisScreen::PER_PAGE,
			array(
				'view' => 'phrase',
				'id'   => (int) $detail['term_id'],
			)
		);
	}

	/** @param array<string,mixed>|null $detail */
	public function candidate( ?array $detail ): void {
		if ( ! $detail ) {
			Message::show( Message::WARNING, 'The newest scan has no such candidate.' );
			return;
		}
		$details = (array) $detail['details'];
		$signals = (array) $detail['signals'];

		echo '<p><a href="' . esc_url( ScreenUrl::to( array( 'report' => 'candidates' ) ) ) . '">&larr; All candidate collections</a></p>';
		echo '<h2>' . esc_html( sprintf( 'Candidate collection: %s', $detail['title'] ) ) . '</h2>';
		echo '<p class="sma-intro">' . esc_html( sprintf( 'Score %d out of 100. Where it would belong: %s.', $detail['score'], $detail['placement_label'] ) ) . ' This is a suggestion for a historian to read. Nothing has been created.</p>';

		echo '<h3>How the score was worked out</h3>';
		echo '<table class="widefat striped sma-table sma-narrow"><thead><tr><th scope="col">Points</th><th scope="col">Why</th></tr></thead><tbody>';
		foreach ( (array) $detail['score_parts'] as $part ) {
			echo '<tr><td>' . esc_html( sprintf( '%+d', (int) $part['points'] ) ) . '</td><td>' . esc_html( (string) $part['why'] ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . (int) $detail['score'] . '</th><th scope="row">The score (never under 0 or over 100)</th></tr>';
		echo '</tbody></table>';

		echo '<h3>Its memories</h3>';
		echo '<table class="widefat striped sma-table sma-narrow"><tbody>';
		self::row( 'Public memories that hold it', number_format( (int) ( $signals['public_documents'] ?? 0 ) ) );
		self::row( 'Name it in the title or the Subject field', number_format( (int) ( $signals['primary_documents'] ?? 0 ) ) );
		self::row( 'Repeat it in the description, excerpt or PDF text', number_format( (int) ( $signals['secondary_documents'] ?? 0 ) ) );
		self::row( 'Only mention it in passing in PDF text', number_format( (int) ( $details['passing_mentions'] ?? 0 ) ) );
		self::row( 'Typed by a person as a Subject field value', ! empty( $details['is_subject_value'] ) ? 'Yes' : 'No' );
		self::row( 'Already in the lodge, camp and council index', ! empty( $signals['registry_available'] ) ? 'Yes: ' . (string) ( $details['index_match']['name'] ?? '' ) : 'No' );
		echo '</tbody></table>';
		if ( $detail['term_id'] > 0 ) {
			echo '<p><a class="button" href="' . esc_url(
				ScreenUrl::to(
					array(
						'view' => 'phrase',
						'id'   => (int) $detail['term_id'],
					)
				)
			) . '">' . esc_html( sprintf( 'See every memory of the phrase "%s"', (string) $detail['phrase'] ) ) . '</a></p>';
		}

		echo '<h3>The phrases behind it</h3>';
		echo '<table class="widefat striped sma-table sma-narrow"><thead><tr><th scope="col">Phrase</th><th scope="col">Memories that hold it</th><th scope="col">Weight</th></tr></thead><tbody>';
		foreach ( (array) $detail['phrases'] as $phrase ) {
			echo '<tr><td>' . esc_html( (string) $phrase['term'] ) . '</td><td>' . number_format( (int) $phrase['document_frequency'] ) . '</td><td>' . esc_html( number_format( (float) $phrase['tfidf'], 2 ) ) . '</td></tr>';
		}
		echo '</tbody></table>';

		self::words( 'It would go inside', array_filter( array( (string) ( $details['parent_phrase'] ?? '' ) ) ) );
		self::words( 'Most memories that name it also name', array_filter( array( (string) ( $details['related_to'] ?? '' ) ) ) );
		self::words( 'Narrower subjects inside it', (array) ( $details['narrower'] ?? array() ) );
		self::words( 'Other spellings counted with it', (array) ( $details['other_spellings'] ?? array() ) );
		self::words( 'Shorter phrases that are only pieces of it', (array) ( $details['pieces'] ?? array() ) );
		self::words( 'Often typed in the same memories', (array) ( $details['found_with'] ?? array() ) );

		if ( ! empty( $detail['overlap_terms'] ) ) {
			echo '<h3>Existing terms that hold some of the same memories</h3>';
			echo '<table class="widefat striped sma-table sma-narrow"><thead><tr><th scope="col">Filed by</th><th scope="col">Term</th><th scope="col">Memories they share</th><th scope="col">Memories under the term</th></tr></thead><tbody>';
			foreach ( (array) $detail['overlap_terms'] as $term ) {
				echo '<tr><td>' . esc_html( (string) $term['taxonomy'] ) . '</td><td>' . esc_html( (string) $term['name'] ) . '</td><td>' . number_format( (int) $term['shared'] ) . '</td><td>' . number_format( (int) $term['memories'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h3>A sample of its memories</h3><ol class="sma-sample">';
		foreach ( (array) $detail['sample'] as $memory ) {
			echo '<li>' . self::link( (string) $memory['title'], (string) $memory['url'] ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- link() escapes.
		}
		echo '</ol>';

		echo '<h3>What is stored for it</h3>';
		echo '<p class="description">These are the recommendations this scan stored for the candidate, in the form the other Scouting Memories plugins read. A historian approves or rejects them on the page <a href="' . esc_url( admin_url( 'admin.php?page=' . LaboratoryScreen::PAGE ) ) . '">Card Discovery Laboratory</a>; nothing is decided here. Click a line to see all of it.</p>';
		foreach ( (array) $detail['recommendations'] as $recommendation ) {
			echo '<details class="sma-stored"><summary>' . esc_html( sprintf( '%s: %s (recommendation %d)', Decision::kinds()[ (string) $recommendation['type'] ] ?? (string) $recommendation['type'], Decision::labels()[ (string) $recommendation['status'] ] ?? (string) $recommendation['status'], $recommendation['recommendation_id'] ) ) . '</summary>';
			echo '<pre>' . esc_html( (string) wp_json_encode( $recommendation, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
		}
	}

	/** @param string[] $words */
	private static function words( string $heading, array $words ): void {
		if ( $words ) {
			echo '<p><strong>' . esc_html( $heading ) . ':</strong> ' . esc_html( implode( ', ', array_map( 'strval', $words ) ) ) . '</p>';
		}
	}

	private static function row( string $label, string $value ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}

	private static function link( string $text, string $url ): string {
		return '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text );
	}
}
