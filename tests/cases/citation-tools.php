<?php
/** Citations of Mendeley Cite, of Word and of Zotero in LibreOffice, and the data of their references */
$r = fn (...$a) => DocxBuilder::r(...$a);
$p = fn (...$a) => DocxBuilder::p(...$a);
$char = fn ($type) => "<w:r><w:fldChar w:fldCharType=\"$type\"/></w:r>";
$field = fn ($instruction, $text) => $char('begin') . '<w:r><w:instrText xml:space="preserve">' . htmlspecialchars($instruction) . '</w:instrText></w:r>' . $char('separate') . $r($text) . $char('end');
$control = fn ($properties, $content) => "<w:sdt><w:sdtPr>$properties</w:sdtPr><w:sdtContent>$content</w:sdtContent></w:sdt>";
$item = fn ($id, $family, $title, $year, $data = []) => ['id' => $id, 'itemData' => $data + [
	'id' => $id, 'type' => 'article-journal', 'title' => $title, 'container-title' => 'Revista de Ejemplo', 'author' => [['family' => $family, 'given' => 'Ana']], 'issued' => ['date-parts' => [[$year]]],
]];
$mendeley = fn (array $items, $content) => $control('<w:tag w:val="MENDELEY_CITATION_v3_' . base64_encode(json_encode([
	'citationID' => 'MENDELEY_CITATION_x', 'properties' => ['noteIndex' => 0], 'isEdited' => false, 'citationItems' => $items,
])) . '"/>', $content);
$word = fn ($instruction, $text) => $control('<w:citation/>', $field($instruction, $text));
$source = fn ($tag, $type, $fields, $names = '') => "<b:Source><b:Tag>$tag</b:Tag><b:SourceType>$type</b:SourceType>" .
	implode('', array_map(fn ($name, $value) => "<b:$name>$value</b:$name>", array_keys($fields), $fields)) . ($names ? "<b:Author>$names</b:Author>" : '') . '</b:Source>';
$person = fn ($role, $last, $first) => "<b:$role><b:NameList><b:Person><b:Last>$last</b:Last><b:First>$first</b:First></b:Person></b:NameList></b:$role>";
$article = $source('Per20', 'JournalArticle', ['Title' => 'Lectura en pantalla', 'JournalName' => 'Revista de Ejemplo', 'Year' => '2020', 'Month' => 'Mayo', 'Volume' => '12', 'Issue' => '3', 'Pages' => '45-60'], $person('Author', 'Pérez', 'Ana'));
$book = $source('Góm19', 'Book', ['Title' => 'Edición digital', 'Year' => '2019', 'City' => 'La Plata', 'Publisher' => 'Editorial Ejemplo', 'Edition' => '2'], $person('Author', 'Gómez', 'Luis'));

$styles = '<w:style w:type="paragraph" w:styleId="H"><w:name w:val="heading 1"/></w:style><w:style w:type="paragraph" w:styleId="B"><w:name w:val="Bibliography"/></w:style>';
$convert = fn ($body, $parts = []) => (new DocxBuilder($body, $parts + ['styles' => $styles, 'sources' => $article . $book]))->convert();
$summary = fn ($jats) => xml($jats, '//body//xref[@ref-type="bibr"]/@rid') . ' / ' . xml($jats, '//ref/@id');
$ref = fn ($jats) => preg_replace('/ publication-type="/', '="', xml($jats, '//ref'));
$perez = $item('1f0c', 'Pérez', 'Lectura en pantalla', 2020);
$gomez = $item('2a7d', 'Gómez', 'Edición digital', 2019);
$perezText = 'Pérez, A. (2020). Lectura en pantalla. Revista de Ejemplo.';
$gomezText = 'Gómez, L. (2019). Edición digital. Editorial Ejemplo.';
$note = fn ($content) => '<w:footnote w:id="2">' . $p($content) . '</w:footnote>';
$noteCall = '<w:r><w:footnoteReference w:id="2"/></w:r>';

/** One property has 255 characters at most */
$bookmarks = function (array $data) {
	$properties = [];
	foreach ($data as $name => $value) foreach (mb_str_split($value, 255) as $i => $part) $properties[$name . '_' . ($i + 1)] = $part;
	return ['properties' => array_reverse($properties)];
};
$zotero = $bookmarks([
	'ZOTERO_BREF_a' => 'ZOTERO_ITEM CSL_CITATION ' . json_encode(['properties' => ['plainCitation' => '(P)'], 'citationItems' => [$perez]]),
	'ZOTERO_BREF_b' => 'ZOTERO_BIBL {"uncited":[],"omitted":[],"custom":[]} CSL_BIBLIOGRAPHY',
]);
$start = fn ($id, $name) => "<w:bookmarkStart w:id=\"$id\" w:name=\"$name\"/>";
$end = fn ($id) => "<w:bookmarkEnd w:id=\"$id\"/>";

return [
	// Mendeley Cite
	'Mendeley Cite: citations' => function () use ($r, $p, $convert, $summary, $mendeley, $perez, $gomez) {
		$jats = $convert($p($r('A ') . $mendeley([$perez], $r('(Pérez, 2020)')) . $r(' b ') . $mendeley([$gomez, $perez], $r('(Gómez, 2019; ') . $r('Pérez, 2020)')) . $r('.')));
		return ['A <xref ref-type="bibr" rid="bib1">1</xref> b <xref ref-type="bibr" rid="bib2 bib1">2, 1</xref>. / bib1|bib2 bib1 / bib1|bib2', xml($jats, '//body/p') . ' / ' . $summary($jats)];
	},
	'Mendeley Cite: citation alone in its paragraph' => fn () => [
		'<xref ref-type="bibr" rid="bib1">1</xref>', xml($convert($mendeley([$perez], $p($r('(Pérez, 2020)')))), '//body/p'),
	],
	'Mendeley Cite: bibliography' => function () use ($r, $p, $convert, $control, $summary, $mendeley, $perez, $perezText, $gomezText) {
		$list = $control('<w:tag w:val="MENDELEY_BIBLIOGRAPHY"/>', $p($r($gomezText)) . $p($r($perezText)));
		$jats = $convert($p($mendeley([$perez], $r('(P)'))) . $p($r('Referencias'), 'H') . $list . $p($r('Anexo')));
		return ["bib1 / bib1|bib2 / $gomezText / Anexo", $summary($jats) . ' / ' . xml($jats, '//mixed-citation') . ' / ' . xml($jats, '//sec/p|//body/p[2]')];
	},
	'Mendeley Cite: same work with the data updated between citations' => function () use ($r, $p, $convert, $summary, $mendeley, $item, $perez) {
		$jats = $convert($p($mendeley([$perez], $r('(P)')) . $mendeley([$item('1f0c', 'Pérez', 'Lectura en pantallas', 2020)], $r('(P)'))));
		return ['bib1|bib1 / bib1', $summary($jats)];
	},
	'Mendeley Cite: unreadable data keeps the text' => fn () => [
		'A (Pérez, 2020).', xml($convert($p($r('A ') . $control('<w:tag w:val="MENDELEY_CITATION_v3_eyJjaXRh"/>', $r('(Pérez, 2020)')) . $r('.'))), '//body/p'),
	],
	'Mendeley Cite: footnote' => function () use ($r, $p, $convert, $mendeley, $perez, $note, $noteCall) {
		$jats = $convert($p($r('A') . $noteCall), ['footnotes' => $note($r('Ver ') . $mendeley([$perez], $r('(P)')))]);
		return ['bib1 / bib1', xml($jats, '//fn//xref/@rid') . ' / ' . xml($jats, '//ref/@id')];
	},
	'other content controls are still text' => fn () => ['A b', xml($convert($p($r('A ') . $control('<w:tag w:val="otro"/>', $r('b')))), '//body/p')],

	// Word
	'Word: citations' => function () use ($r, $p, $convert, $summary, $word) {
		$jats = $convert($p($r('A ') . $word(' CITATION Per20 \p 15 \l 3082 ', '(Pérez, 2020, pág. 15)') . $r(' b ') . $word('CITATION Góm19 \n \l 3082 \m Per20', '(2019; Pérez, 2020)') . $r('.')));
		return ['bib1|bib2 bib1 / bib1|bib2', $summary($jats)];
	},
	'Word: field without content control, instruction split' => function () use ($r, $p, $convert, $summary, $char) {
		$runs = implode('', array_map(fn ($text) => "<w:r><w:instrText xml:space=\"preserve\">$text</w:instrText></w:r>", [' CITA', 'TION Pe', 'r20 \l 3082 ']));
		return ['bib1 / bib1', $summary($convert($p($char('begin') . $runs . $char('separate') . $r('(P)') . $char('end'))))];
	},
	'Word: simple field' => fn () => ['bib1 / bib1', $summary($convert($p('<w:fldSimple w:instr=" CITATION Per20 \l 3082 ">' . $r('(P)') . '</w:fldSimple>')))],
	'Word: quoted tag' => fn () => ['bib1 / bib1', $summary($convert($p($field(' CITATION  "Per20"', '(P)'))))],
	'Word: a missing source keeps the text' => fn () => [
		'A (Pérez, 2020; Luna, 2021).', xml($convert($p($r('A ') . $word(' CITATION Per20 \m Lun21 ', '(Pérez, 2020; Luna, 2021)') . $r('.'))), '//body/p'),
	],
	'Word: a placeholder keeps the text' => fn () => [
		'(Marcador1)', xml($convert($p($word(' CITATION Marcador1 ', '(Marcador1)')), ['sources' => '<b:Source><b:Tag>Marcador1</b:Tag></b:Source>']), '//body/p'),
	],
	'Word: no sources' => fn () => ['(P)', xml((new DocxBuilder($p($word(' CITATION Per20 ', '(P)'))))->convert(), '//body/p')],
	'Word: inserted with tracked changes' => fn () => ['bib1 / bib1', $summary($convert($p('<w:ins w:id="1" w:author="x">' . $word(' CITATION Per20 ', '(P)') . '</w:ins>')))],
	'Word: footnote' => function () use ($r, $p, $convert, $word, $note, $noteCall) {
		$jats = $convert($p($r('A') . $noteCall), ['footnotes' => $note($word(' CITATION Per20 ', '(P)'))]);
		return ['bib1 / bib1', xml($jats, '//fn//xref/@rid') . ' / ' . xml($jats, '//ref/@id')];
	},
	'Word: bibliography, with its title in the same control' => function () use ($r, $p, $char, $convert, $summary, $word, $control, $perezText, $gomezText) {
		$list = $p($char('begin') . '<w:r><w:instrText>BIBLIOGRAPHY</w:instrText></w:r>' . $char('separate') . $r($gomezText), 'B') . $p($r($perezText), 'B') . $p($char('end'));
		$block = $control('<w:docPartObj><w:docPartGallery w:val="Bibliographies"/></w:docPartObj>', $p($r('Referencias'), 'H') . $control('<w:bibliography/>', $list));
		$jats = $convert($p($word(' CITATION Per20 ', '(P)')) . $block . $p($r('Anexo')));
		return ["bib1 / bib1|bib2 / $gomezText / Anexo", $summary($jats) . ' / ' . xml($jats, '//mixed-citation') . ' / ' . xml($jats, '//sec/p')];
	},
	'other fields are not citations' => fn () => ['12', xml($convert($p($field(' PAGE ', '12'))), '//body/p')],

	// Zotero in LibreOffice
	'LibreOffice: Zotero with bookmarks' => function () use ($r, $p, $convert, $summary, $zotero, $start, $end, $perezText, $gomezText) {
		$body = $p($r('A ') . $start(1, 'ZOTERO_BREF_a') . $r('(P)') . $end(1) . $r('.')) . $p($start(2, 'ZOTERO_BREF_b') . $r($gomezText)) . $p($r($perezText) . $end(2)) . $p($r('Anexo'));
		$jats = $convert($body, $zotero);
		return ["bib1 / bib1|bib2 / $gomezText / Anexo", $summary($jats) . ' / ' . xml($jats, '//mixed-citation') . ' / ' . xml($jats, '//body/p[last()]')];
	},
	'LibreOffice: the bookmark of the bibliography ends at the start of the next paragraph' => function () use ($r, $p, $convert, $summary, $zotero, $start, $end, $gomezText) {
		$jats = $convert($p($start(2, 'ZOTERO_BREF_b') . $r($gomezText)) . $p($end(2) . $r('Anexo')), $zotero);
		return [' / bib1 / Anexo', $summary($jats) . ' / ' . xml($jats, '//body/p')];
	},
	'LibreOffice: bookmark between paragraphs' => function () use ($r, $p, $convert, $summary, $zotero, $start, $end, $gomezText) {
		$jats = $convert($start(2, 'ZOTERO_BREF_b') . $p($r($gomezText)) . $end(2) . $p($r('Anexo')), $zotero);
		return [' / bib1 / Anexo', $summary($jats) . ' / ' . xml($jats, '//body/p')];
	},

	// Data of the references
	'source: journal article' => fn () => [
		'<element-citation="journal"><person-group person-group-type="author"><name><surname>Pérez</surname><given-names>Ana</given-names></name></person-group>' .
		'<article-title>Lectura en pantalla</article-title><source>Revista de Ejemplo</source><volume>12</volume><issue>3</issue><page-range>45-60</page-range><year>2020</year><month>5</month></element-citation>',
		$ref($convert($p($word(' CITATION Per20 ', '(P)')))),
	],
	'source: book' => fn () => [
		'<element-citation="book"><person-group person-group-type="author"><name><surname>Gómez</surname><given-names>Luis</given-names></name></person-group>' .
		'<source>Edición digital</source><publisher-name>Editorial Ejemplo</publisher-name><publisher-loc>La Plata</publisher-loc><edition>2</edition><year>2019</year></element-citation>',
		$ref($convert($p($word(' CITATION Góm19 ', '(G)')))),
	],
	'source: chapter' => fn () => [
		'<element-citation="chapter"><person-group person-group-type="author"><name><surname>Luna</surname><given-names>Eva</given-names></name></person-group>' .
		'<person-group person-group-type="editor"><name><surname>Gómez</surname><given-names>Luis</given-names></name></person-group><chapter-title>Un capítulo</chapter-title><source>Un libro</source><year>2021</year></element-citation>',
		$ref($convert($p($word(' CITATION X ', '(X)')), ['sources' => $source('X', 'BookSection', ['Title' => 'Un capítulo', 'BookTitle' => 'Un libro', 'Year' => '2021'], $person('Author', 'Luna', 'Eva') . $person('Editor', 'Gómez', 'Luis'))])),
	],
	'source: conference' => fn () => [
		'<element-citation="confproc"><article-title>Una ponencia</article-title><conf-name>Jornadas de Ejemplo</conf-name><conf-loc>La Plata</conf-loc><year>2021</year></element-citation>',
		$ref($convert($p($word(' CITATION X ', '(X)')), ['sources' => $source('X', 'ConferenceProceedings', ['Title' => 'Una ponencia', 'ConferenceName' => 'Jornadas de Ejemplo', 'City' => 'La Plata', 'Year' => '2021'])])),
	],
	'source: thesis, which is a report in Word' => fn () => [
		'<element-citation="thesis"><article-title>Una tesis</article-title><publisher-name>Universidad de Ejemplo</publisher-name><degree>Tesis doctoral</degree><year>2018</year></element-citation>',
		$ref($convert($p($word(' CITATION X ', '(X)')), ['sources' => $source('X', 'Report', ['Title' => 'Una tesis', 'Institution' => 'Universidad de Ejemplo', 'ThesisType' => 'Tesis doctoral', 'Year' => '2018'])])),
	],
	'source: web page of an institution' => fn () => [
		'<element-citation="webpage"><person-group person-group-type="author"><collab><named-content content-type="name">Instituto de Ejemplo</named-content></collab></person-group>' .
		'<article-title>Una página</article-title><source>Sitio</source><uri>https://example.org/a?b=1&amp;c=2</uri><date-in-citation iso-8601-date="2022-03-09">2022-03-09</date-in-citation><year>2021</year></element-citation>',
		$ref($convert($p($word(' CITATION X ', '(X)')), ['sources' => $source('X', 'InternetSite', ['Title' => 'Una página', 'InternetSiteTitle' => 'Sitio', 'Year' => '2021', 'URL' => 'https://example.org/a?b=1&amp;c=2',
			'YearAccessed' => '2022', 'MonthAccessed' => 'marzo', 'DayAccessed' => '9'], '<b:Author><b:Corporate>Instituto de Ejemplo</b:Corporate></b:Author>')])),
	],
	'generic article of Mendeley that has a journal' => fn () => [
		'journal', xml($convert($p($mendeley([$item('x', 'Pérez', 'T', 2020, ['type' => 'article'])], $r('(x)')))), '//element-citation/@publication-type'),
	],
	'types and names of CSL' => function () use ($r, $p, $convert, $mendeley, $item) {
		$types = ['article-magazine', 'article-newspaper', 'webpage', 'post-weblog', 'report', 'software', 'article', 'dataset'];
		$items = array_map(fn ($i, $type) => $item("i$i", 'Haas', "T$i", 2020, ['type' => $type, 'container-title' => $type === 'article' ? null : 'Revista de Ejemplo', 'author' => [['family' => 'Haas', 'given' => 'A.', 'non-dropping-particle' => 'de']]]), array_keys($types), $types);
		$jats = $convert($p($mendeley($items, $r('(x)'))));
		return ['magazine|newspaper|webpage|webpage|report|software|article|data / de Haas / T4|T5 / T7', xml($jats, '//element-citation/@publication-type') . ' / ' . xml($jats, '//ref[1]//surname') . ' / ' .
			xml($jats, '//ref[@id="bib5" or @id="bib6"]//source') . ' / ' . xml($jats, '//data-title')];
	},
];
