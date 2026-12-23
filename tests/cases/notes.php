<?php
/** Footnotes and endnotes */
$r = fn (...$a) => DocxBuilder::r(...$a);
$p = fn (...$a) => DocxBuilder::p(...$a);
$ref = fn ($id, $kind = 'footnote', $extra = '', $text = '') => "<w:r><w:{$kind}Reference w:id=\"$id\"$extra/>$text</w:r>";
$note = fn ($id, $content, $kind = 'footnote') => "<w:$kind w:id=\"$id\">$content</w:$kind>";
$mark = '<w:r><w:footnoteRef/></w:r>';
$separators = '<w:footnote w:type="separator" w:id="-1"><w:p><w:r><w:separator/></w:r></w:p></w:footnote>';
$convert = fn ($body, $parts) => (new DocxBuilder($body, $parts))->convert();
$link = '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="%s" TargetMode="External"/>';
$hyperlink = fn ($text) => '<w:hyperlink r:id="rId1">' . DocxBuilder::r($text) . '</w:hyperlink>';

return [
	'marks in the text and notes in the back, in the order of the text' => function () use ($r, $p, $ref, $note, $mark, $separators, $convert) {
		$jats = $convert($p($r('Uno') . $ref(5) . $r(' y dos') . $ref(2) . $r('.')), ['footnotes' => $separators . $note(2, $p($mark . $r(' Segunda'))) . $note(5, $p($mark . $r(' Primera ') . $r('nota', '<w:i/>')) . $p($r('Otro párrafo')))]);
		return ['<p>Uno<xref ref-type="fn" rid="fn1">1</xref> y dos<xref ref-type="fn" rid="fn2">2</xref>.</p>|<fn fn-type="other" id="fn1"><label>1</label><p>Primera <italic>nota</italic></p><p>Otro párrafo</p></fn><fn fn-type="other" id="fn2"><label>2</label><p>Segunda</p></fn>', xml($jats, '//body|//fn-group')];
	},
	'footnotes and endnotes with the same id' => function () use ($r, $p, $ref, $note, $convert) {
		$jats = $convert($p($r('A') . $ref(1) . $r('B') . $ref(1, 'endnote')), ['footnotes' => $note(1, $p($r('pie'))), 'endnotes' => $note(1, $p($r('final')), 'endnote')]);
		return ['pie|final|fn1|fn2', xml($jats, '//fn/p') . '|' . xml($jats, '//body//@rid')];
	},
	'links of the notes are not mixed with the ones of the text' => function () use ($r, $p, $ref, $note, $convert, $link, $hyperlink) {
		$jats = $convert($p($hyperlink('a') . $ref(1)), ['rels' => sprintf($link, 'https://example.org/texto'), 'footnotes' => $note(1, $p($hyperlink('b'))), 'footnotes.rels' => sprintf($link, 'https://example.org/nota')]);
		return ['https://example.org/texto|https://example.org/nota', xml($jats, '//body//ext-link/@*[name()="xlink:href"]') . '|' . xml($jats, '//fn//ext-link/@*[name()="xlink:href"]')];
	},
	'custom mark' => fn () => [
		'<p>A<xref ref-type="fn" rid="fn1">1</xref></p>',
		xml($convert($p($r('A') . $ref(1, 'footnote', ' w:customMarkFollows="1"', '<w:t>*</w:t>')), ['footnotes' => $note(1, $p($r('* Nota')))])),
	],
	'notes in headings, lists, tables and captions' => function () use ($r, $p, $ref, $note, $convert) {
		$styles = '<w:style w:type="paragraph" w:styleId="H1"><w:name w:val="heading 1"/></w:style><w:style w:type="paragraph" w:styleId="C"><w:name w:val="caption"/></w:style>';
		$body = $p($r('Título') . $ref(1), 'H1') . $p($r('ítem') . $ref(2), '', '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr>') .
			$p($r('Tabla 1') . $ref(3), 'C') . '<w:tbl><w:tblGrid/><w:tr><w:tc>' . $p($r('celda') . $ref(4)) . '</w:tc></w:tr></w:tbl>';
		$jats = $convert($body, ['styles' => $styles, 'footnotes' => implode('', array_map(fn ($i) => $note($i, $p($r("n$i"))), [1, 2, 3, 4]))]);
		return ['fn1|fn2|fn3|fn4|4', xml($jats, '//sec/title/xref/@rid|//list-item//xref/@rid|//caption/title/xref/@rid|//td//xref/@rid') . '|' . (new DOMXPath($jats))->evaluate('string(count(//fn))')];
	},
	'empty note, and mark of a note that does not exist' => fn () => [
		'<p>AB</p>|',
		xml($convert($p($r('A') . $ref(1) . $r('B') . $ref(9)), ['footnotes' => $note(1, $p(''))])) . '|' . xml($convert($p($r('A') . $ref(1)), ['footnotes' => $note(1, $p(''))]), '//fn-group'),
	],
	'tracked changes inside a note' => fn () => [
		'<label>1</label><p>nuevo</p>',
		xml($convert($p($r('A') . $ref(1)), ['footnotes' => $note(1, $p('<w:del w:id="1"><w:r><w:delText>viejo</w:delText></w:r></w:del><w:ins w:id="2">' . $r('nuevo') . '</w:ins>'))]), '//fn'),
	],
	'document without notes' => fn () => ['', xml($convert($p($r('A')), []), '//back')],
];
