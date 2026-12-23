<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/Note.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief a footnote or endnote
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;

class Note extends DataObject {

	private $number;
	private $content = [];

	/** @param int $number position of the note in the article, footnotes and endnotes together */
	public function __construct(\DOMElement $domElement, Document $ownerDocument, int $number) {
		parent::__construct($domElement, $ownerDocument);
		$this->number = $number;
	}

	/** Not in the constructor: a note may contain a reference to another one */
	public function parse(): void {
		foreach ($this->getXpath()->query('.//w:p[not(ancestor::w:txbxContent)]', $this->getDomElement()) as $node) {
			$par = new Par($node, $this->getOwnerDocument(), $this);
			if (!$par->isEmpty()) $this->content[] = $par;
		}
	}

	public function getId(): int {
		return $this->number;
	}

	/** @return Par[] */
	public function getContent(): array {
		return $this->content;
	}
}
