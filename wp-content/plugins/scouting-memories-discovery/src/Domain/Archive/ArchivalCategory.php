<?php
namespace ScoutingMemories\Discovery\Domain\Archive;

/**
 * One of the six archival categories, as found on this copy of the site.
 *
 * One job: pair the WordPress category (its id and slug here) with the name visitors read.
 */
final class ArchivalCategory {

	public function __construct(
		public readonly int $term_id,
		public readonly string $slug,
		public readonly string $label
	) {}
}
