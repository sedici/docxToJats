<?php
/**
 * Tables and types of links
 */

use docx2jats\jats\LinkTypeHelper;

$table = function (string ...$rows) {
	$xml = '';
	foreach ($rows as $text) {
		$xml .= '<w:tr><w:tc><w:p><w:r><w:t>' . $text . '</w:t></w:r></w:p></w:tc></w:tr>';
	}
	return (new DocxBuilder('<w:tbl><w:tblGrid><w:gridCol/></w:tblGrid>' . $xml . '</w:tbl>'))->convert();
};

return [
	'the first row is the head' => fn () => ['uno/dos|tres', implode('/', [
		xml($d = $table('uno', 'dos', 'tres'), '//thead/tr/th//p'), xml($d, '//tbody/tr/td//p'),
	])],
	'a table with one row has no head' => fn () => ['/uno', implode('/', [
		xml($d = $table('uno'), '//thead//p'), xml($d, '//tbody/tr/td//p'),
	])],
	'type of link' => fn () => ['doi uri ftp none', implode(' ', array_map(fn ($url) => LinkTypeHelper::inferType($url) ?? 'none', [
		'https://doi.org/10.5555/abc', 'https://ejemplo.org', 'ftp://ejemplo.org', null,
	]))],
];
