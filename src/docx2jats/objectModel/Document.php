<?php namespace docx2jats\objectModel;

/**
 * @file src/docx2jats/objectModel/Document.php
 *
 * Copyright (c) 2018-2020 Vitalii Bezsheiko
 * Distributed under the GNU GPL v3.
 *
 * @brief representation of an article; extracts all main elements from DOCX document.xml
 */

use docx2jats\jats\Figure;
use docx2jats\OmmlToTex;
use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\body\Par;
use docx2jats\objectModel\body\Table;
use docx2jats\objectModel\body\Image;
use docx2jats\objectModel\body\Reference;
use docx2jats\objectModel\body\Formula;
use docx2jats\objectModel\body\Note;
use docx2jats\objectModel\body\Quote;

class Document {
	const SECT_NESTED_LEVEL_LIMIT = 5; // limit the number of possible levels for sections

	// Represent styling for OOXMl structure elements
	const DOCX_STYLES_PARAGRAPH = "paragraph";
	const DOCX_STYLES_CHARACTER = "character";
	const DOCX_STYLES_NUMBERING = "numbering";
	const DOCX_STYLES_TABLE = "table";

	static $xpath;
	private $content;
	private static $minimalHeadingLevel;

	/* @var $relationships \DOMDocument contains relationships between document elements, e.g. the link and its target */
	private $relationships;
	static $relationshipsXpath;

	/* @var $styles \DOMDocument represents document styles, e.g., paragraphs or lists styling */
	private $styles;
	static $stylesXpath;

	/* @var $numbering \DOMDocument represents info about list/heading level and style */
	private $numbering;
	static $numberingXpath;

	/**
	 * @var $docPropsCustom \DOMDocument represents custom properties of the document,
	 * e.g., Mendeley plugin for LibreOffice Writer exports CSL in this file
	 */
	private $docPropsCustom;
	static $docPropsCustomXpath;

	private $references = array();
	private $refCount = 0;

	// Set unique IDs for tables and figure in order of appearance
	private $currentFigureId = 1;
	private $currentTableId = 1;
	private $currentFormulaId = 1;
	private $currentEpigraphId = 1;

	/** @var int fields open inside the bibliography of a reference manager, itself included */
	private $bibliographyDepth = 0;

	/** @var Note[] footnotes and endnotes, in the order of their marks in the text */
	private $notes = array();

	/**
	 * @var $parsHaveBookmarks array
	 * @brief Key numbers of paragraphs that contain bookmarks inside the content
	 * is used to speed up a search
	 */
	private $elsHavefldCharRefs = array();
	private $elsAreTables = array();
	private $elsAreFigures = array();
	private $elsAreFormulas = array();

	/**
	 * @var array bookmark id => name
	 */
	public $bookMarks = array();

	public function __construct(array $params) {
		if (array_key_exists("partRelationships", $params)) {
			$this->relationships = $params["partRelationships"];
			self::$relationshipsXpath = new \DOMXPath($this->relationships);
		}

		if (array_key_exists("styles", $params)) {
			$this->styles = $params["styles"];
			self::$stylesXpath = new \DOMXPath($this->styles);
		}

		if (array_key_exists("numbering", $params)) {
			$this->numbering = $params["numbering"];
			self::$numberingXpath = new \DOMXPath($this->numbering);
		}

		if (array_key_exists("docPropsCustom", $params)) {
			$this->docPropsCustom = $params["docPropsCustom"];
			self::$docPropsCustomXpath = new \DOMXPath($this->docPropsCustom);
		}

		self::$xpath = new \DOMXPath($params["ooxmlDocument"]);
		self::$xpath->registerNamespace("m", OmmlToTex::M_NS);
		$this->findBookmarks();

		$childNodes = self::$xpath->query("//w:body/child::node()");

		$content = array();
		$unUsedCaption = null;
		foreach ($childNodes as $key => $childNode) {
			// Assign block elements, i.e., Figures, Tables, Paragraphs, depending on the context
			switch ($childNode->nodeName) {
				case "w:p":
					if ($this->isInBibliographyField($childNode)) {
						$this->addBibliographyEntry($childNode);
						break;
					}
					/**
					 * TODO add support for other drawings type, e.g., c:chart
					 * Figures are contained inside paragraphs, particularly - in text runs;
					 * there may be several images each inside own text run.
					 * In addition, LibreOffice Writer's DOCX export includes 2 duplicates of drawings for compatibility reasons
					 */
					if ($this->isDrawing($childNode)) {
						$drawingEls = null;
						$textRuns = self::$xpath->query('w:r', $childNode);
						foreach ($textRuns as $textRun) {
							// Retrieve only first one (LibreOffice Writer duplicates with a fallback option
							$checkDrawingEl = self::$xpath->query('.//w:drawing[1]', $textRun)[0];
							if ($checkDrawingEl) $drawingEls[] = $checkDrawingEl;
						}
						if (empty($drawingEls)) break;

						foreach ($drawingEls as $drawingEl) {
							// check if contains image, charts aren't supported
							self::$xpath->registerNamespace("pic", "http://schemas.openxmlformats.org/drawingml/2006/picture");
							$imageNodes = self::$xpath->query(".//pic:pic", $drawingEl);
							if ($imageNodes->length === 0) break;

							$figure = new Image($drawingEl, $this);
							$content[] = $figure;

							// Get coordinates for this figure
							$this->elsAreFigures[] = count($content) - 1;

							// Set unique ID
							$figure->setFigureId($this->currentFigureId++);

							// Set caption if exists
							if ($unUsedCaption) {
								$figure->setCaption($unUsedCaption);
								$unUsedCaption = null;
							}
						}

						// The paragraph where an image is anchored may have text too
						if (isset($figure) && $this->isCaption($childNode)) {
							$figure->setCaption($childNode);
						} else {
							$par = new Par($childNode, $this);
							if (trim($par->toString()) !== '') $this->addParagraph($par, $content);
						}
						unset($figure);

					} elseif ($this->isCaption($childNode)) {
						// Check if previous node is drawing or table
						if (!empty($content)) { // may be empty if caption is the first element
							$prevObject =& $content[array_key_last($content)];
						}

						if (isset($prevObject) && (get_class($prevObject) === 'docx2jats\objectModel\body\Table' || get_class($prevObject) === 'docx2jats\objectModel\body\Image')) {
							$prevObject->setCaption($childNode);
						} else {
							$unUsedCaption = $childNode;
							// The caption goes before its table: so do the numbers of its notes
							foreach (self::$xpath->query('w:r/w:footnoteReference|w:r/w:endnoteReference', $childNode) as $reference) $this->getNote($reference);
						}
					} elseif ($quoteType = $this->getQuoteType($childNode)) {
						$isEpigraph = $quoteType === 'epigraph';
						$quote = $content ? end($content) : null;
						if (!$quote instanceof Quote || $quote->isEpigraph() !== $isEpigraph || $quote->isComplete()) $quote = null;
						foreach ($this->splitLines($childNode) as $line) {
							$par = new Par($line, $this);
							if ($par->isEmpty()) continue;
							if (!$quote) {
								$quote = new Quote($childNode, $this, $isEpigraph);
								if ($isEpigraph) $quote->setId($this->currentEpigraphId++);
								$content[] = $quote;
							}
							$quote->add($par);
							if ($par->fldCharRefPos) $this->elsHavefldCharRefs[] = $par;
						}
					} else {
						$par = new Par($childNode, $this);
						if (in_array(Par::DOCX_PAR_REF, $par->getType())) {
							if (!empty(trim($par->toString()))) {
								$reference = new Reference($par->toString());
								$this->addReference($reference);
							}
						} else {
							$this->addParagraph($par, $content);
						}
					}
					break;
				case "w:tbl":
					// An equation and its number are often aligned with a table of one row
					if ($formula = $this->getNumberedFormula($childNode)) {
						$this->addFormula($formula, $content);
						break;
					}
					$table = new Table($childNode, $this);
					$content[] = $table;
					$this->elsAreTables[] = count($content)-1;

					// Set unique ID
					$table->setTableId($this->currentTableId++);
					// Set caption if exists
					if ($unUsedCaption) {
						$table->setCaption($unUsedCaption);
						$unUsedCaption = null;
					}
					break;
			}
		}

		$this->removeCitedEntries();
		$this->content = $this->addSectionMarks($content);
		self::$minimalHeadingLevel = $this->minimalHeadingLevel();
		$this->setInternalRefs();
	}

	/**
	 * @return array
	 */
	public function getContent(): array {
		return $this->content;
	}

	private function minimalHeadingLevel(): int {
		$minimalNumber = 7;
		foreach ($this->content as $dataObject) {
			if (get_class($dataObject) === "docx2jats\objectModel\body\Par" && in_array(Par::DOCX_PAR_LIST, $dataObject->getType())) {
				$number = $dataObject->getHeadingLevel();
				if ($number && $number < $minimalNumber) {
					$minimalNumber = $number;
				}
			}
		}

		return $minimalNumber;
	}

	/**
	 * @return int
	 */
	public static function getMinimalHeadingLevel(): int {
		return self::$minimalHeadingLevel;
	}

	/**
	 * @param array $content
	 * @return array
	 * @brief set marks for the section, number in order and specific ID for nested sections
	 */
	private function addSectionMarks(array $content): array {

		$flatSectionId = 0; // simple section id
		$dimensions = array_fill(0, self::SECT_NESTED_LEVEL_LIMIT, 0); // contains dimensional section id
		foreach ($content as $key => $object) {
			if (get_class($object) === "docx2jats\objectModel\body\Par" && $object->getType() && $object->getHeadingLevel()) {
				$flatSectionId++;
				$dimensions = $this->extractSectionDimension($object, $dimensions);
			}

			$object->setDimensionalSectionId($dimensions);
			$object->setFlatSectionId($flatSectionId);
		}

		return $content;
	}

	/**
	 * @param $object Par
	 * @param array $dimensions
	 * @param int $n
	 * @return array
	 * @brief for internal use, defines dimensional section id for a given Par heading
	 */
	private function extractSectionDimension(Par $object, array $dimensions): array
	{
		$number = $object->getHeadingLevel() - 1;
		$dimensions[$number]++;
		while ($number < self::SECT_NESTED_LEVEL_LIMIT) {
			$number++;
			$dimensions[$number] = 0;
		}
		return $dimensions;
	}

	static function getRelationshipById(string $id): string {
		$element = self::$relationshipsXpath->query("//*[@Id='" .  $id ."']");
		$target = $element[0]->getAttribute("Target");
		return $target;
	}

	static function getElementStyling(string $constStyleType, string $id): ?string {
		/* @var $element \DOMElement */
		/* @var $name \DOMElement */
		if (self::$stylesXpath) {
			$element = self::$stylesXpath->query("/w:styles/w:style[@w:type='" . $constStyleType . "'][@w:styleId='" . $id . "']")[0];
			$name = self::$stylesXpath->query("w:name", $element)[0];
			return $name->getAttribute("w:val");
		} else {
			return null;
		}
	}

	static function getBuiltinStyle(string $constStyleType, string $id, array $builtinStyles): ?string {
		// Traverse the chain of styles to see if the named id style
		// inherits from one of the sought-for built-in styles and
		// return the one that matches.
		if (self::$stylesXpath) {
			do {
				$element = self::$stylesXpath->query("/w:styles/w:style[@w:type='" . $constStyleType . "'][@w:styleId='" . $id . "']")[0];

				$basedOn = self::$stylesXpath->query("w:basedOn", $element)[0];
				$id = $basedOn ? $basedOn->getAttribute("w:val") : null;

				$name = self::$stylesXpath->query("w:name", $element)[0];
				if (!$name) return null;
				$styleName = $name->getAttribute("w:val");

				if (in_array(strtolower($styleName), $builtinStyles)) return $styleName;
			} while($id);

			return null;
		} else {

			// Fall back on using the original id as if it were the name
			if (in_array($id, $builtinStyles)) return $id;
			else return null;
		}
	}


	private function addParagraph(Par $par, array &$content): void {
		foreach ($par->splitFormulas() as $block) {
			if ($block instanceof Formula) {
				$this->addFormula($block, $content);
				continue;
			}
			$content[] = $block;
			if ($block->hasBookmarks || $block->fldCharRefPos) {
				$this->elsHavefldCharRefs[] = $block;
			}
		}
	}

	/**
	 * @return string|null 'epigraph' or 'quote' if the paragraph has a style of quotation, see Quote
	 */
	private function getQuoteType(\DOMElement $par): ?string {
		$style = self::$xpath->query('w:pPr/w:pStyle/@w:val', $par)[0];
		if (!$style) return null;
		if (self::getBuiltinStyle(self::DOCX_STYLES_PARAGRAPH, $style->nodeValue, Quote::EPIGRAPH_STYLES)) return 'epigraph';
		if (self::getBuiltinStyle(self::DOCX_STYLES_PARAGRAPH, $style->nodeValue, Quote::QUOTE_STYLES)) return 'quote';
		return null;
	}

	/**
	 * Split a paragraph at its line breaks (Shift+Enter), used in quotations for the verses and the author
	 *
	 * @return \DOMElement[]
	 */
	private function splitLines(\DOMElement $par): array {
		$isBreak = fn ($node) => $node->nodeName === 'w:br' && !in_array($node->getAttribute('w:type'), ['page', 'column'], true);
		if (!array_filter(iterator_to_array(self::$xpath->query('w:r/w:br', $par)), $isBreak)) return [$par];

		$lines = [];
		$newLine = function () use (&$lines, $par) {
			$line = $par->cloneNode(false);
			if ($properties = self::$xpath->query('w:pPr', $par)[0]) $line->appendChild($properties->cloneNode(true));
			$par->parentNode->insertBefore($line, $par);
			$lines[] = $line;
			return $line;
		};
		$line = $newLine();
		foreach (iterator_to_array($par->childNodes) as $child) {
			if ($child->nodeName === 'w:pPr') continue;
			if ($child->nodeName !== 'w:r') {
				$line->appendChild($child->cloneNode(true));
				continue;
			}
			$newRun = function () use ($child, &$line) {
				$run = $child->cloneNode(false);
				if ($properties = self::$xpath->query('w:rPr', $child)[0]) $run->appendChild($properties->cloneNode(true));
				return $line->appendChild($run);
			};
			$run = $newRun();
			foreach (iterator_to_array($child->childNodes) as $item) {
				if ($item->nodeName === 'w:rPr') continue;
				if ($item instanceof \DOMElement && $isBreak($item)) {
					$line = $newLine();
					$run = $newRun();
				} else {
					$run->appendChild($item->cloneNode(true));
				}
			}
		}
		return $lines;
	}

	/**
	 * @param \DOMElement $reference w:footnoteReference or w:endnoteReference
	 */
	public function getNote(\DOMElement $reference): ?Note {
		$name = $reference->localName === 'endnoteReference' ? 'endnote' : 'footnote';
		$id = $reference->getAttribute('w:id');
		if (!isset($this->notes["$name $id"])) {
			$node = self::$xpath->query("/w:document/w:{$name}s/w:{$name}[@w:id='$id']")[0];
			if (!$node) return null;
			$note = new Note($node, $this, count($this->notes) + 1);
			$this->notes["$name $id"] = $note;
			$note->parse();
			foreach ($note->getContent() as $par) {
				if ($par->fldCharRefPos) $this->elsHavefldCharRefs[] = $par;
			}
		}
		return $this->notes["$name $id"];
	}

	/** @return Note[] */
	public function getNotes(): array {
		return array_values($this->notes);
	}

	private function addFormula(Formula $formula, array &$content): void {
		$formula->setId($this->currentFormulaId++);
		$content[] = $formula;
		$this->elsAreFormulas[] = count($content)-1;
	}

	/**
	 * The equation of a table of one row that only has one equation and, optionally, its number
	 */
	private function getNumberedFormula(\DOMElement $table): ?Formula {
		if (self::$xpath->query('w:tr', $table)->length !== 1) return null;
		$math = self::$xpath->query('.//m:oMath', $table);
		if ($math->length !== 1 || self::$xpath->query('.//w:drawing|.//w:object|.//w:pict', $table)->length) return null;

		$rest = '';
		foreach (self::$xpath->query('.//w:t[not(ancestor::m:oMath)]', $table) as $text) $rest .= $text->nodeValue;
		$label = Formula::parseLabel($rest);
		if (trim($rest) !== '' && $label === null) return null;

		$formula = new Formula($math[0], $this);
		if ($formula->getContent() === '') return null;
		if ($label !== null) $formula->setLabel($label);
		$names = [];
		foreach (self::$xpath->query('.//w:bookmarkStart/@w:name', $table) as $name) $names[] = $name->nodeValue;
		$formula->setBookmarkIds($names);
		return $formula;
	}

	private function isDrawing($childNode): bool {
		$element = Document::$xpath->query("w:r//w:drawing", $childNode)[0];
		if ($element) return true;
		return false;
	}

	/**
	 * @param $childNode
	 * @return bool
	 * @brief determines if an element is caption
	 */
	function isCaption($childNode): bool {
		$elementStyle = Document::$xpath->query("w:pPr/w:pStyle/@w:val", $childNode)[0];
		if (is_null($elementStyle)) return false;

		if (Document::getBuiltinStyle(Document::DOCX_STYLES_PARAGRAPH, $elementStyle->nodeValue, Table::$caption)) {
			return true;
		}

		return false;
	}

	/**
	 * @param string $id
	 * @param string $lvl
	 * @return string|null
	 * @brief Find w:num element by value of m:val attribute; retrieve w:abstractNumId element's m:val value;
	 * Find w:abstractNum by a value of w:abstractNumId; retrieve the type of the list by the value of w:numFmt element under
	 * w:lvl element with a correspondent value (see $lvl parameter)
	 */
	static function getNumberingTypeById(string $id, string $lvl): ?string {
		if (!self::$numberingXpath) return null; // the numbering styles are missing.

		$abstractNumIdEl = self::$numberingXpath->query("//w:num[@w:numId='" . $id . "']/w:abstractNumId");
		if ($abstractNumIdEl->count() == 0) return null;

		$abstractNumId = $abstractNumIdEl[0]->getAttribute("w:val");

		$element = self::$numberingXpath->query("//*[@w:abstractNumId='" . $abstractNumId . "']");
		if ($element->count() == 0) return null;

		$level = self::$numberingXpath->query("w:lvl[@w:ilvl='" . $lvl . "']", $element[0]);
		if ($level->count() == 0) return null;

		$type = self::$numberingXpath->query("w:numFmt/@w:val", $level[0]);
		if ($type->count() == 0) return null;

		return $type[0]->nodeValue;
	}

	/**
	 * Whether the paragraph is part of the bibliography inserted by Zotero, Mendeley or Word: a field that
	 * starts in its first paragraph and ends in the last one
	 */
	private function isInBibliographyField(\DOMElement $paragraph): bool {
		$isInside = $this->bibliographyDepth > 0;
		$instruction = '';
		foreach (self::$xpath->query('.//w:fldChar|.//w:instrText', $paragraph) as $node) {
			$type = $node->getAttribute('w:fldCharType');
			if ($node->localName === 'instrText') {
				$instruction .= $node->nodeValue;
				if ($this->bibliographyDepth === 0 && preg_match('/CSL_BIBLIOGRAPHY|^\s*BIBLIOGRAPHY\b/', $instruction)) {
					// Without its end, the rest of the document would be taken as references
					$starts = self::$xpath->evaluate('count(following::w:fldChar[@w:fldCharType="begin"])', $node);
					$ends = self::$xpath->evaluate('count(following::w:fldChar[@w:fldCharType="end"])', $node);
					if ($ends <= $starts) continue;
					$this->bibliographyDepth = 1;
					$isInside = true;
				}
			} elseif ($type === 'begin') {
				$instruction = '';
				if ($this->bibliographyDepth > 0) $this->bibliographyDepth++;
			} elseif ($type === 'end' && $this->bibliographyDepth > 0) {
				$this->bibliographyDepth--;
			}
		}
		return $isInside;
	}

	private function addBibliographyEntry(\DOMElement $paragraph): void {
		$text = '';
		foreach (self::$xpath->query('.//w:t|.//w:r/w:tab|.//w:br|.//w:noBreakHyphen', $paragraph) as $node) {
			$text .= ['t' => $node->nodeValue, 'noBreakHyphen' => '-'][$node->localName] ?? "\t";
		}
		$text = preg_replace('/^\s*[\[(]?\d+[\])]?\.?\t/u', '', $text); // number of the entry
		$text = trim(preg_replace('/\s+/u', ' ', $text));
		if ($text !== '') $this->addReference(new Reference($text));
	}

	/**
	 * The works cited with Zotero, Mendeley or Word already have a reference, with the data of the citation:
	 * the entries of the bibliography that repeat them are removed. The others, not cited, are kept.
	 */
	private function removeCitedEntries(): void {
		$cited = array_filter($this->references, fn ($reference) => $reference->getCSL());
		foreach ($this->references as $id => $entry) {
			if ($entry->getCSL()) continue;
			foreach ($cited as $reference) {
				if ($reference->isDescribedBy($entry->getRawReference())) {
					unset($this->references[$id]);
					break;
				}
			}
		}
	}

	public function addReference(Reference $reference) {
		$this->refCount++;
		$reference->setId($this->refCount);
		$this->references[$this->refCount] = $reference;
	}

	public function getReferences() : array {
		return $this->references;
	}

	public function getLastReference() : ?Reference {
		$lastId = array_key_last($this->references);
		return $this->references[$lastId];
	}

	/**
	 * @brief iterate through the content and establish internal links between element
	 * elsHaveBookmarks holds position in an array of each paragraph that includes a bookmark
	 * it's slightly faster than looping over the whole content
	 */
	private function setInternalRefs(): void {
		if (empty($this->elsHavefldCharRefs)) return;

		// Find and map tables' and figures' bookmarks
		$refTableMap = $this->getBookmarkCaptionMapping($this->elsAreTables);
		$refFigureMap = $this->getBookmarkCaptionMapping($this->elsAreFigures);
		$refFormulaMap = $this->getBookmarkCaptionMapping($this->elsAreFormulas);

		// Find bookmark refs
		foreach ($this->elsHavefldCharRefs as $par) { /* @var $par Par */
			foreach ($par->fldCharRefPos as $fieldKeyWithBookmark) {
				$field = $par->getContent()[$fieldKeyWithBookmark]; /* @var $field \docx2jats\objectModel\body\Field */

				// Set links to tables
				foreach ($refTableMap as $tableId => $tableRefs) {
					if (in_array($field->getFldCharRefId(), $tableRefs)) {
						$field->tableIdRef = $tableId;
					}
				}

				// Set links to Figures
				foreach ($refFigureMap as $figureId => $figureRefs) {
					if (in_array($field->getFldCharRefId(), $figureRefs)) {
						$field->figureIdRef = $figureId;
					}
				}

				// Set links to equations
				foreach ($refFormulaMap as $formulaId => $formulaRefs) {
					if (in_array($field->getFldCharRefId(), $formulaRefs)) {
						$field->formulaIdRef = $formulaId;
					}
				}
			}
		}
	}

	/**
	 * @return array
	 * @brief (or not so brief) Map OOXML bookmark refs inside tables and figures with correspondent table/figure IDs.
	 * In OOXML those bookmarks are stored inside captions
	 * This is used to set right link to these objects from the text
	 * Keep in mind that bookmarks also may be stored in an external file, e.g., Mendeley plugin for LibreOffice Writer
	 * stores links to references this way
	 */
	function getBookmarkCaptionMapping(array $keysInContent): array {
		$refMap = [];
		foreach ($keysInContent as $tableKey) {
			$table = $this->content[$tableKey]; /* @var $table Table|Image */
			if (empty($table->getBookmarkIds())) continue;
			$refMap[$table->getId()] = $table->getBookmarkIds();
		}

		return $refMap;
	}

	/**
	 * Find and retrieve id and name from all bookmarks in the main document part
	 */
	private function findBookmarks(): void {
		$bookmarkEls = self::$xpath->query('//w:bookmarkStart');
		foreach ($bookmarkEls as $bookmarkEl) {
			$this->bookMarks[$bookmarkEl->getAttribute('w:id')] = $bookmarkEl->getAttribute('w:name');
		}
	}

	public function docPropsCustom() {
		return $this->docPropsCustom;
	}
}
