<?php
/**
 * @file tests/DocxBuilder.php
 *
 * @brief builds minimal DOCX files for the tests and converts them
 */

require_once __DIR__ . '/../vendor/autoload.php';

class DocxBuilder {
	private const NS = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" ' .
		'xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math" ' .
		'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" ' .
		'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" ' .
		'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" ' .
		'xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture" ' .
		'xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006" ' .
		'xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape"';

	/** @var array other parts: 'footnotes' | 'endnotes' | 'styles' => inner XML, 'rels', 'footnotes.rels', 'endnotes.rels' => relationships,
	 * 'sources' => inner XML of the sources of Word, 'properties' => custom properties, name => value */
	private $parts;
	private $body;

	public function __construct(string $body, array $parts = []) {
		$this->body = $body;
		$this->parts = $parts;
	}

	/** Text run */
	public static function r(string $text, string $properties = ''): string {
		return '<w:r>' . ($properties ? "<w:rPr>$properties</w:rPr>" : '') .
			'<w:t xml:space="preserve">' . htmlspecialchars($text) . '</w:t></w:r>';
	}

	/** Paragraph; $content is XML */
	public static function p(string $content, string $style = '', string $properties = ''): string {
		$style = $style ? "<w:pStyle w:val=\"$style\"/>" : '';
		return "<w:p><w:pPr>$style$properties</w:pPr>$content</w:p>";
	}

	public function save(string $path): void {
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		$type = 'application/vnd.openxmlformats-officedocument.wordprocessingml.';
		$overrides = "<Override PartName=\"/word/document.xml\" ContentType=\"{$type}document.main+xml\"/>" .
			"<Override PartName=\"/word/styles.xml\" ContentType=\"{$type}styles+xml\"/>";
		foreach (['footnotes', 'endnotes'] as $part) {
			if (!isset($this->parts[$part])) continue;
			$overrides .= "<Override PartName=\"/word/$part.xml\" ContentType=\"{$type}$part+xml\"/>";
			$zip->addFromString("word/$part.xml", "<w:$part " . self::NS . ">{$this->parts[$part]}</w:$part>");
		}
		if (isset($this->parts['sources'])) {
			$zip->addFromString('customXml/item1.xml', '<b:Sources xmlns:b="http://schemas.openxmlformats.org/officeDocument/2006/bibliography">' . $this->parts['sources'] . '</b:Sources>');
		}
		if (isset($this->parts['properties'])) {
			$overrides .= '<Override PartName="/docProps/custom.xml" ContentType="application/vnd.openxmlformats-officedocument.custom-properties+xml"/>';
			$properties = '';
			foreach ($this->parts['properties'] as $name => $value) $properties .= "<property name=\"$name\"><vt:lpwstr>" . htmlspecialchars($value) . '</vt:lpwstr></property>';
			$zip->addFromString('docProps/custom.xml', '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/custom-properties" ' .
				'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">' . $properties . '</Properties>');
		}
		$zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
			'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
			'<Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>' . $overrides . '</Types>');
		$rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
		$zip->addFromString('_rels/.rels', $rels . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
		$zip->addFromString('word/_rels/document.xml.rels', $rels . ($this->parts['rels'] ?? '') . '</Relationships>');
		foreach (['footnotes', 'endnotes'] as $part) {
			if (isset($this->parts["$part.rels"])) $zip->addFromString("word/_rels/$part.xml.rels", $rels . $this->parts["$part.rels"] . '</Relationships>');
		}
		$zip->addFromString('word/styles.xml', '<w:styles ' . self::NS . '>' . ($this->parts['styles'] ?? '') . '</w:styles>');
		$zip->addFromString('word/document.xml', '<w:document ' . self::NS . '><w:body>' . $this->body . '</w:body></w:document>');
		$zip->close();
	}

	/** Convert the DOCX and return the JATS */
	public function convert(): DOMDocument {
		$docx = tempnam(sys_get_temp_dir(), 'docx');
		$this->save($docx);
		try {
			$jats = new docx2jats\jats\Document(new docx2jats\DOCXArchive($docx));
			$result = new DOMDocument();
			$result->loadXML($jats->saveXML());
			return $result;
		} finally {
			unlink($docx);
		}
	}
}
