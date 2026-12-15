<?php
namespace ScoutingMemories\Discovery\Domain\Navigation;

/**
 * One step of "you are here": a name and, unless it is the page itself, where it leads.
 */
final class Breadcrumb {

	public function __construct(
		public readonly string $label,
		public readonly string $url = ''
	) {}

	public function is_current(): bool {
		return '' === $this->url;
	}
}
