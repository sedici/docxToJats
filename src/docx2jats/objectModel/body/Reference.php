<?php namespace docx2jats\objectModel\body;

use docx2jats\objectModel\Document;/**
 * @file src/docx2jats/objectModel/body/Field.php
 * Copyright (c) 2018-2020 Vitalii Bezsheiko
 * Distributed under the GNU GPL v3.
 * @brief represents special fields inside paragraphs that span across runs
 */

class Reference {

	private $rawReference;
	private $id;
	private $cslId;
	private $csl;
	public $isZoteroCSL = false;
	private $hasStructure = false;

	public function __construct(string $rawReference) {
		$this->rawReference = $rawReference;

		if ($csl = json_decode($rawReference)) {
			$this->csl = $csl;
			$this->hasStructure = true;
		}
	}

	/**
	 * @return int
	 */
	public function getCslId(): string
	{
		return $this->cslId;
	}

	/**
	 * @param string $instruction
	 * @return array [instructions command, CSL as a string]
	 */
	public static function extractRawCSL(string $instruction): array {
		$instruction = trim($instruction);
		$pos = strpos($instruction, '{');
		$instructionsRawPart = substr($instruction, 0, $pos);
		$rawCSL = substr($instruction, $pos);
		return array($instructionsRawPart, $rawCSL);
	}

	public static function findRefsCSL(string $rawCSL) : array {
		$citations = [];
		$json = json_decode($rawCSL);
		if (is_null($json)) return $citations;
		$items = $json->{'citationItems'};
		if (!$items) return $citations;

		foreach ($items as $item) {
			$reference = new Reference(json_encode($item, JSON_UNESCAPED_UNICODE));
			$reference->cslId = $item->{'id'};
			$citations[] = $reference;
		}

		return $citations;
	}

	public static function findPlainCit(string $rawCSL): ?string {
		$plainCit = null;
		$json = json_decode($rawCSL);
		if (is_null($json) || !$json->{'properties'}) return $plainCit;

		$props = null;
		if (property_exists($json, 'properties')) {
			$props = $json->{'properties'};
		}

		// Zotero
		if ($props && property_exists($props, 'plainCitation')) {
			return $props->{'plainCitation'};
		}

		if ($props && property_exists($props, 'formattedCitation')) {
			return $props->{'formattedCitation'};
		}

		// Mendeley
		if (property_exists($json, 'mendeley')) {
			$mendeley = $json->{'mendeley'};
			if ($props && property_exists($mendeley, 'formattedCitation')) {
				return $mendeley->{'formattedCitation'};
			}

			if (property_exists($mendeley, 'plainTextFormattedCitation')) {
				return $mendeley->{'plainTextFormattedCitation'};
			}

			if (property_exists($mendeley, 'previouslyFormattedCitation')) {
				return $mendeley->{'previouslyFormattedCitation'};
			}
		}

		return $plainCit;
	}

	/**
	 * @param int $id csl ID
	 * @param Document $document
	 * @return Reference|null returns reference if csl id exists or null if doesn't
	 */
	public static function cslExists(Reference $refToCompare, Document $document) : ?Reference {

		foreach ($document->getReferences() as $reference) {
			if (!$reference->getCSL()) continue; // plain text
			if (self::isSameItem($refToCompare, $reference)) {
				return $reference;
				// Compare raw references for Mendeley
			} elseif (Reference::isCslMendeleySimilar($refToCompare, $reference)) {
				return $reference;
			}
		}

		return null;
	}

	/**
	 * The id of an item is a number of the Zotero library of each author: in a document with several
	 * authors, two items may have the same one. The URIs identify the item, if it has them. The ids of
	 * Mendeley Desktop (ITEM-1, ITEM-2...) are only unique inside each citation.
	 */
	private static function isSameItem(Reference $a, Reference $b): bool {
		$uris = (array) ($a->getCSL()->uris ?? $a->getCSL()->uri ?? []);
		$otherUris = (array) ($b->getCSL()->uris ?? $b->getCSL()->uri ?? []);
		if ($uris && $otherUris) return (bool) array_intersect($uris, $otherUris);
		return $a->isZoteroCSL && $a->getCslId() === $b->getCslId();
	}

	/**
	 * Whether a plain-text reference is the same work as this one, which has CSL data: it has its DOI,
	 * or its title, year and first author
	 */
	public function isDescribedBy(string $text): bool {
		$data = $this->csl->itemData ?? null;
		if (!$data) return false;
		$doi = preg_replace('~^(https?://(dx\.)?doi\.org/|doi:\s*)~i', '', trim((string) ($data->DOI ?? '')));
		if ($doi !== '' && preg_match('~' . preg_quote($doi, '~') . '(?![\w/-]|\.\w)~iu', $text)) return true;

		$words = self::normalize($text);
		$title = self::normalize(strip_tags((string) ($data->title ?? '')));
		if ($title === '  ' || !str_contains($words, $title)) return false;
		$year = $data->issued->{'date-parts'}[0][0] ?? null;
		if ($year && !preg_match('/(?<!\d)' . (int) $year . '(?!\d)/', $text)) return false;
		$author = $data->author[0] ?? null;
		$name = self::normalize((string) ($author->family ?? $author->literal ?? ''));
		return $name === '  ' || str_contains($words, $name);
	}

	/** Words in lower case, separated by one space, with a space at both ends */
	private static function normalize(string $text): string {
		return ' ' . trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(html_entity_decode($text), 'UTF-8'))) . ' ';
	}

	public function setId(int $id) {
		$this->id = $id;
	}

	public function getId() : ?int {
		return $this->id;
	}

	public function getCSL() : ?\stdClass {
		return $this->csl;
	}

	public function hasStructure() : bool {
		return $this->hasStructure;
	}

	public function getRawReference() : string {
		return $this->rawReference;
	}

	static function isCslMendeleySimilar(Reference $referenceToCompare, Reference $reference) : bool {
		$ref = $reference->getCSL()->{'itemData'};
		$refToCompare = $referenceToCompare->getCSL()->{'itemData'};

		if (property_exists($refToCompare, 'id')) {
			unset($refToCompare->{'id'});
		}

		if (property_exists($ref , 'id')) {
			unset($ref->{'id'});
		}

		if (strcmp(json_encode($refToCompare, JSON_UNESCAPED_UNICODE), json_encode($ref, JSON_UNESCAPED_UNICODE)) === 0) {
			return true;
		}

		return false;
	}
}
