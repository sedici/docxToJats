<?php
/** Citations and bibliography of Zotero and Mendeley */
$r = fn (...$a) => DocxBuilder::r(...$a);
$p = fn (...$a) => DocxBuilder::p(...$a);
$char = fn ($type) => "<w:r><w:fldChar w:fldCharType=\"$type\"/></w:r>";
$instruction = fn ($text) => '<w:r><w:instrText xml:space="preserve">' . htmlspecialchars($text) . '</w:instrText></w:r>';
$item = fn ($id, $family, $title, $year, $library = 'a', $data = []) => ['id' => $id, 'uris' => ["http://zotero.org/users/$library/items/$id"], 'itemData' => $data + [
	'id' => $id, 'type' => 'article-journal', 'title' => $title, 'container-title' => 'Revista de Ejemplo', 'author' => [['family' => $family, 'given' => 'Ana']], 'issued' => ['date-parts' => [[$year]]],
]];
$cite = function (array $items, string $text, int $size = 100000) use ($r, $char, $instruction) {
	$data = ' ADDIN ZOTERO_ITEM CSL_CITATION ' . json_encode(['citationID' => 'x', 'properties' => ['plainCitation' => $text], 'citationItems' => $items], JSON_UNESCAPED_UNICODE);
	return $char('begin') . implode('', array_map($instruction, mb_str_split($data, $size))) . $char('separate') . $r($text) . $char('end');
};
/** The field of the bibliography starts in the first entry and ends in the last one */
$bibliography = function (array $entries, string $style = 'B') use ($r, $p, $char, $instruction) {
	$start = $char('begin') . $instruction(' ADDIN ZOTERO_BIBL {"uncited":[],"omitted":[],"custom":[]} CSL_BIBLIOGRAPHY ') . $char('separate');
	$result = '';
	foreach ($entries as $i => $entry) $result .= $p(($i ? '' : $start) . $r($entry) . ($i === count($entries) - 1 ? $char('end') : ''), $style);
	return $result;
};
$styles = ['styles' => '<w:style w:type="paragraph" w:styleId="H"><w:name w:val="heading 1"/></w:style><w:style w:type="paragraph" w:styleId="B"><w:name w:val="Bibliography"/></w:style>'];
$convert = fn ($body) => (new DocxBuilder($body, $styles))->convert();
$rids = fn ($jats) => xml($jats, '//body//xref[@ref-type="bibr"]/@rid');
$refs = fn ($jats) => xml($jats, '//ref/@id');
$perez = $item(1, 'Pérez', 'Lectura en pantalla', 2020);
$gomez = $item(2, 'Gómez', 'Edición digital', 2019);
$perezText = 'Pérez, A. (2020). Lectura en pantalla. Revista de Ejemplo.';
$gomezText = 'Gómez, A. (2019). Edición digital. Revista de Ejemplo.';

return [
	'citations of Zotero' => function () use ($r, $p, $cite, $convert, $rids, $refs, $perez, $gomez) {
		$jats = $convert($p($r('A ') . $cite([$perez], '(Pérez, 2020)') . $r(' b ') . $cite([$perez, $gomez], '(Gómez, 2019; Pérez, 2020)')));
		return ['bib1|bib1 bib2 / bib1|bib2', $rids($jats) . ' / ' . $refs($jats)];
	},
	'data of the citation split into several runs' => function () use ($r, $p, $cite, $convert, $rids, $refs, $perez) {
		$jats = $convert($p($r('A ') . $cite([$perez], '(Pérez, 2020)', 17) . $r('.')));
		return ['bib1 / bib1 / Pérez', $rids($jats) . ' / ' . $refs($jats) . ' / ' . xml($jats, '//ref//surname')];
	},
	'citation with unreadable data keeps its text' => fn () => [
		'<p>A (Pérez, 2020).</p>',
		xml($convert($p($r('A ') . $char('begin') . $instruction(' ADDIN ZOTERO_ITEM CSL_CITATION {"citation') . $char('separate') . $r('(Pérez, 2020)') . $char('end') . $r('.')))),
	],
	'the bibliography does not repeat the cited works' => function () use ($r, $p, $cite, $convert, $refs, $bibliography, $perez, $gomez, $perezText, $gomezText) {
		$jats = $convert($p($cite([$perez], '(P)') . $cite([$gomez], '(G)')) . $p($r('Referencias'), 'H') . $bibliography([$gomezText, $perezText]));
		return ['bib1|bib2 / Referencias / 0', $refs($jats) . ' / ' . xml($jats, '//ref-list/title') . ' / ' . (new DOMXPath($jats))->evaluate('string(count(//body//p[contains(., "Revista")]))')];
	},
	'works of the bibliography that are not cited are kept' => function () use ($p, $cite, $convert, $bibliography, $perez, $perezText, $gomezText) {
		$jats = $convert($p($cite([$perez], '(P)')) . $bibliography([$gomezText, $perezText]));
		return ["Pérez|Gómez / $gomezText", xml($jats, '//ref//surname') . ' / ' . xml($jats, '//mixed-citation')];
	},
	'bibliography without the Bibliography style, with one entry' => function () use ($r, $p, $cite, $convert, $refs, $bibliography, $perez, $perezText) {
		$jats = $convert($p($cite([$perez], '(P)')) . $bibliography([$perezText], '') . $p($r('Anexo')));
		return ['bib1 / Anexo', $refs($jats) . ' / ' . xml($jats, '//body/p[last()]')];
	},
	'numbered bibliography' => function () use ($r, $p, $convert, $bibliography, $gomezText) {
		$body = str_replace('§', '</w:t><w:tab/><w:t>', $bibliography(["[1]§$gomezText"]));
		return [$gomezText, xml($convert($p($r('A')) . $body), '//mixed-citation')];
	},
	'bibliography pasted as text' => function () use ($r, $p, $cite, $convert, $refs, $perez, $perezText, $gomezText) {
		$jats = $convert($p($cite([$perez], '(P)')) . $p($r($perezText), 'B') . $p($r($gomezText), 'B'));
		return ['bib1|bib3', $refs($jats)];
	},
	'bibliography without its end' => function () use ($r, $p, $char, $instruction, $convert) {
		$jats = $convert($p($char('begin') . $instruction(' ADDIN ZOTERO_BIBL {} CSL_BIBLIOGRAPHY ') . $char('separate')) . $p($r('Texto')));
		return ['Texto', xml($jats, '//body/p[last()]')];
	},
	'citation after the bibliography' => function () use ($p, $cite, $convert, $rids, $refs, $bibliography, $perez, $gomez, $perezText) {
		$jats = $convert($p($cite([$perez], '(P)')) . $bibliography([$perezText]) . $p($cite([$perez], '(P)') . $cite([$gomez], '(G)')));
		return ['bib1|bib1|bib3 / bib1|bib3', $rids($jats) . ' / ' . $refs($jats)];
	},
	'same number in the libraries of two authors' => function () use ($p, $cite, $convert, $rids, $item, $perez) {
		$jats = $convert($p($cite([$perez], '(P)') . $cite([$item(1, 'Gómez', 'Edición digital', 2019, 'b')], '(G)')));
		return ['bib1|bib2', $rids($jats)];
	},
	'same work in the libraries of two authors' => function () use ($p, $cite, $convert, $rids, $item, $perez) {
		$jats = $convert($p($cite([$perez], '(P)') . $cite([$item(7, 'Pérez', 'Lectura en pantalla', 2020, 'b')], '(P)')));
		return ['bib1|bib1', $rids($jats)];
	},
	'same title in another year is another work' => function () use ($p, $r, $cite, $convert, $refs, $perez) {
		$jats = $convert($p($cite([$perez], '(P)')) . $p($r('Pérez, A. (2012). Lectura en pantalla. Revista de Ejemplo.'), 'B'));
		return ['bib1|bib2', $refs($jats)];
	},
	'DOI of another work that starts the same' => function () use ($p, $r, $cite, $convert, $refs, $item) {
		$cited = $item(1, 'Pérez', 'Lectura en pantalla', 2020, 'a', ['DOI' => '10.5555/ced.1']);
		$jats = $convert($p($cite([$cited], '(P)')) . $p($r('Luna, T. (2021). Otro trabajo. Revista de Ejemplo. https://example.org/10.5555/ced.12'), 'B'));
		return ['bib1|bib2', $refs($jats)];
	},
];
