<?php namespace docx2jats\jats;

/**
* @file src/docx2jats/jats/Figure.php
*
* Copyright (c) 2018-2020 Vitalii Bezsheiko
* Distributed under the GNU GPL v3.
*
* @brief represent JATS XML image
*/

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\body\Image as FigureObject;

class Figure extends Element {
	const JATS_FIGURE_ID_PREFIX = 'fig';

	/* @var $dataObject FigureObject */
	var $figureObject;

	public function __construct(DataObject $dataObject) {
		parent::__construct($dataObject);

		$this->figureObject = $dataObject;
	}

	function setContent() {
		$dataObject = $this->getDataObject(); /* @var $dataObject \docx2jats\objectModel\body\Image */

		if ($dataObject->getId()) {
			$this->setAttribute('id', self::JATS_FIGURE_ID_PREFIX . $dataObject->getId());
		}

		if ($dataObject->getLabel()) {
			$this->appendChild($this->ownerDocument->createElement('label', $dataObject->getLabel()));
		}

		if ($dataObject->getTitle()) {
			$captionNode = $this->ownerDocument->createElement('caption');
			$this->appendChild($captionNode);
			$title = $this->ownerDocument->createElement('title', $dataObject->getTitle());
			// append citation if exists
			if ($dataObject->hasReferences()) {
				$refIds = array_values($dataObject->getRefIds());
				// One xref per citation, pointing to all its references
				$title->appendChild($this->ownerDocument->createTextNode(' '));
				$refEl = $this->ownerDocument->createElement('xref', implode(', ', $refIds));
				$refEl->setAttribute('ref-type', 'bibr');
				$refEl->setAttribute('rid', implode(' ', array_map(fn($id) => Reference::JATS_REF_ID_PREFIX . $id, $refIds)));
				$title->appendChild($refEl);
			}
			foreach ($dataObject->getNotes() as $note) Note::appendReference($title, $note);
			$captionNode->appendChild($title);
		}

		$figureNode = $this->ownerDocument->createElement('graphic');
		$this->appendChild($figureNode);

		$pathInfo = pathinfo($this->figureObject->getLink());

		$figureNode->setAttribute("mimetype", "image");

		switch ($pathInfo['extension']) {
			case "jpg":
			case "jpeg":
				$figureNode->setAttribute("mime-subtype", "jpeg");
				break;
			case "png":
				$figureNode->setAttribute("mime-subtype", "png");
				break;
		}

		$figureNode->setAttribute("xlink:href", $pathInfo['basename']);

		if (($altText = $dataObject->getAltText()) !== '') {
			$altNode = $this->ownerDocument->createElement('alt-text');
			$altNode->appendChild($this->ownerDocument->createTextNode($altText));
			$figureNode->appendChild($altNode);
		}
	}
}
