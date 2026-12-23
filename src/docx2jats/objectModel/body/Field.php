<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/Field.php
 *
 * Copyright (c) 2018-2020 Vitalii Bezsheiko
 * Distributed under the GNU GPL v3.
 *
 * @brief represents special fields inside paragraphs that span across runs
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;

class Field extends DataObject {

	const DOCX_FIELD_CSL = 1; // Zotero/Mendeley JSON-CSL reference
	const DOCX_FIELD_BOOKMARK_REF = 2; // Internal OOXML reference to the bookmark
	/** @var $type int DOCX_FIELD... const */
	private $type = 0;
	private $isZoteroCSL = false;
	private $refIds = array();
	private $plainCit;

	private $content = array();
	private $rawRuns = array();
	/** @var array contains instructions to be processed as strings, e.g., CSL citations as a JSON string */
	private $instructions = array();
	private $fldCharRefId;

	/**
	 * @var $tableIdRef int
	 * @brief the reference to table that the field contains
	 * TODO check if may include several references at once
	 */
	public $tableIdRef = 0;

	/**
	 * @var $figureIdRef int
	 * @brief the reference to figure that the field contains
	 */
	public $figureIdRef = 0;

	/**
	 * @var $formulaIdRef int
	 * @brief the reference to an equation that the field contains
	 */
	public $formulaIdRef = 0;

	/**
	 * @param Par|InfoBlock $parent
	 */
	public function __construct(\DOMElement $domElement, Document $ownerDocument, DataObject $parent) {
		parent::__construct($domElement, $ownerDocument, $parent);
		$this->rawRuns[] = $domElement;
	}

	/**
	 * @return mixed
	 */
	public function getContent() {
		return $this->content;
	}

	static function complexFieldStarts(\DOMElement $domElement) {
		$fieldNode = Document::$xpath->query('w:fldChar', $domElement)[0];
		if ($fieldNode && $fieldNode->hasAttribute('w:fldCharType') && $fieldNode->getAttribute('w:fldCharType') === 'begin') {
			return true;
		}
		return false;
	}

	static function complexFieldLast(\DOMElement $domElement) {
		$fieldNode = Document::$xpath->query('w:fldChar', $domElement)[0];
		if ($fieldNode && $fieldNode->hasAttribute('w:fldCharType') && $fieldNode->getAttribute('w:fldCharType') === 'end') {
			return true;
		}
		return false;
	}

	public function addContent(\DOMElement $domElement) {
		$this->rawRuns[] = $domElement;
		if (self::complexFieldLast($domElement)) {
			$this->processRuns();
		}
	}

	/**
	 * @brief retrieve instructions and text for the field
	 */
	private function processRuns() {
		$resultText = false;
		$instruction = '';
		foreach ($this->rawRuns as $run) {
			$fieldNode = Document::$xpath->query('w:fldChar', $run)[0];
			if ($fieldNode && $fieldNode->hasAttribute('w:fldCharType') && $fieldNode->getAttribute('w:fldCharType') === 'separate') {
				$resultText = true;
			}

			if (!$resultText) {
				// Word may split a long instruction, such as the data of a citation, into several runs
				foreach (Document::$xpath->query('w:instrText', $run) as $instructionNode) {
					$instruction .= $instructionNode->nodeValue;
				}
			} else {
				$this->content[] = new Text($run, $this->getOwnerDocument());
			}
		}
		if ($instruction !== '') $this->processInstruction($instruction);
	}

	private function processInstruction(string $instruction): void {
		$this->instructions[] = $instruction;
		// Check if Zotero/Mendeley Citation
		if (strpos($instruction, 'CSL_CITATION') !== false) {
			$rawCSL = $this->extractRawCSL($instruction);
			$references = Reference::findRefsCSL($rawCSL);
			if (empty($references)) return; // unreadable data: the text of the citation is kept
			$this->type = self::DOCX_FIELD_CSL;
			$this->plainCit = Reference::findPlainCit($rawCSL);
			foreach ($references as $reference) {
				$reference->isZoteroCSL = $this->isZoteroCSL();
				if (!$ref = Reference::cslExists($reference, $this->getOwnerDocument())) {
					$this->getOwnerDocument()->addReference($reference);
					$this->refIds[] = $reference->getId();
				} else {
					$this->refIds[] = $ref->getId();
				}
			}
		}
		// Check if Link to the Bookmark (only Tables and Figures are supported)
		elseif (strpos($instruction, 'REF') !== false) {
			$this->getParent()->hasBookmarks = true;
			$this->type = self::DOCX_FIELD_BOOKMARK_REF;
			$this->fldCharRefId = $this->extractRefID($instruction);
		}
	}

	/**
	 * @return int
	 */
	public function getType(): int
	{
		return $this->type;
	}

	/**
	 * @param string $instruction
	 * @return string containing raw CSL
	 * @brief extract CSL as a string and determine its type (Zotero or Mendeley)
	 */
	private function extractRawCSL(string $instruction): string {
		list($instructionsRawPart, $rawCSL) = Reference::extractRawCSL($instruction);
		if (strpos($instructionsRawPart, 'ZOTERO_ITEM') !== false) {
			$this->isZoteroCSL = true;
		}
		return $rawCSL;
	}

	private function extractRefID(string $instruction) {
		$exploded = explode(' ', trim($instruction));
		foreach ($exploded as $key => $word) {
			if ($word == 'REF') {
				if (array_key_exists($key+1, $exploded)) {
					return $exploded[$key + 1];
				}
			}
		}
		return null;
	}

	public function getPlainCit() {
		return $this->plainCit;
	}

	public function getRefIds() {
		return $this->refIds;
	}

	/**
	 * @return bool
	 */
	public function isZoteroCSL(): bool {
		return $this->isZoteroCSL;
	}

	/**
	 * @return mixed
	 */
	public function getFldCharRefId() {
		if ($this->type === self::DOCX_FIELD_BOOKMARK_REF) {
			return $this->fldCharRefId;
		}

		return null;
	}
}
