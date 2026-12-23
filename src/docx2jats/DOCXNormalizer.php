<?php namespace docx2jats;

/**
 * @file src/docx2jats/DOCXNormalizer.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief prepares the main part of a DOCX before it is read: accepts the tracked changes and opens the
 * containers (content controls, smart tags) that would hide the text inside them; see CitationNormalizer for the citations
 */

class DOCXNormalizer {

	private const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

	/** Property elements where w:ins, w:del... mark a change of the row or of the paragraph mark, and have no text */
	private const MARKER_PARENTS = ['rPr', 'trPr', 'numPr', 'tcPr', 'ctrlPr'];

	private $xpath;

	private function __construct(\DOMDocument $document) {
		$this->xpath = new \DOMXPath($document);
		$this->xpath->registerNamespace('w', self::W_NS);
	}

	/**
	 * @param array $properties custom properties of the document, name => value
	 */
	public static function normalize(\DOMDocument $document, WordSources $sources, array $properties = []): void {
		$normalizer = new self($document);
		$citations = new CitationNormalizer($document);
		$citations->convertMendeleyCite();
		$normalizer->openContainers();
		$normalizer->acceptChanges();
		$citations->convertWord($sources);
		$citations->convertBookmarkedBibliography($properties);
	}

	/**
	 * Same result as "Accept all changes" in Word: insertions and the destination of moves are kept;
	 * deletions and the origin of moves are removed.
	 */
	private function acceptChanges(): void {
		// Deleted rows and cells
		$this->remove('//w:tr[w:trPr/w:del]');
		$this->remove('//w:tc[w:tcPr/w:cellDel]');
		$this->remove('//w:tr[not(w:tc)]');
		$this->remove('//w:tbl[not(w:tr)]');

		// Deleted text. The markers inside the properties are read below
		$this->remove('//w:del[not(' . $this->isMarker() . ')] | //w:moveFrom[not(' . $this->isMarker() . ')]');

		// Deleted paragraph marks: the paragraph is joined to the next one, which keeps its own properties
		foreach (iterator_to_array($this->xpath->query('//w:p[w:pPr/w:rPr/w:del or w:pPr/w:rPr/w:moveFrom]')) as $par) {
			$this->joinToNext($par);
		}

		// Insertions
		$this->unwrap('//w:ins[not(' . $this->isMarker() . ')] | //w:moveTo[not(' . $this->isMarker() . ')]');

		$this->remove('//w:ins | //w:del | //w:moveTo | //w:moveFrom');
		// Previous formatting of the changed elements
		$this->remove('//w:rPrChange | //w:pPrChange | //w:tblPrChange | //w:trPrChange | //w:tcPrChange | //w:tblGridChange | //w:sectPrChange | //w:numberingChange');
	}

	/**
	 * Content controls and smart tags wrap paragraphs, runs, rows or cells. The automatic table of
	 * contents is also a content control: it is not part of the article.
	 */
	private function openContainers(): void {
		$this->remove('//w:sdt[w:sdtPr/w:docPartObj/w:docPartGallery[@w:val="Table of Contents"]]');
		// A placeholder ("Click here to enter text") is not text of the author
		$this->remove('//w:sdt[w:sdtPr/w:showingPlcHdr[not(@w:val) or (@w:val!="0" and @w:val!="false")]]/w:sdtContent//w:r');
		$this->remove('//w:sdt/w:sdtPr | //w:sdt/w:sdtEndPr | //w:smartTag/w:smartTagPr | //w:customXml/w:customXmlPr');
		$this->unwrap('//w:sdtContent | //w:sdt | //w:smartTag | //w:customXml');
	}

	private function isMarker(): string {
		return implode(' or ', array_map(fn ($name) => "parent::*[local-name()='$name']", self::MARKER_PARENTS));
	}

	private function joinToNext(\DOMElement $par): void {
		$content = [];
		foreach ($par->childNodes as $child) {
			if ($child instanceof \DOMElement && $child->localName !== 'pPr') $content[] = $child;
		}

		$next = $par->nextSibling;
		while ($next && !$next instanceof \DOMElement) $next = $next->nextSibling;

		if ($next && $next->localName === 'p' && $next->namespaceURI === self::W_NS) {
			$properties = $this->xpath->query('w:pPr', $next)->item(0);
			$before = $properties ? $properties->nextSibling : $next->firstChild;
			foreach ($content as $child) {
				$next->insertBefore($child, $before);
			}
			$par->parentNode->removeChild($par);
		} elseif (empty($content) && $this->xpath->query('../w:p', $par)->length > 1) {
			$par->parentNode->removeChild($par);
		}
	}

	private function remove(string $expression): void {
		foreach (iterator_to_array($this->xpath->query($expression)) as $node) {
			if ($node->parentNode) $node->parentNode->removeChild($node);
		}
	}

	private function unwrap(string $expression): void {
		foreach (iterator_to_array($this->xpath->query($expression)) as $node) {
			while ($node->firstChild) {
				$node->parentNode->insertBefore($node->firstChild, $node);
			}
			$node->parentNode->removeChild($node);
		}
	}
}
