<?php namespace docx2jats\jats;

/**
 * @file src/docx2jats/jats/Formula.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief JATS formulas: <inline-formula> and <disp-formula>, with the equation in TeX
 */

use docx2jats\objectModel\body\Formula as FormulaObject;

class Formula {
	const JATS_FORMULA_ID_PREFIX = 'eq';

	public static function createInline(\DOMDocument $document, FormulaObject $formula): \DOMElement {
		$element = $document->createElement('inline-formula');
		$element->appendChild(self::createTex($document, $formula));
		return $element;
	}

	public static function createDisplay(\DOMDocument $document, FormulaObject $formula): \DOMElement {
		$element = $document->createElement('disp-formula');
		$element->setAttribute('id', self::JATS_FORMULA_ID_PREFIX . $formula->getId());
		if ($formula->getLabel()) {
			$label = $document->createElement('label');
			$label->appendChild($document->createTextNode($formula->getLabel()));
			$element->appendChild($label);
		}
		$element->appendChild(self::createTex($document, $formula));
		return $element;
	}

	private static function createTex(\DOMDocument $document, FormulaObject $formula): \DOMElement {
		$tex = $document->createElement('tex-math');
		$tex->appendChild($document->createTextNode($formula->getContent()));
		return $tex;
	}
}
