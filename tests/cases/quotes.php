<?php
/** Block quotations, epigraphs, line breaks and images */
$r = fn (...$a) => DocxBuilder::r(...$a);
$p = fn (...$a) => DocxBuilder::p(...$a);
$style = fn ($id, $name, $base = '') => "<w:style w:type=\"paragraph\" w:styleId=\"$id\"><w:name w:val=\"$name\"/>" . ($base ? "<w:basedOn w:val=\"$base\"/>" : '') . '</w:style>';
$styles = $style('Cita', 'Quote') . $style('Ep', 'Epígrafe de apertura', 'Cita') . $style('C', 'caption') . $style('T', 'heading 1') . $style('Normal', 'Normal');
$convert = fn ($body) => (new DocxBuilder($body, ['styles' => $styles, 'rels' => '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/>']))->convert();
$br = '<w:r><w:br/></w:r>';
$image = fn ($alt, $inner = '') => '<w:r><w:drawing><wp:inline><wp:docPr id="1" name="Imagen 1" descr="' . $alt . '"/><a:graphic><a:graphicData><pic:pic><pic:nvPicPr><pic:cNvPr id="0" name="x" descr="' . $inner . '"/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rId1"/></pic:blipFill></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';

return [
	'consecutive paragraphs are one quotation' => fn () => [
		'<p>Antes</p><disp-quote><p>Uno</p><p>Dos</p></disp-quote><p>Después</p>',
		xml($convert($p($r('Antes')) . $p($r('Uno'), 'Cita') . $p($r('Dos'), 'Cita') . $p($r('Después')))),
	],
	'epigraph with its author' => fn () => [
		'<disp-quote id="epigraph1" content-type="epigraph"><p>El río no vuelve.</p><attrib>— Ana Pérez, <italic>Orillas</italic></attrib></disp-quote><p>Texto</p>',
		xml($convert($p($r('El río no vuelve.'), 'Ep') . $p($r('— Ana Pérez, ') . $r('Orillas', '<w:i/>'), 'Ep') . $p($r('Texto'), 'Normal'))),
	],
	'author after a line break' => fn () => [
		'<disp-quote id="epigraph1" content-type="epigraph"><p>Verso uno</p><p>verso dos</p><attrib>– Ana Pérez</attrib></disp-quote>',
		xml($convert($p($r('Verso uno') . $br . $r('verso dos') . $br . $r('– Ana Pérez'), 'Ep'))),
	],
	'two epigraphs in a row, and one after a heading' => fn () => [
		'3|epigraph1|epigraph2|epigraph3|1',
		(function () use ($convert, $p, $r) {
			$xpath = new DOMXPath($jats = $convert($p($r('A'), 'Ep') . $p($r('— X'), 'Ep') . $p($r('B'), 'Ep') . $p($r('Título'), 'T') . $p($r('C'), 'Ep')));
			return $xpath->evaluate('string(count(//disp-quote))') . '|' . xml($jats, '//disp-quote/@id') . '|' . $xpath->evaluate('string(count(//sec/disp-quote))');
		})(),
	],
	'a dialogue that starts with a dash is not an author' => fn () => ['<disp-quote><p>—Hola</p></disp-quote>', xml($convert($p($r('—Hola'), 'Cita')))],
	'empty paragraphs with the style' => fn () => ['<p>A</p>', xml($convert($p($r('A')) . $p('', 'Cita')))],
	'line breaks and tabs separate words' => fn () => ['<p>uno dos tres auto-cita</p>', xml($convert($p('<w:r><w:t>uno</w:t><w:br/><w:t>dos</w:t><w:tab/><w:t>tres</w:t></w:r>' . $r(' auto') . '<w:r><w:noBreakHyphen/><w:t>cita</w:t></w:r>')))],
	'alternative text of an image' => fn () => ['Mapa del arroyo con 3 sitios', xml($convert($p($image('Mapa del arroyo  con 3 sitios', 'foto.png'))), '//graphic/alt-text')],
	'alternative text that nobody wrote' => fn () => ['', xml($convert($p($image('Gráfico, Gráfico de barras Descripción generada automáticamente')) . $p($image('C:\\fotos\\a.png')) . $p($image('image1.jpeg'))), '//alt-text')],
	'text in the paragraph of an image' => fn () => ['<fig id="fig1"><graphic mimetype="image" mime-subtype="png" xlink:href="image1.png"/></fig><p>Texto del párrafo</p>', xml($convert($p($image('') . $r('Texto del párrafo'))))],
	'caption in the paragraph of an image' => fn () => ['Figura 1. Sitios', xml($convert($p($image('') . $r('Figura 1. Sitios'), 'C')), '//caption/title')],
];
