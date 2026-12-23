<?php namespace docx2jats\jats;

/**
 * @file src/docx2jats/jats/Quote.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief <disp-quote> of a block quotation or of an epigraph (content-type="epigraph")
 */

use docx2jats\objectModel\body\Quote as QuoteObject;

class Quote {

	const JATS_EPIGRAPH_ID_PREFIX = 'epigraph';
	const CONTENT_TYPE_EPIGRAPH = 'epigraph';

	public static function append(\DOMElement $parent, QuoteObject $quote): void {
		$document = $parent->ownerDocument;
		$element = $parent->appendChild($document->createElement('disp-quote'));
		if ($quote->isEpigraph()) {
			$element->setAttribute('id', self::JATS_EPIGRAPH_ID_PREFIX . $quote->getId());
			$element->setAttribute('content-type', self::CONTENT_TYPE_EPIGRAPH);
		}
		foreach ($quote->getContent() as $content) {
			$par = new Par($content);
			$element->appendChild($par);
			$par->setContent();
		}
		if ($content = $quote->getAttribution()) {
			$par = new Par($content);
			$element->appendChild($par);
			$par->setContent();
			$attribution = $element->appendChild($document->createElement('attrib'));
			while ($par->firstChild) $attribution->appendChild($par->firstChild);
			$element->removeChild($par);
		}
	}
}
