<?php
/**
 * Words left out of phrase counts.
 *
 * A phrase may hold one of these in the middle ("order of the arrow") but never begins or
 * ends with one, and none of them is a phrase by itself. Other code can add to or trim the
 * list through the filter "sm_analysis_stop_words".
 *
 * @package ScoutingMemories\Analysis
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// Ordinary English.
	'a', 'about', 'above', 'after', 'again', 'against', 'all', 'also', 'am', 'an', 'and', 'any', 'are', 'as', 'at',
	'be', 'because', 'been', 'before', 'being', 'below', 'between', 'both', 'but', 'by',
	'can', 'cannot', 'could', 'did', 'do', 'does', 'doing', 'done', 'down', 'during',
	'each', 'either', 'etc', 'ever', 'every', 'few', 'for', 'from', 'further',
	'get', 'got', 'had', 'has', 'have', 'having', 'he', 'her', 'here', 'hers', 'herself', 'him', 'himself', 'his', 'how', 'however',
	'i', 'if', 'in', 'into', 'is', 'it', 'its', 'itself', 'just',
	'made', 'make', 'many', 'may', 'me', 'might', 'more', 'most', 'much', 'must', 'my', 'myself',
	'no', 'nor', 'not', 'now', 'of', 'off', 'on', 'once', 'one', 'only', 'onto', 'or', 'other', 'others', 'our', 'ours', 'ourselves', 'out', 'over', 'own',
	'per', 'same', 'shall', 'she', 'should', 'since', 'so', 'some', 'such',
	'than', 'that', 'the', 'their', 'theirs', 'them', 'themselves', 'then', 'there', 'these', 'they', 'this', 'those', 'through', 'thus', 'to', 'too',
	'under', 'until', 'up', 'upon', 'us', 'very', 'via',
	'was', 'we', 'were', 'what', 'when', 'where', 'whether', 'which', 'while', 'who', 'whom', 'whose', 'why', 'will', 'with', 'within', 'without', 'would',
	'yet', 'you', 'your', 'yours', 'yourself', 'yourselves',
	// Short forms left after an apostrophe is cut.
	'don', 'didn', 'doesn', 'isn', 'wasn', 'weren', 'won', 'wouldn', 'couldn', 'shouldn', 'll', 've', 're',
	// Words of a web address or a file name.
	'http', 'https', 'www', 'com', 'org', 'net', 'pdf', 'jpg', 'jpeg', 'png', 'gif', 'html', 'htm',
	// Words that describe the page of a scan, not its subject.
	'page', 'pages', 'vol', 'no', 'pp', 'ibid', 'continued', 'see',
	// Months and days say when, not what.
	'january', 'february', 'march', 'april', 'june', 'july', 'august', 'september', 'october', 'november', 'december',
	'jan', 'feb', 'mar', 'apr', 'jun', 'jul', 'aug', 'sep', 'sept', 'oct', 'nov', 'dec',
	'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday',
);
