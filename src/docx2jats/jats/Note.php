<?php namespace docx2jats\jats;

/**
 * @file src/docx2jats/jats/Note.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief footnotes and endnotes: their marks in the text and the fn-group of the back
 */

use docx2jats\objectModel\body\Note as NoteObject;

class Note {

	const JATS_NOTE_ID_PREFIX = 'fn';

	public static function appendReference(\DOMElement $parent, NoteObject $note): void {
		// A note that has nothing that can be converted is left out
		if (!$note->getContent()) return;
		$xref = $parent->ownerDocument->createElement('xref', (string) $note->getId());
		$xref->setAttribute('ref-type', 'fn');
		$xref->setAttribute('rid', self::JATS_NOTE_ID_PREFIX . $note->getId());
		$parent->appendChild($xref);
	}

	/** @param NoteObject[] $notes */
	public static function appendGroup(\DOMElement $back, array $notes): void {
		$notes = array_filter($notes, fn ($note) => !empty($note->getContent()));
		if (!$notes) return;
		$document = $back->ownerDocument;
		$group = $back->appendChild($document->createElement('fn-group'));
		foreach ($notes as $note) {
			$fn = $group->appendChild($document->createElement('fn'));
			$fn->setAttribute('fn-type', 'other');
			$fn->setAttribute('id', self::JATS_NOTE_ID_PREFIX . $note->getId());
			$fn->appendChild($document->createElement('label', (string) $note->getId()));
			foreach ($note->getContent() as $i => $content) {
				$par = new Par($content);
				$fn->appendChild($par);
				$par->setContent();
				// Word writes a space or a tab between the number of the note and its text
				if ($i !== 0) continue;
				for ($node = $par->firstChild; $node instanceof \DOMText; $node = $node->nextSibling) {
					$node->data = ltrim($node->data);
					if ($node->data !== '') break;
				}
			}
		}
	}
}
