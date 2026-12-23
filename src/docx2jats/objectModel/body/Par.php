<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/Par.php
 *
 * Copyright (c) 2018-2020 Vitalii Bezsheiko
 * Distributed under the GNU GPL v3.
 *
 * @brief represent paragraph in OOXML, includes: regular paragraph, lists, heading and other paragraph styles
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;

class Par extends DataObject {
	const DOCX_PAR_REGULAR = 1;
	const DOCX_PAR_HEADING = 2;
	const DOCX_PAR_LIST = 3;
	const DOCX_PAR_REF = 4;
	const DOCX_LIST_START = 'listStart';
	const DOCX_LIST_END = 'listEnd';
	const DOCX_LIST_HAS_SUBLIST = 'hasSublist';
	const DOCX_LIST_ITEM_ID = 'itemId';

	const DOCX_LIST_TYPE_UNORDERED = 1;
	const DOCX_LIST_TYPE_ORDERED = 2;

	private $type = array(); // const
	private $properties = array();
	private $text = array();
	public static $headings = array("heading", "heading 1", "heading 2", "heading 3", "heading 4", "heading 5", "heading 6", "title");
	public static $bibliography = array("bibliography");

	/* @var $headingLevel int */
	private $headingLevel;

	/* @var $numberingLevel int */
	private $numberingLevel;

	/* @var $numberingId int */
	private $numberingId;

	private $numberingItemProp = array();

	/* @var $numberingType int const DOCX_LIST_TYPE_ */
	private $numberingType;
	private $subNumberingType;

	/**
	 * @var $numberingUnorderedMarkers array
	 * @brief style markers for unordered lists according to OOXML specifications, see: http://officeopenxml.com/WPnumbering-numFmt.php
	 * Other markers are used for ordered lists
	 */
	// TODO should more detailed list styles be implemented?
	static $numberingUnorderedMarkers = array("bullet", "none", "");

	public $hasBookmarks = false;
	public $fldCharRefPos = array(); // position of bookmarks in the content

	public function __construct(\DOMElement $domElement, Document $ownerDocument, DataObject $parent = null) {
		parent::__construct($domElement, $ownerDocument, $parent);
		$this->defineType();
		$this->properties = $this->setProperties('w:pPr/child::node()');
		$this->text = $this->setContent('w:r|w:hyperlink|w:fldSimple|m:oMath|m:oMathPara/m:oMath');
		$this->type = $this->defineType();
		$this->headingLevel = $this->setHeadingLevel();
		$this->numberingLevel = $this->setNumberingLevel();
		$this->numberingId = $this->setNumberingId();
		$this->numberingItemProp = $this->setNumberingItemProp();
		$this->numberingType = $this->extractNumberingType();
	}

	/**
	 * @return array
	 */
	public function getProperties(): array {
		return $this->properties;
	}


	/**
	 * @return array
	 */
	public function getContent(): array {
		return $this->text;
	}

	/**
	 * @return array
	 */
	public function getType() {
		return $this->type;
	}

	/**
	 * @param string $xpathExpression
	 * @return array
	 * @brief Sets a content for the paragraph: text runs, links and complex fields
	 */
	protected function setContent(string $xpathExpression) {
		$content = array();
		$contentNodes = $this->getXpath()->query($xpathExpression, $this->getDomElement());
		$field = null;
		foreach ($contentNodes as $contentNode) {
			if ($contentNode->nodeName === "w:r") {
				// complex field or text run; complex field spans on several text runs
				if (!$field && Field::complexFieldStarts($contentNode)) {
					$field = new Field($contentNode, $this->getOwnerDocument(), $this);
					$content[] = $field;
				} elseif ($field && !Field::complexFieldLast($contentNode)) {
					$field->addContent($contentNode);
				} elseif ($field && Field::complexFieldLast($contentNode)) {
					$field->addContent($contentNode);

					// record a position of field with a bookmark in an array
					if ($field->getFldCharRefId()) $this->fldCharRefPos[] = count($content)-1;
					$field = null;
				} else {
					array_push($content, ...$this->readRun($contentNode));
				}
			} elseif ($contentNode->nodeName === "w:hyperlink") {
				$children = $this->getXpath()->query('child::node()', $contentNode);
				foreach ($children as $child) {
					$href = new Text($child, $this->getOwnerDocument());
					$href->addType($href::DOCX_TEXT_EXTLINK);
					$href->setLink();
					$content[] = $href;
				}
			} elseif ($contentNode->nodeName === "w:fldSimple") {
				// Field in one element, e.g. the number of an equation: its text is part of the paragraph
				foreach ($this->getXpath()->query('w:r', $contentNode) as $run) {
					$content[] = new Text($run, $this->getOwnerDocument());
				}
			} elseif (!$field && $contentNode->localName === 'oMath') {
				$formula = new Formula($contentNode, $this->getOwnerDocument(), $this);
				if ($formula->getContent() !== '') $content[] = $formula;
			}
		}

		return $content;
	}

	/**
	 * Split the paragraph at the equations that are in their own line, which are not part of a
	 * paragraph in JATS. An equation is in its own line if Word shows it that way or if there is
	 * nothing else in the paragraph but its number: "E = mc²    (1)".
	 *
	 * @return DataObject[] paragraphs and formulas, in order; only this paragraph if there is nothing to split
	 */
	public function splitFormulas(): array {
		$formulas = array_filter($this->text, fn ($item) => $item instanceof Formula);
		if (empty($formulas) || !in_array(self::DOCX_PAR_REGULAR, $this->type)) return [$this];

		$rest = '';
		foreach ($this->text as $item) {
			if (!$item instanceof Formula) $rest .= self::plainText($item);
		}
		$label = Formula::parseLabel($rest);
		$isAlone = trim($rest) === '' || $label !== null;
		if ($isAlone) {
			if ($label !== null) end($formulas)->setLabel($label);
			$this->setFormulaBookmarks(end($formulas));
			return array_values($formulas);
		}

		$blocks = [];
		$items = [];
		$flush = function () use (&$blocks, &$items) {
			$text = implode('', array_map(fn ($item) => $item instanceof Formula ? 'x' : self::plainText($item), $items));
			if (trim($text) !== '') {
				$par = clone $this;
				$par->text = $items;
				$par->fldCharRefPos = array_keys(array_filter($items, fn ($item) => $item instanceof Field && $item->getFldCharRefId()));
				$blocks[] = $par;
			}
			$items = [];
		};
		foreach ($this->text as $item) {
			if ($item instanceof Formula && $item->isBlock()) {
				$flush();
				$blocks[] = $item;
			} else {
				$items[] = $item;
			}
		}
		if (empty($blocks)) return [$this];
		$flush();
		return $blocks;
	}

	/** Text of a text run or field */
	private static function plainText($item): string {
		if ($item instanceof Field) {
			$text = '';
			foreach ($item->getContent() as $run) $text .= $run->getContent();
			// A citation has no text here, but it is content
			return $item->getType() === Field::DOCX_FIELD_CSL ? 'x' : $text;
		}
		return $item->getContent();
	}

	private function setFormulaBookmarks(Formula $formula): void {
		$names = [];
		foreach ($this->getXpath()->query('w:bookmarkStart/@w:name', $this->getDomElement()) as $name) $names[] = $name->nodeValue;
		$formula->setBookmarkIds($names);
	}

	/**
	 * @return array
	 */
	private function defineType() {
		$type = array();
		$styles = $this->getXpath()->query('w:pPr/w:pStyle/@w:val', $this->getDomElement());

		if ($this->isOnlyChildNode($styles) &&
			Document::getBuiltinStyle(Document::DOCX_STYLES_PARAGRAPH, $styles[0]->nodeValue, self::$bibliography)) {

			$type[] = self::DOCX_PAR_REF;
			return $type; // stop if reference
		}

		if ($this->isOnlyChildNode($styles) &&
			Document::getBuiltinStyle(Document::DOCX_STYLES_PARAGRAPH, $styles[0]->nodeValue, self::$headings)) {

			$type[] = self::DOCX_PAR_HEADING;
		}

		//w:numPr node can appear in lists, heading (heading level), text corrections -> with a child ins with the name of the editor, etc...
		$numberingNode = $this->getXpath()->query('w:pPr/w:numPr', $this->getDomElement());
		if ($this->isOnlyChildNode($numberingNode) && !in_array(self::DOCX_PAR_HEADING, $type)) { // do not include headings to lists

			// if w:ilvl is a child, in more other cases it would be a list
			// TODO should other algorithms for list detection be considered?
			$levelNode = $this->getXpath()->query('w:ilvl', $numberingNode[0]);
			if ($this->isOnlyChildNode($levelNode)) {
				$type[] = self::DOCX_PAR_LIST;
			}
		}

		if (empty($type)) {
			$type[] = self::DOCX_PAR_REGULAR;
		}

		return $type;
	}

	/**
	 * @return int $level
	 */
	private function setHeadingLevel() {
		$level = 0;
		$styleString = '';
		if (in_array(self::DOCX_PAR_HEADING, $this->type )) {
			$styles = $this->getXpath()->query('w:pPr/w:pStyle/@w:val', $this->getDomElement());
			$styleString = Document::getBuiltinStyle(Document::DOCX_STYLES_PARAGRAPH, $styles[0]->nodeValue, self::$headings);
		}

		// Not a heading if empty
		if (empty($styleString)) return $level;

		preg_match_all('/\d+/', $styleString, $matches);

		// Treat headings without a number as the 1st level headings
		if (empty($matches[0])) return $level+1;

		$level = intval(implode('', $matches[0]));

		return $level;
	}

	/**
	 * @return int
	 */
	public function getHeadingLevel(): int {
		return $this->headingLevel;
	}

	/**
	 * @return int
	 */
	private function setNumberingLevel(): int {
		$numberingLevel = 0;
		$numberString = '';
		if (in_array(self::DOCX_PAR_LIST, $this->type)) {
			$numberNode = $this->getXpath()->query('w:pPr/w:numPr/w:ilvl/@w:val', $this->getDomElement());
			if ($this->isOnlyChildNode($numberNode)) {
				$numberString = $numberNode[0]->nodeValue;
			}
		}

		if (empty($numberString)) return $numberingLevel;

		$numberingLevel = intval($numberString);

		return $numberingLevel;
	}

	/**
	 * @return int
	 */
	public function getNumberingLevel(): int {
		return $this->numberingLevel;
	}

	/**
	 * @return int
	 */
	private function setNumberingId(): int {
		$numberingId = 0;
		$numberString = '';
		if (in_array(self::DOCX_PAR_LIST, $this->type)) {
			$numberNode = $this->getXpath()->query('w:pPr/w:numPr/w:numId/@w:val', $this->getDomElement());
			if ($this->isOnlyChildNode($numberNode)) {
				$numberString = $numberNode[0]->nodeValue;
			}
		}

		if (empty($numberString)) return $numberingId;

		$numberingId = intval($numberString);

		return $numberingId;
	}


	/**
	 * @return int
	 */
	public function getNumberingId(): int {
		return $this->numberingId;
	}

	/**
	 * @return array
	 */
	private function setNumberingItemProp(): array {

		$propArray = array();
		$itemDimensionalId = array_fill(0, $this->getNumberingLevel()+1, 0);

		if (!in_array(self::DOCX_PAR_LIST, $this->getType())) return $propArray;

		$propArray = array(self::DOCX_LIST_START => false, self::DOCX_LIST_END => false, self::DOCX_LIST_HAS_SUBLIST => false, self::DOCX_LIST_ITEM_ID => $itemDimensionalId);

		$numberNode = $this->getXpath()->query('w:pPr/w:numPr/w:ilvl/@w:val', $this->getDomElement())[0];
		$number = intval($numberNode->nodeValue);

		// Properties based on the previous node's level
		$prevNumberNode = $this->getXpath()->query('preceding-sibling::w:p[1]/w:pPr/w:numPr/w:ilvl/@w:val', $this->getDomElement());
		if ($this->isOnlyChildNode($prevNumberNode)) {
			$prevNumber =  intval($prevNumberNode[0]->nodeValue);
			if ($prevNumber < $number) $propArray[self::DOCX_LIST_START] = true;
		} else {
			$propArray[self::DOCX_LIST_START] = true;
		}

		// Properties based on the following node's level
		$nextNumberNode = $this->getXpath()->query('following-sibling::w:p[1]/w:pPr/w:numPr/w:ilvl/@w:val', $this->getDomElement());
		if ($this->isOnlyChildNode($nextNumberNode)) {
			$nextNumber = intval($nextNumberNode[0]->nodeValue);
			if ($nextNumber < $number) $propArray[self::DOCX_LIST_END] = true;
			if ($nextNumber > $number) {
				$propArray[self::DOCX_LIST_HAS_SUBLIST] = true;
				$this->subNumberingType = $this->extractNumberingType($nextNumberNode[0]);
			}
		} else {
			$propArray[self::DOCX_LIST_END] = true;
		}

		// Determining dimensional ID based on Node's level and the number of preceding nodes on the same level and levels above

		$numberingLevel = $this->getNumberingLevel();
		while (!($numberingLevel < 0)) {
			$previousSiblingSameList = $this->getXpath()->query('preceding-sibling::w:p/w:pPr/w:numPr/w:numId[@w:val="' . $this->getNumberingId() . '"]', $this->getDomElement());
			$countSameLevel = 0;
			if (count($previousSiblingSameList) > 0) {
				foreach ($previousSiblingSameList as $sameListItem) {
					$previousSiblingSameId = $this->getXpath()->query('parent::w:numPr/w:ilvl[@w:val="' . $numberingLevel . '"]', $sameListItem);
					if ($this->isOnlyChildNode($previousSiblingSameId)) $countSameLevel++;
				}
			}

			$itemDimensionalId[$numberingLevel] = $countSameLevel;
			$numberingLevel--;
		}

		$propArray[self::DOCX_LIST_ITEM_ID] = $itemDimensionalId;

		return $propArray;
	}

	public function getNumberingItemProp() {
		return $this->numberingItemProp;
	}

	private function extractNumberingType($domElement = null): int {
		$numberingType = self::DOCX_LIST_TYPE_UNORDERED;
		$numberingPrNode = null;
		if ($domElement === null) $domElement = $this->getDomElement();
		if (in_array(self::DOCX_PAR_LIST, $this->type)) {
			$numberingPrNode = $this->getXpath()->query("w:pPr/w:numPr", $domElement);
		} else {
			// shouldn't be true; keeping if other algorithm for numbering detection would be used
			return $numberingType;
		}

		if ($numberingPrNode->count() == 0) return $numberingType;

		$lvl = $this->getXpath()->query("w:ilvl/@w:val", $numberingPrNode[0]);

		if ($lvl->count() == 0) return $numberingType;

		$id = $this->getXpath()->query("w:numId/@w:val", $numberingPrNode[0]);

		if ($id->count() == 0) return $numberingType;

		$type = Document::getNumberingTypeById($id[0]->nodeValue, $lvl[0]->nodeValue);

		if (!in_array($type, self::$numberingUnorderedMarkers)) $numberingType = self::DOCX_LIST_TYPE_ORDERED;

		return $numberingType;
	}

	/**
	 * @return int
	 */
	public function getNumberingType(): int {
		return $this->numberingType;
	}

	/**
	 * Text of a run and, if it has any, the mark of a note
	 */
	private function readRun(\DOMElement $run): array {
		$text = new Text($run, $this->getOwnerDocument());
		$reference = $this->getXpath()->query('w:footnoteReference|w:endnoteReference', $run)[0];
		$note = $reference ? $this->getOwnerDocument()->getNote($reference) : null;
		if (!$note) return [$text];
		$noteReference = new NoteReference($run, $this->getOwnerDocument(), $note, $this);
		// With a custom mark ("*") the text of the run is the mark: notes are numbered
		$hasCustomMark = in_array($reference->getAttribute('w:customMarkFollows'), ['1', 'true', 'on'], true);
		return $hasCustomMark || $text->getContent() === '' ? [$noteReference] : [$text, $noteReference];
	}

	/** Whether the paragraph has nothing to show */
	public function isEmpty(): bool {
		foreach ($this->text as $item) {
			if (trim(self::plainText($item)) !== '') return false;
		}
		return true;
	}

	public function toString(): string {
		$text = '';
		foreach ($this->getContent() as $content) {
			if (get_class($content) !== 'docx2jats\objectModel\body\Text') continue;
			$text .= $content->getContent();
		}
		return $text;
	}

	public function getSubNumberingType() {
		return $this->subNumberingType;
	}
}
