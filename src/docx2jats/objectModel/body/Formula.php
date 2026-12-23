<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/Formula.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief equation of Word: m:oMath, in the line of the text or in its own line (inside m:oMathPara)
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;
use docx2jats\OmmlToTex;

class Formula extends DataObject {

	private $tex;
	private $label;
	private $isBlock;
	private $formulaId = 0;
	private $bookmarkIds = array();

	public function __construct(\DOMElement $domElement, Document $ownerDocument, DataObject $parent = null) {
		parent::__construct($domElement, $ownerDocument, $parent);
		[$this->tex, $this->label] = OmmlToTex::convert($domElement);
		$this->isBlock = $domElement->parentNode->localName === 'oMathPara';
	}

	public function getContent(): string {
		return $this->tex;
	}

	public function getLabel(): ?string {
		return $this->label;
	}

	public function setLabel(string $label): void {
		$this->label = $label;
	}

	/**
	 * Number of an equation: "(1)", "1", "(2.3a)", "(A.1)", "Ec. 4", "Ecuación (4)"; null if the text is not one
	 */
	public static function parseLabel(string $text): ?string {
		$text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
		$pattern = '/^((Ecuaci[oó]n|Equation|Equaç[aã]o|Ec\.?|Eq\.?)\s*)?([(\[]\s*[A-Z]?[.\-]?\d+([.\-]\d+)*\s*[a-z]?\s*[)\]]|\d+([.\-]\d+)*[a-z]?)$/iu';
		return preg_match($pattern, $text) ? $text : null;
	}

	/** Whether Word shows it in its own line */
	public function isBlock(): bool {
		return $this->isBlock;
	}

	public function setId(int $id): void {
		$this->formulaId = $id;
	}

	public function getId(): int {
		return $this->formulaId;
	}

	/** Names of the bookmarks of its number, used by the cross-references */
	public function setBookmarkIds(array $names): void {
		$this->bookmarkIds = $names;
	}

	public function getBookmarkIds(): array {
		return $this->bookmarkIds;
	}
}
