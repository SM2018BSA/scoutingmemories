<?php
namespace ScoutingMemories\Discovery;

use ScoutingMemories\Discovery\Application\Api\DirectoryFacts;
use ScoutingMemories\Discovery\Application\Api\DiscoveryApi;
use ScoutingMemories\Discovery\Application\Api\DraftCollectionCreator;
use ScoutingMemories\Discovery\Application\Api\SourceReader;
use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Collection\CollectionMembers;
use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Application\Collection\CountService;
use ScoutingMemories\Discovery\Application\Collection\TreeArranger;
use ScoutingMemories\Discovery\Application\HistoricalEntity\CouncilPartsService;
use ScoutingMemories\Discovery\Application\Directory\AlphabeticalDirectoryPage;
use ScoutingMemories\Discovery\Application\Directory\GroupedDirectoryPage;
use ScoutingMemories\Discovery\Application\Directory\GroupingCatalogue;
use ScoutingMemories\Discovery\Application\Directory\IndexDirectoryService;
use ScoutingMemories\Discovery\Application\Directory\MemberCounts;
use ScoutingMemories\Discovery\Application\Directory\NameListWriter;
use ScoutingMemories\Discovery\Application\Navigation\PageChooser;
use ScoutingMemories\Discovery\Application\Navigation\PageExtras;
use ScoutingMemories\Discovery\Application\Navigation\Pages\CategoryListPage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\ContentListingPage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\EventSeriesPage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\HistoricalEntityPage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\MixedCollectionPage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\NamePage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\NavigationGridPage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\PageParts;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Application\Navigation\LandingPageService;
use ScoutingMemories\Discovery\Application\Subject\TermListService;
use ScoutingMemories\Discovery\Infrastructure\ACF\CollectionFieldGroups;
use ScoutingMemories\Discovery\Infrastructure\ACF\CollectionFieldRules;
use ScoutingMemories\Discovery\Infrastructure\ACF\ConditionPicker;
use ScoutingMemories\Discovery\Infrastructure\Integration\ContractHooks;
use ScoutingMemories\Discovery\Infrastructure\Integration\DependencyManager;
use ScoutingMemories\Discovery\Infrastructure\Integration\ScoutingFormsEntityAdapter;
use ScoutingMemories\Discovery\Infrastructure\Integration\TaxonomyVocabularyAdapter;
use ScoutingMemories\Discovery\Infrastructure\WordPress\ArchivalCategoryRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionCapabilities;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionMeta;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionTreeStore;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CountInvalidation;
use ScoutingMemories\Discovery\Infrastructure\WordPress\RewriteRegistration;
use ScoutingMemories\Discovery\Infrastructure\WordPress\TaxonomyRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\TransientCountStore;
use ScoutingMemories\Discovery\Infrastructure\WordPress\WordPressQueryAdapter;
use ScoutingMemories\Discovery\Infrastructure\WordPress\WordPressSubjectTermProvider;
use ScoutingMemories\Discovery\Presentation\Admin\CollectionEditScreen;
use ScoutingMemories\Discovery\Presentation\Admin\IndexScreen;
use ScoutingMemories\Discovery\Presentation\Admin\MissingAcfNotice;
use ScoutingMemories\Discovery\Presentation\Admin\PreviewScreen;
use ScoutingMemories\Discovery\Presentation\Admin\SharedMenu;
use ScoutingMemories\Discovery\Presentation\Admin\SharedSections;
use ScoutingMemories\Discovery\Presentation\Admin\TreeScreen;
use ScoutingMemories\Discovery\Presentation\Frontend\CardPreviewController;
use ScoutingMemories\Discovery\Presentation\Frontend\CollectionController;
use ScoutingMemories\Discovery\Presentation\Frontend\ShortcodeRegistration;
use ScoutingMemories\Discovery\Presentation\Frontend\TemplateLoader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Puts the plugin's parts together.
 *
 * One job: make each part once, hand it the parts it needs, and connect it to WordPress.
 * The plugin adds to the site and changes nothing that is already there. What it saves:
 *
 *   - the collections an administrator makes (posts of its own type, with their settings),
 *     and, when another Scouting Memories plugin asks through the API, a DRAFT collection;
 *   - one small setting that remembers which version of its address rules WordPress has;
 *   - short-lived notes of counts (transients named smd_count_...), dropped when they change.
 *
 * It writes to no memory, term, term link, index record, role or other plugin's data.
 */
final class Plugin {

	private static ?self $instance = null;

	public readonly TemplateLoader $templates;
	public readonly CollectionController $controller;
	public readonly CardFactory $cards;
	public readonly WordPressQueryAdapter $wordpress;
	public readonly CollectionUrls $urls;
	public readonly MemberCounts $members;
	public readonly IndexDirectoryService $directories;
	public readonly GroupingCatalogue $groupings;

	private function __construct() {
		$taxonomies  = new TaxonomyRepository();
		$entities    = new ScoutingFormsEntityAdapter();
		$meta        = new CollectionMeta( $taxonomies, $entities );
		$collections = new CollectionRepository( $meta );
		$categories  = new ArchivalCategoryRepository();
		$queries     = new CollectionQueryService();
		$subjects    = new WordPressSubjectTermProvider( $taxonomies );
		$needs       = new DependencyManager( $entities, $categories );

		$this->urls      = new CollectionUrls();
		$this->wordpress = new WordPressQueryAdapter();
		$this->templates = new TemplateLoader();

		// Remembered counts, and what forgets them (shared contract, section 12).
		$store        = new TransientCountStore();
		$invalidation = new CountInvalidation( $store, $collections );
		$counts       = new CountService( $store, $this->wordpress, $invalidation );
		$term_lists   = new TermListService( $subjects, $queries, $counts );
		$invalidation->register();

		$this->members    = new MemberCounts( $collections, $queries, $this->wordpress, $entities, $store, $invalidation );
		$this->groupings  = new GroupingCatalogue( $entities );
		$this->cards      = new CardFactory( $collections, $queries, $counts, $entities, $this->urls, $subjects, $term_lists, $this->members );

		// One class for each way a collection is shown (contract 5.8), behind one chooser;
		// the pages of names (directories) apart from the pages of collections.
		$parts   = new PageParts( $categories, $this->cards );
		$lists   = new NameListWriter( $this->cards );
		$grouped = new GroupedDirectoryPage( $entities, $this->members, $this->groupings, $this->cards, $this->urls, $lists );
		$series  = new EventSeriesPage( $queries, $this->cards, $this->urls, $subjects, $term_lists, $parts );
		$chooser = new PageChooser(
			array(
				Presentation::NAVIGATION_GRID        => new NavigationGridPage( $this->cards, $parts ),
				Presentation::GROUPED_DIRECTORY      => $grouped,
				Presentation::ALPHABETICAL_DIRECTORY => new AlphabeticalDirectoryPage( $entities, $this->members, $lists ),
				Presentation::HISTORICAL_ENTITY      => new HistoricalEntityPage( $this->cards, $queries, $parts, $entities ),
				Presentation::EVENT_SERIES           => $series,
				Presentation::CONTENT_LISTING        => new ContentListingPage( $queries, $parts, $this->cards ),
				Presentation::MIXED_COLLECTION       => new MixedCollectionPage( $this->cards, $queries, $parts ),
			)
		);
		$this->directories = new IndexDirectoryService( $collections, $this->urls, $entities, $subjects, new TaxonomyVocabularyAdapter(), $this->members, $counts, $queries, $this->cards );
		$this->controller = new CollectionController(
			new LandingPageService(
				$collections,
				$entities,
				$categories,
				$this->urls,
				$chooser,
				$grouped,
				new NamePage( $queries, $entities, $this->urls, $grouped, new CouncilPartsService( $entities, $collections, $this->cards ), $parts ),
				$series,
				new CategoryListPage( $queries, $this->urls, $parts ),
				new PageExtras( $this->urls, $entities )
			),
			$this->templates,
			$collections
		);
		$preview          = new CardPreviewController( $this->cards, $this->templates, $this->urls, $collections );

		add_action( 'init', array( new CollectionPostType(), 'register' ) );
		add_action( 'init', array( $meta, 'register' ) );

		( new CollectionCapabilities() )->register();
		( new RewriteRegistration() )->register();
		$rules = new CollectionFieldRules( $collections, $entities, $subjects, $this->members, $this->groupings );
		( new CollectionFieldGroups( $taxonomies, $rules, new ConditionPicker( $taxonomies, $entities ) ) )->register();
		( new ShortcodeRegistration( $this->cards, $this->templates ) )->register();
		$this->controller->register();
		$preview->register();

		// What the other Scouting Memories plugins may ask of this one (shared contract, 6.2 and 8).
		$sources = new SourceReader( $taxonomies );
		( new ContractHooks(
			new DiscoveryApi(
				$collections,
				$this->urls,
				$categories,
				$this->wordpress,
				$sources,
				new DraftCollectionCreator( $collections, $sources, $rules ),
				new DirectoryFacts( $entities, $this->members, $this->groupings, $sources, $queries )
			),
			new CollectionMembers( $collections, $queries, $this->wordpress )
		) )->register();

		if ( is_admin() ) {
			$tree = new CollectionTreeStore( $collections );

			( new SharedMenu() )->register();
			( new SharedSections( $needs, $collections, $this->urls ) )->register();
			( new TreeScreen( $tree, new TreeArranger( $tree, $invalidation ) ) )->register();
			( new PreviewScreen( $tree, $preview ) )->register();
			( new IndexScreen( $this->directories, $this->urls ) )->register();
			( new MissingAcfNotice( $needs ) )->register();
			( new CollectionEditScreen() )->register();
		}
	}

	public static function boot(): void {
		self::instance();
	}

	/** The running plugin, for the templates. */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Switched on: the next page view teaches WordPress the /explore/ addresses, once. */
	public static function activate(): void {
		RewriteRegistration::forget();
	}

	/**
	 * Switched off: WordPress rebuilds its address list without /explore/ on the next page
	 * view. Every collection and setting stays in the database, untouched, for when the
	 * plugin is switched on again. Nothing is ever deleted by the plugin.
	 */
	public static function deactivate(): void {
		RewriteRegistration::forget();
		delete_option( 'rewrite_rules' );
	}
}
