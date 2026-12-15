<?php
namespace ScoutingMemories\Taxonomy\Presentation\Forms;

use ScoutingMemories\Taxonomy\Application\Forms\FormSuggestions;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\MemoryFormAdapter;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Rest\RestRoutes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Suggested subjects" box in the form that adds a memory.
 *
 * One job: draw the box, empty and hidden, where Scouting Forms offers room for one, and
 * load the small script that fills it while the person types. The box is drawn only in a
 * form that adds a new memory, and only while at least one approved subject has a validated
 * rule. Until the script has a suggestion to show, the box stays hidden, so a form whose
 * suggestions fail or come late looks and works exactly as it does without this plugin.
 *
 * Every class name here is one the theme's stylesheet already holds (the form's own fields
 * use them); tests/integration/forms.php checks each one against the stylesheet.
 */
final class SuggestionsBox {

	public const SCRIPT = 'smt-form-suggestions';

	/** The class names of the box's parts. The script gets the ones it needs for the rows it adds. */
	public const CLASSES = array(
		'box'   => 'col-span-12 mb-4',
		'title' => 'mt-6 mb-3 border-b border-line pb-1 font-slab text-xl leading-tight font-medium',
		'help'  => 'mt-1 mb-3 text-sm text-grey',
		'list'  => 'grid gap-y-2',
		'row'   => 'flex items-baseline gap-2',
		'check' => 'size-4 shrink-0 translate-y-0.5 accent-blue focus-visible:ring-4 focus-visible:ring-blue/25 focus-visible:outline-0',
		'why'   => 'ml-1 text-sm text-grey',
	);

	public function __construct(
		private FormSuggestions $suggestions,
		private MemoryFormAdapter $forms
	) {}

	public function register(): void {
		add_filter( MemoryFormAdapter::BOX_FILTER, array( $this, 'add_box' ), 10, 4 );
	}

	/**
	 * @param mixed $html   What other plugins have added so far.
	 * @param mixed $form   The form (Scouting Forms' own record).
	 * @param mixed $fields Its fields. Not used: the form's settings say which field is which.
	 * @param mixed $state  What is being shown: entry_id is set when an entry is being edited.
	 */
	public function add_box( $html, $form = array(), $fields = array(), $state = array() ): string {
		$html = is_string( $html ) ? $html : '';
		try {
			return $html . $this->box( is_array( $form ) ? $form : array(), is_array( $state ) ? $state : array() );
		} catch ( \Throwable $problem ) {
			// The form matters more than the box: whatever goes wrong here, the form is drawn without it.
			return $html;
		}
	}

	/**
	 * @param array<string,mixed> $form
	 * @param array<string,mixed> $state
	 */
	private function box( array $form, array $state ): string {
		$form_id = (int) ( $form['id'] ?? 0 );
		$fields  = $this->forms->fields_of( $form_id );
		if ( ! $fields || ! empty( $state['entry_id'] ) || ! $this->suggestions->has_subjects() ) {
			return '';
		}

		// When the form is shown again after a mistake, the ticks the person sent are put back.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only used to tick boxes again; the choices are checked when the form is sent.
		$sent   = $this->forms->sent_memory_form() === $form_id && isset( $_POST[ FormSuggestions::SENT_SUBJECTS ] ) ? (array) wp_unslash( $_POST[ FormSuggestions::SENT_SUBJECTS ] ) : null;
		$code   = wp_create_nonce( FormSuggestions::CODE_ACTION );
		$config = array(
			'endpoint' => esc_url_raw( rest_url( RestRoutes::SPACE . '/form-suggestions' ) ),
			'code'     => $code,
			'rest'     => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'name'     => FormSuggestions::SENT_SUBJECTS . '[]',
			'fields'   => $fields,
			'shown'    => null !== $sent,
			'chosen'   => array_values( array_filter( array_map( 'sanitize_key', array_filter( (array) $sent, 'is_scalar' ) ) ) ),
			'classes'  => array(
				'row'   => self::CLASSES['row'],
				'check' => self::CLASSES['check'],
				'why'   => self::CLASSES['why'],
			),
			'words'    => array(
				'title'   => __( 'in the title', 'scouting-memories-taxonomy' ),
				'content' => __( 'in the text', 'scouting-memories-taxonomy' ),
				'excerpt' => __( 'in the summary', 'scouting-memories-taxonomy' ),
				'subject' => __( 'in the Subject field', 'scouting-memories-taxonomy' ),
				'found'   => __( 'found', 'scouting-memories-taxonomy' ),
			),
		);

		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/js/form-suggestions.js', SMT_FILE ), array(), SMT_VERSION . '-' . (string) @filemtime( SMT_DIR . 'assets/js/form-suggestions.js' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$title_id = 'smt-suggestions-title-' . $form_id;
		return sprintf(
			'<div data-smt-suggestions hidden class="%1$s" data-smt-config="%2$s">'
			. '<input type="hidden" name="%3$s" value="%4$s" />'
			. '<h3 id="%5$s" class="%6$s">%7$s</h3>'
			. '<p class="%8$s">%9$s</p>'
			. '<div data-smt-list role="group" aria-labelledby="%5$s" aria-live="polite" class="%10$s"></div>'
			. '</div>',
			esc_attr( self::CLASSES['box'] ),
			esc_attr( (string) wp_json_encode( $config ) ),
			esc_attr( FormSuggestions::SENT_CODE ),
			esc_attr( $code ),
			esc_attr( $title_id ),
			esc_attr( self::CLASSES['title'] ),
			esc_html__( 'Suggested subjects', 'scouting-memories-taxonomy' ),
			esc_attr( self::CLASSES['help'] ),
			esc_html__( 'From what you have written so far, this memory may belong under these subjects. Leave the tick on each one that fits, and take the tick off any that does not. You do not have to choose any.', 'scouting-memories-taxonomy' ),
			esc_attr( self::CLASSES['list'] )
		);
	}
}
