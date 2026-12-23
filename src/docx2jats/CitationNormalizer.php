<?php namespace docx2jats;

/**
 * @file src/docx2jats/CitationNormalizer.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief Zotero and Mendeley Desktop keep the data of a citation, in CSL, in the instruction of a field. The other
 * tools are changed to that form before the document is read, so that all the citations follow the same path:
 * - Mendeley Cite: content controls with the data encoded in their tag
 * - Word: CITATION fields that point to the sources of the document
 * - Zotero and Mendeley in LibreOffice: the bibliography is a bookmark, with its data in the custom properties
 */

class CitationNormalizer {

	private const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	private const MENDELEY_CITATION = 'MENDELEY_CITATION_';
	private const MENDELEY_BIBLIOGRAPHY = 'MENDELEY_BIBLIOGRAPHY';
	private const BIBLIOGRAPHY = ' ADDIN CSL_BIBLIOGRAPHY ';

	private $document;
	private $xpath;

	public function __construct(\DOMDocument $document) {
		$this->document = $document;
		$this->xpath = new \DOMXPath($document);
		$this->xpath->registerNamespace('w', self::W_NS);
	}

	/** To be called while the document still has its content controls */
	public function convertMendeleyCite(): void {
		foreach (iterator_to_array($this->xpath->query('//w:sdt[w:sdtPr/w:tag[starts-with(@w:val, "MENDELEY_")]]')) as $control) {
			$tag = $this->xpath->evaluate('string(w:sdtPr/w:tag/@w:val)', $control);
			$content = $this->xpath->query('w:sdtContent', $control)->item(0);
			if (!$content) continue;
			if (str_starts_with($tag, self::MENDELEY_BIBLIOGRAPHY)) {
				$this->markBibliography($this->xpath->query('.//w:p', $content));
			} elseif (str_starts_with($tag, self::MENDELEY_CITATION) && $instruction = $this->decodeMendeley($tag)) {
				$this->replaceByField($content, $instruction);
			}
		}
	}

	/** To be called when the runs of the fields are siblings: without content controls nor tracked changes */
	public function convertWord(WordSources $sources): void {
		foreach (iterator_to_array($this->xpath->query('//w:fldSimple')) as $field) {
			if (!$items = $sources->getCited($field->getAttribute('w:instr'))) continue;
			$run = $this->createField($this->instruction($items), $this->textOf($field));
			$field->parentNode->replaceChild($run, $field);
		}

		foreach (iterator_to_array($this->xpath->query('//w:r[w:fldChar/@w:fldCharType="begin"]')) as $begin) {
			$nodes = [];
			for ($run = $begin; $run; $run = $run->nextSibling) {
				if (!$run instanceof \DOMElement) continue;
				if ($run !== $begin && $this->xpath->query('w:fldChar[@w:fldCharType="begin"]', $run)->length) break; // nested field
				array_push($nodes, ...$this->xpath->query('w:instrText', $run));
				if ($this->xpath->query('w:fldChar[@w:fldCharType!="begin"]', $run)->length) break;
			}
			$items = $sources->getCited(implode('', array_map(fn ($node) => $node->textContent, $nodes)));
			if (!$items) continue;
			foreach ($nodes as $i => $node) $node->textContent = $i ? '' : $this->instruction($items);
		}
	}

	/** @param array $properties custom properties of the document: name of the bookmark => data */
	public function convertBookmarkedBibliography(array $properties): void {
		foreach (iterator_to_array($this->xpath->query('//w:bookmarkStart')) as $start) {
			if (!str_contains($properties[$start->getAttribute('w:name')] ?? '', 'CSL_BIBLIOGRAPHY')) continue;
			$id = $start->getAttribute('w:id');
			$paragraphs = [];
			// Paragraphs with some text between both ends of the bookmark
			foreach ($this->xpath->query('ancestor::w:p[1] | following::w:p', $start) as $paragraph) {
				$end = $this->xpath->query(".//w:bookmarkEnd[@w:id='$id']", $paragraph)->item(0);
				if ($end && !$this->xpath->query('preceding-sibling::w:r', $end)->length) break;
				if ($this->xpath->query("preceding::w:bookmarkEnd[@w:id='$id']", $paragraph)->length) break;
				$paragraphs[] = $paragraph;
				if ($end) break;
			}
			if ($this->xpath->query("//w:bookmarkEnd[@w:id='$id']")->length) $this->markBibliography($paragraphs);
		}
	}

	private function decodeMendeley(string $tag): ?string {
		$position = strpos($tag, '_', strlen(self::MENDELEY_CITATION)); // after the version
		$data = $position ? json_decode((string) base64_decode(substr($tag, $position + 1))) : null;
		if (!$data instanceof \stdClass || empty($data->citationItems) || !is_array($data->citationItems)) return null;

		$items = [];
		foreach ($data->citationItems as $item) {
			if (!isset($item->id) || !($item->itemData ?? null) instanceof \stdClass) return null;
			$items[] = ['id' => $item->id, 'uris' => ['urn:uuid:' . $item->id], 'itemData' => $item->itemData];
		}
		return $this->instruction($items);
	}

	private function instruction(array $items): string {
		return ' ADDIN CSL_CITATION ' . json_encode(['properties' => new \stdClass(), 'citationItems' => $items], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/** The control may be inside a paragraph or, if the citation is alone in it, around the paragraph */
	private function replaceByField(\DOMElement $content, string $instruction): void {
		$paragraph = $this->xpath->query('.//w:p', $content)->item(0);
		$parent = $paragraph ?? $content;
		$field = $this->createField($instruction, $this->textOf($parent));
		foreach (iterator_to_array($parent->childNodes) as $child) {
			if (!$child instanceof \DOMElement || $child->localName !== 'pPr') $parent->removeChild($child);
		}
		$parent->appendChild($field);
	}

	/** @param iterable $paragraphs entries, which become the result of the field of the bibliography */
	private function markBibliography(iterable $paragraphs): void {
		$paragraphs = [...$paragraphs];
		if (!$paragraphs) return;
		$properties = $this->xpath->query('w:pPr', $paragraphs[0])->item(0);
		$start = $this->document->createDocumentFragment();
		$start->appendChild($this->createChar('begin'));
		$start->appendChild($this->createRun('instrText', self::BIBLIOGRAPHY));
		$start->appendChild($this->createChar('separate'));
		$paragraphs[0]->insertBefore($start, $properties ? $properties->nextSibling : $paragraphs[0]->firstChild);
		end($paragraphs)->appendChild($this->createChar('end'));
	}

	private function createField(string $instruction, string $text): \DOMDocumentFragment {
		$field = $this->document->createDocumentFragment();
		$field->appendChild($this->createChar('begin'));
		$field->appendChild($this->createRun('instrText', $instruction));
		$field->appendChild($this->createChar('separate'));
		$field->appendChild($this->createRun('t', $text));
		$field->appendChild($this->createChar('end'));
		return $field;
	}

	private function createChar(string $type): \DOMElement {
		$run = $this->document->createElementNS(self::W_NS, 'w:r');
		$char = $run->appendChild($this->document->createElementNS(self::W_NS, 'w:fldChar'));
		$char->setAttributeNS(self::W_NS, 'w:fldCharType', $type);
		return $run;
	}

	private function createRun(string $name, string $text): \DOMElement {
		$run = $this->document->createElementNS(self::W_NS, 'w:r');
		$run->appendChild($this->document->createElementNS(self::W_NS, "w:$name"))->appendChild($this->document->createTextNode($text));
		return $run;
	}

	private function textOf(\DOMElement $element): string {
		$text = '';
		foreach ($this->xpath->query('.//w:t', $element) as $node) $text .= $node->textContent;
		return $text;
	}
}
