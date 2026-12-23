<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/NoteReference.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief the mark of a footnote or endnote in the text
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;

class NoteReference extends DataObject {

	private $note;

	public function __construct(\DOMElement $domElement, Document $ownerDocument, Note $note, ?DataObject $parent = null) {
		parent::__construct($domElement, $ownerDocument, $parent);
		$this->note = $note;
	}

	public function getNote(): Note {
		return $this->note;
	}

	/** The mark is content of the paragraph, but it has no text of its own */
	public function getContent(): string {
		return 'x';
	}
}
