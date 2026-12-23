<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/Quote.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief block quotation or epigraph: one or more consecutive paragraphs with a style of quotation
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;

class Quote extends DataObject {

	/** Names of the styles, in lower case; Word stores the names of its own styles in English */
	const EPIGRAPH_STYLES = ['epígrafe de apertura', 'epigrafe de apertura', 'epigraph'];
	const QUOTE_STYLES = ['quote', 'intense quote', 'quotations', 'quotation', 'block text', 'block quotation', 'cita', 'cita destacada', 'cita en bloque', 'cita larga', 'cita textual', 'citação'];

	private $isEpigraph;
	private $id = 0;
	/** @var Par[] */
	private $content = [];
	/** @var Par|null */
	private $attribution = null;

	public function __construct(\DOMElement $domElement, Document $ownerDocument, bool $isEpigraph) {
		parent::__construct($domElement, $ownerDocument);
		$this->isEpigraph = $isEpigraph;
	}

	public function isEpigraph(): bool {
		return $this->isEpigraph;
	}

	public function setId(int $id): void {
		$this->id = $id;
	}

	public function getId(): int {
		return $this->id;
	}

	/** The last paragraph is the author if it starts with a dash: "— Author, Work" */
	public function add(Par $par): void {
		if ($this->content && preg_match('/^\s*([—–―]|-\s)/u', $par->toString())) {
			$this->attribution = $par;
		} else {
			$this->content[] = $par;
		}
	}

	/** Nothing else belongs to the quotation after its author */
	public function isComplete(): bool {
		return $this->attribution !== null;
	}

	/** @return Par[] */
	public function getContent(): array {
		return $this->content;
	}

	public function getAttribution(): ?Par {
		return $this->attribution;
	}
}
