<?php
/**
 * Words that are too general to be a subject on their own.
 *
 * A candidate collection is never one of these words alone: "annual", "first" or "white"
 * says when, which or what kind, not what a memory is about. The words still count inside
 * longer phrases ("annual dinner", "first aid", "white stag"), and they still show in the
 * terminology report. Add or remove words here; the next scan uses the new list.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// When.
	'year', 'years', 'annual', 'annually', 'early', 'late', 'later', 'first', 'second', 'third', 'fourth', 'fifth', 'last', 'next',
	'new', 'old', 'older', 'undated', 'date', 'dated', 'day', 'days', 'week', 'weekend', 'month', 'time', 'times',
	'summer', 'winter', 'spring', 'fall', 'autumn', 'season', 'today', 'past', 'present', 'future',
	// Which and where.
	'front', 'back', 'side', 'top', 'bottom', 'inside', 'outside', 'left', 'right', 'center', 'centre', 'middle',
	'north', 'south', 'east', 'west', 'area', 'place', 'home', 'local', 'regional', 'national', 'international',
	'near', 'county', 'counties', 'city', 'town', 'america', 'american',
	// How big, how many.
	'large', 'small', 'big', 'little', 'long', 'short', 'high', 'low', 'full', 'half', 'single', 'double', 'several', 'various', 'many',
	// Colours.
	'white', 'black', 'red', 'blue', 'green', 'yellow', 'gold', 'silver', 'brown', 'orange', 'purple', 'gray', 'grey', 'color', 'colour',
	// What kind.
	'general', 'gen', 'special', 'official', 'original', 'copy', 'copies', 'item', 'items', 'set', 'part', 'piece', 'pieces',
	'group', 'groups', 'kind', 'type', 'style', 'other', 'others', 'misc', 'miscellaneous', 'unknown', 'unidentified', 'untitled',
	'inc', 'co', 'assn', 'number', 'name', 'names', 'list', 'page', 'pages', 'view', 'views', 'pose', 'posed', 'poses',
	'man', 'men', 'boy', 'boys', 'people', 'person', 'member', 'members', 'young', 'good', 'great', 'best', 'made', 'used', 'held', 'given',
	// Too wide for this archive: every memory is about Scouting.
	'scout', 'scouts', 'scouting', 'bsa',
);
