<?php
namespace ScoutingMemories\Discovery\Domain\Collection;

/**
 * Changes on the site that have been noticed but not yet acted on (a port).
 *
 * One job: let the code that reads a remembered count say "act on what you noticed first",
 * so a count read straight after a change is never the old one.
 */
interface PendingChanges {

	public function settle(): void;
}
