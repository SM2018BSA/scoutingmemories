<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

use ScoutingMemories\Analysis\Application\Report\Report;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One report on the Archive Analysis page.
 *
 * One job: draw a report's page of rows as a table, with its drop-down list, search box,
 * page links and the link that saves the whole report as a CSV file.
 */
final class ReportView {

	/**
	 * @param array<string,mixed>                              $run  The newest finished scan.
	 * @param array{show:string,search:string,paged:int}       $args
	 */
	public function render( Report $report, array $run, array $args ): void {
		$per_page = ArchiveAnalysisScreen::PER_PAGE;
		$read     = static fn( int $paged ): array => $report->page(
			$run,
			array(
				'show'   => $args['show'],
				'search' => $args['search'],
				'limit'  => $per_page,
				'offset' => ( $paged - 1 ) * $per_page,
			)
		);
		$page     = $read( $args['paged'] );
		if ( ! $page['rows'] && $page['total'] > 0 && $args['paged'] > 1 ) {
			// A page number past the end shows the last page.
			$args['paged'] = (int) ceil( $page['total'] / $per_page );
			$page          = $read( $args['paged'] );
		}
		$here     = array(
			'report' => $report->key(),
			'show'   => $args['show'],
			's'      => $args['search'],
		);

		echo '<h2>' . esc_html( $report->title() ) . '</h2>';
		echo '<p class="sma-intro">' . esc_html( $report->intro() ) . '</p>';
		echo '<p class="description">' . esc_html( self::scan_line( $run ) ) . '</p>';

		foreach ( $page['summary'] ?? array() as $line ) {
			echo '<p class="sma-summary">' . esc_html( $line ) . '</p>';
		}

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="sma-filters">';
		echo '<input type="hidden" name="page" value="' . esc_attr( ArchiveAnalysisScreen::PAGE ) . '">';
		echo '<input type="hidden" name="report" value="' . esc_attr( $report->key() ) . '">';
		$choices = $report->choices();
		if ( $choices ) {
			echo '<label for="sma-show" class="screen-reader-text">Show</label><select id="sma-show" name="show">';
			foreach ( $choices as $value => $label ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( $args['show'], (string) $value, false ), esc_html( $label ) );
			}
			echo '</select> ';
		}
		if ( $report->has_search() ) {
			echo '<label for="sma-search" class="screen-reader-text">Search this report</label>';
			echo '<input type="search" id="sma-search" name="s" value="' . esc_attr( $args['search'] ) . '" placeholder="Search this report"> ';
		}
		if ( $choices || $report->has_search() ) {
			echo '<button type="submit" class="button">Show</button> ';
		}
		$csv = wp_nonce_url(
			add_query_arg(
				array(
					'action' => CsvExport::ACTION,
					'report' => $report->key(),
					'show'   => $args['show'],
					's'      => $args['search'],
				),
				admin_url( 'admin-post.php' )
			),
			CsvExport::ACTION
		);
		echo '<a class="button" href="' . esc_url( $csv ) . '">Save as CSV</a>';
		echo '</form>';

		$columns = $report->columns();
		echo '<p class="sma-count">' . esc_html( sprintf( '%s rows', number_format( $page['total'] ) ) ) . '</p>';
		echo '<div class="sma-table-frame"><table class="widefat striped sma-table"><thead><tr>';
		foreach ( $columns as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $page['rows'] ) {
			echo '<tr><td colspan="' . count( $columns ) . '">Nothing to show.</td></tr>';
		}
		foreach ( $page['rows'] as $row ) {
			echo '<tr>';
			foreach ( array_keys( $columns ) as $key ) {
				$cell = $row[ $key ] ?? '';
				$text = ScreenUrl::text_of_cell( $cell );
				$url  = ScreenUrl::of_cell( $cell );
				// A code name such as camp_russell_385 may break after an underscore, so a wide table fits a narrow screen.
				$words = str_replace( '_', '_<wbr>', esc_html( $text ) );
				echo '<td>';
				echo '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $words . '</a>' : $words; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above; only <wbr> is added.
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';

		self::pages( $page['total'], $args['paged'], $per_page, $here );
	}

	/**
	 * First, Previous, "Page [2] of 7" with Go, Next and Last.
	 *
	 * @param array<string,string|int> $here The address of this view, without the page number.
	 */
	public static function pages( int $total, int $paged, int $per_page, array $here ): void {
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		if ( $pages < 2 ) {
			return;
		}
		$paged = max( 1, min( $pages, $paged ) );
		$link  = static function ( string $label, int $to, bool $offered ) use ( $here ): void {
			if ( $offered ) {
				echo '<a class="button" href="' . esc_url( ScreenUrl::to( array_merge( $here, array( 'paged' => $to ) ) ) ) . '">' . esc_html( $label ) . '</a> ';
			} else {
				echo '<span class="button disabled" aria-disabled="true">' . esc_html( $label ) . '</span> ';
			}
		};

		echo '<nav class="sma-pages" aria-label="Pages of this list">';
		$link( 'First', 1, $paged > 1 );
		$link( 'Previous', $paged - 1, $paged > 1 );
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="sma-page-box">';
		echo '<input type="hidden" name="page" value="' . esc_attr( ArchiveAnalysisScreen::PAGE ) . '">';
		foreach ( $here as $name => $value ) {
			if ( '' !== (string) $value && 0 !== $value ) {
				echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
			}
		}
		printf(
			'<label>Page <input type="number" name="paged" min="1" max="%1$d" value="%2$d" class="small-text"></label> of %3$s <button type="submit" class="button">Go</button> ',
			(int) $pages,
			(int) $paged,
			esc_html( number_format( $pages ) )
		);
		echo '</form>';
		$link( 'Next', $paged + 1, $paged < $pages );
		$link( 'Last', $pages, $paged < $pages );
		echo '</nav>';
	}

	/** @param array<string,mixed> $run */
	public static function scan_line( array $run ): string {
		return sprintf(
			'From scan %1$d, finished %2$s: %3$s memories read, %4$s of them public.',
			(int) $run['id'],
			get_date_from_gmt( (string) $run['finished_at'], 'j F Y, H:i' ),
			number_format( (int) $run['documents'] ),
			number_format( (int) $run['public_documents'] )
		);
	}
}
