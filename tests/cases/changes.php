<?php
/** Tracked changes, content controls and strikethrough */

$r = fn (...$a) => DocxBuilder::r(...$a);
$p = fn (...$a) => DocxBuilder::p(...$a);
$ins = fn ($xml) => "<w:ins w:id=\"1\" w:author=\"A\">$xml</w:ins>";
$del = fn ($text) => "<w:del w:id=\"2\" w:author=\"A\"><w:r><w:delText xml:space=\"preserve\">$text</w:delText></w:r></w:del>";
$body = fn ($xml, $expression = '//body') => xml((new DocxBuilder($xml))->convert(), $expression);
$cell = fn ($xml, $pr = '') => "<w:tc><w:tcPr>$pr</w:tcPr>$xml</w:tc>";
$mark = '<w:rPr><w:del w:id="9" w:author="A"/></w:rPr>';

return [
	'inserted text is kept and deleted text is removed' => fn () => [
		'<p>Se tomaron 40 muestras de agua.</p>',
		$body($p($r('Se tomaron 40 ') . $del('unidades') . $ins($r('muestras de agua')) . $r('.'))),
	],
	'text inserted by one person and deleted by another is removed' => fn () => [
		'<p>Uno dos</p>',
		$body($p($r('Uno ') . $ins($del('tres ') . $r('dos')))),
	],
	'moved text appears only at its destination' => fn () => [
		'<p>A</p><p>B movido</p>',
		$body($p($r('A') . '<w:moveFrom w:id="3"><w:r><w:t> movido</w:t></w:r></w:moveFrom>') . $p($r('B') . '<w:moveTo w:id="4">' . $r(' movido') . '</w:moveTo>')),
	],
	'a deleted paragraph mark joins the paragraph to the next one' => fn () => [
		'<p>Primera parte y segunda.</p>',
		$body($p($r('Primera parte '), '', $mark) . $p($r('y segunda.'))),
	],
	'a deleted paragraph leaves nothing' => fn () => [
		'<p>A</p><p>B</p>',
		$body($p($r('A')) . $p($del('sobra'), '', $mark) . $p($r('B'))),
	],
	'inserted paragraph' => fn () => [
		'<p>A</p><p>B</p>',
		$body($p($r('A')) . $p($ins($r('B')), '', '<w:rPr><w:ins w:id="5" w:author="A"/></w:rPr>')),
	],
	'inserted link' => fn () => [
		'Sitio',
		$body($p($r('Ver ') . $ins('<w:hyperlink w:anchor="x">' . $r('Sitio') . '</w:hyperlink>')), '//ext-link'),
	],
	'inserted and deleted rows' => fn () => [
		'uno|tres',
		$body('<w:tbl><w:tblGrid><w:gridCol/></w:tblGrid><w:tr>' . $cell($p($r('uno'))) . '</w:tr>' .
			'<w:tr><w:trPr><w:del w:id="6"/></w:trPr>' . $cell($p($del('dos'))) . '</w:tr>' .
			'<w:tr><w:trPr><w:ins w:id="7"/></w:trPr>' . $cell($p($ins($r('tres')))) . '</w:tr></w:tbl>', '//tr//p'),
	],
	'previous formatting is ignored' => fn () => [
		'<p>normal</p>',
		$body($p('<w:r><w:rPr><w:rPrChange w:id="8"><w:rPr><w:b/></w:rPr></w:rPrChange></w:rPr><w:t>normal</w:t></w:r>')),
	],
	'content controls and smart tags keep their text' => fn () => [
		'<p>La Plata, 2026</p><p>Bloque</p>',
		$body($p('<w:smartTag w:element="place">' . $r('La Plata') . '</w:smartTag><w:sdt><w:sdtPr><w:text/></w:sdtPr><w:sdtContent>' . $r(', 2026') . '</w:sdtContent></w:sdt>') .
			'<w:sdt><w:sdtPr/><w:sdtContent>' . $p($r('Bloque')) . '</w:sdtContent></w:sdt>'),
	],
	'the table of contents and the placeholders are left out' => fn () => [
		'<p>Texto</p>',
		$body('<w:sdt><w:sdtPr><w:docPartObj><w:docPartGallery w:val="Table of Contents"/></w:docPartObj></w:sdtPr><w:sdtContent>' . $p($r('Indice 3')) . '</w:sdtContent></w:sdt>' .
			$p($r('Texto') . '<w:sdt><w:sdtPr><w:showingPlcHdr/></w:sdtPr><w:sdtContent>' . $r('Haga clic aquí') . '</w:sdtContent></w:sdt>')),
	],
	'strikethrough' => fn () => [
		'<p>a <strike>b</strike><strike>c</strike><bold><strike>d</strike></bold>e</p>',
		$body($p($r('a ') . $r('b', '<w:strike/>') . $r('c', '<w:dstrike/>') . $r('d', '<w:b/><w:strike/>') . $r('e', '<w:strike w:val="0"/>'))),
	],
];
