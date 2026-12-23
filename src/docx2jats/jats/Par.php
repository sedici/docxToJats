<?php namespace docx2jats\jats;

/**
 * @file src/docx2jats/jats/Row.php
 *
 * Copyright (c) 2018-2020 Vitalii Bezsheiko
 * Distributed under the GNU GPL v3.
 *
 * @brief represent JATS XML paragraph; can't be nested. To be included into body, sections, lists and table cells.
 */

use docx2jats\objectModel\body\Field;
use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\body\Formula as FormulaObject;
use docx2jats\objectModel\body\NoteReference;
use docx2jats\jats\Text as JatsText;

class Par extends Element {

	public function __construct(DataObject $dataObject) {
		parent::__construct($dataObject);
	}

	public function setContent() {
		$prevTextRefs = [];
		$openParentheses = 0;
		foreach ($this->getDataObject()->getContent() as $content) {
			if ($content instanceof FormulaObject) {
				$this->appendChild(Formula::createInline($this->ownerDocument, $content));
				$openParentheses = 0;
				$prevTextRefs = [];
			} elseif ($content instanceof NoteReference) {
				Note::appendReference($this, $content->getNote());
				$openParentheses = 0;
				$prevTextRefs = [];
			} elseif (get_class($content) === 'docx2jats\objectModel\body\Field') {
				// Write links to references from Zotero and Mendeley plugin for MS Word
				if ($content->getType() === Field::DOCX_FIELD_CSL) {
					$this->appendCitation(array_values($content->getRefIds()));
				}
				// Write links to table and figures
				elseif ($content->getType() === Field::DOCX_FIELD_BOOKMARK_REF && ($content->tableIdRef || $content->figureIdRef || $content->formulaIdRef)) {
					$refEl = $this->ownerDocument->createElement('xref');
					$this->appendChild($refEl);
					foreach ($content->getContent() as $text) { /* @var $text \docx2jats\objectModel\body\Text */
						JatsText::extractText($text, $refEl);
					}
					if ($tableIdRef = $content->tableIdRef) {
						$refEl->setAttribute('ref-type', 'table');
						$refEl->setAttribute('rid', Table::JATS_TABLE_ID_PREFIX . $tableIdRef);
					} elseif ($figureIdRef = $content->figureIdRef) {
						$refEl->setAttribute('ref-type', 'fig');
						$refEl->setAttribute('rid', Figure::JATS_FIGURE_ID_PREFIX . $figureIdRef);
					} elseif ($formulaIdRef = $content->formulaIdRef) {
						$refEl->setAttribute('ref-type', 'disp-formula');
						$refEl->setAttribute('rid', Formula::JATS_FORMULA_ID_PREFIX . $formulaIdRef);
					}
				}
				// Other fields (numbering, dates, references to other parts of the text...): their text
				else {
					foreach ($content->getContent() as $text) JatsText::extractText($text, $this);
				}
				$prevTextRefs = []; // restart track of refs from Mendeley LW plugin
			} else {
				// Write links to references from Mendeley plugin for LibreOffice Writer
				/* @var $content \docx2jats\objectModel\body\Text */
				if ($content->hasCSLRefs) {
					$currentRefs = $content->refIds;
					$newRefs = array_values(array_diff($currentRefs, $prevTextRefs));
					if (!empty($newRefs)) {
						$this->appendCitation($newRefs);
					}
					// The text of the citation is replaced by the xref; keep track of an opening
					// parenthesis whose closing one was left outside the citation bookmark ("(2" + ")")
					$text = $content->getContent();
					$openParentheses += substr_count($text, '(') - substr_count($text, ')');
					$prevTextRefs = $currentRefs;
				}
				// Write other text
				else {
					$lastNode = $this->lastChild;
					JatsText::extractText($content, $this);
					if ($openParentheses > 0) {
						$this->removeLeadingClosingParenthesis($lastNode);
					}
					$openParentheses = 0;
					$prevTextRefs = []; // restart track of refs from Mendeley LW plugin
				}
			}
		}
	}

	/**
	 * One <xref> per citation, pointing to all its references (rid="bib3 bib4 bib5").
	 * A citation of several references is then formatted as one, e.g. "(A, 2001; B, 2005)",
	 * instead of one citation per reference.
	 *
	 * @param array $ids reference ids in the document model
	 */
	private function appendCitation(array $ids): void {
		if (empty($ids)) return;
		$refEl = $this->ownerDocument->createElement('xref', implode(', ', $ids));
		$refEl->setAttribute('ref-type', 'bibr');
		$refEl->setAttribute('rid', implode(' ', array_map(fn($id) => Reference::JATS_REF_ID_PREFIX . $id, $ids)));
		$this->appendChild($refEl);
	}

	/**
	 * Remove the ")" that starts the text appended after $afterNode (the closing parenthesis of a
	 * Mendeley LibreOffice citation whose bookmark only covers "(2").
	 */
	private function removeLeadingClosingParenthesis(?\DOMNode $afterNode): void {
		$node = $afterNode ? $afterNode->nextSibling : $this->firstChild;
		while ($node) {
			$textNode = $node instanceof \DOMText ? $node : null;
			if (!$textNode && $node->hasChildNodes()) {
				$xpath = new \DOMXPath($this->ownerDocument);
				$textNode = $xpath->query('descendant::text()[1]', $node)->item(0);
			}
			if ($textNode) {
				if (str_starts_with($textNode->data, ')')) {
					$textNode->data = substr($textNode->data, 1);
				}
				return;
			}
			$node = $node->nextSibling;
		}
	}
}
