<?php namespace docx2jats\jats;

/**
 * @file src/docx2jats/jats/Document.php
 *
 * Copyright (c) 2018-2019 Vitalii Bezsheiko
 * Distributed under the GNU GPL v3.
 *
 * @brief represent JATS XML Document; transfers the data from Document Object Model to PHP DOMDocument
 */

require_once __DIR__ . '/../../../citation-parser-ojs/ReferencesManager.php';

use docx2jats\DOCXArchive;
use docx2jats\jats\Par as JatsPar;
use docx2jats\objectModel\body\Par;
use docx2jats\jats\Table as JatsTable;
use docx2jats\jats\Figure as JatsFigure;
use docx2jats\objectModel\body\Table;
use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document as DOCXDocument;
use ReferencesManager;

class Document extends \DOMDocument {
	/* @var $docxArchive \docx2jats\DOCXArchive */
	private $docxArchive;

	/* @var $article \DOMElement */
	var $article;

	/* @var $front \DOMElement */
	var $front;

	/* @var $body \DOMElement */
	var $body;

	/* @var $back \DOMElement */
	var $back;

	/* @var $sections array of DOMElements */
	var $sections = array();

	/* @var $references array of DOMElements */
	var $references = array();

	/* @var $lists array of DOMElements; contains all article's lists, key -> unique list ID, corresponds to ID in numbering.xml */
	var $lists = array();

	/**
	 * Diagnostics of the citation parser for the references that have any, see getReferenceNotices().
	 * They are not written into the XML.
	 * @var array
	 */
	private $referenceNotices = array();

	/**
	 * Titles of a references heading, compared in lower case without numbering nor final punctuation
	 */
	const REFERENCES_HEADINGS = array(
		'referencias', 'referencias bibliográficas', 'referencias bibliograficas', 'bibliografía', 'bibliografia',
		'bibliografía citada', 'obras citadas', 'literatura citada', 'fuentes', 'fuentes citadas',
		'references', 'reference list', 'bibliography', 'works cited', 'literature cited',
		'referências', 'referências bibliográficas',
	);

	/** @var string style of the references written as text: 'apa' or 'ieee' */
	protected string $citationStyle = 'apa';

	public function __construct(DOCXArchive $docxArchive, string $citationStyle = 'apa') {
		parent::__construct('1.0', 'utf-8');
		$this->docxArchive = $docxArchive;
		$this->citationStyle = $citationStyle;
		$this->preserveWhiteSpace = false;
		$this->formatOutput = true;

		// Doctype
		$impl = new \DOMImplementation();
		$this->appendChild($impl->createDocumentType("article", "-//NLM//DTD JATS (Z39.96) Journal Publishing DTD v1.2 20190208//EN", "https://jats.nlm.nih.gov/publishing/1.2/JATS-journalpublishing1.dtd"));

		$this->setBasicStructure();
		$this->extractContent();
		$this->cleanContent();
		$this->extractMetadata();
		$this->extractParserReferences();
		$this->moveReferencesHeading();
	}

	/**
	 * Diagnostics of the citation parser, one entry per reference that has any:
	 * [
	 *   'id' => ref id, 'position' => 1-based position in the ref-list, 'text' => text of the reference,
	 *   'errors' => sections of the text that could not be parsed ("Author. Title."), the reference
	 *               then has no element-citation,
	 *   'warnings' => [['code' => doiNotFound|authorsNotReturned|authorNotFound|authorMismatch,
	 *                   'message' => string, 'params' => array]], notices of the OpenAlex check: the
	 *               reference keeps the structure parsed from its text
	 * ]
	 */
	public function getReferenceNotices(): array {
		return $this->referenceNotices;
	}

	public function getJatsFile(string $pathToFile) {
		$this->save($pathToFile);
	}

	private function setBasicStructure() {
		$this->article = $this->createElement('article');
		$this->article->setAttributeNS(
			"http://www.w3.org/2000/xmlns/",
			"xmlns:xlink",
			"http://www.w3.org/1999/xlink"
		);

		$this->appendChild($this->article);

		$this->front = $this->createElement('front');
		$this->article->appendChild($this->front);

		$this->body = $this->createElement('body');
		$this->article->appendChild($this->body);

		$this->back = $this->createElement('back');
		$this->article->appendChild($this->back);
	}

	private function extractContent() {
		$document = $this->docxArchive->getDocument();
		if (!empty($document->getContent())) {

			$latestSectionId = array();
			$latestSections = array();

			$subList = array(); // temporary container for sublists
			$listItem = null; // temporary container for previous list item
			$listCounter = -1; // temporary container for current list ID
			foreach ($document->getContent() as $key => $content) {
				$contentId = 'sec-' . implode('_', $content->getDimensionalSectionId());

				// Appending section, must correspond section nested level; TODO optimize with recursion
				if ($content->getDimensionalSectionId() !== $latestSectionId) {
					$sectionNode = $this->createElement("sec");
					$sectionNode->setAttribute('id', $contentId);
					$this->sections[$contentId] = $sectionNode;
					if (count($content->getDimensionalSectionId()) === 1) {
						$this->body->appendChild($sectionNode);
						$latestSections[0] = $sectionNode;
					} elseif (count($content->getDimensionalSectionId()) === 2) {
						$latestSections[0]->appendChild($sectionNode);
						$latestSections[1] = $sectionNode;
					} elseif (count($content->getDimensionalSectionId()) === 3) {
						$latestSections[1]->appendChild($sectionNode);
						$latestSections[2] = $sectionNode;
					} elseif (count($content->getDimensionalSectionId()) === 4) {
						$latestSections[2]->appendChild($sectionNode);
						$latestSections[3] = $sectionNode;
					} elseif (count($content->getDimensionalSectionId()) === 5) {
						$latestSections[3]->appendChild($sectionNode);
					}

					$latestSectionId = $content->getDimensionalSectionId();
				}

				// If there aren't any sections, append content to the body
				if (empty($this->sections)) {
					$sectionsOrBody = array($this->body);
				} else {
					$sectionsOrBody = $this->sections;
				}

				switch (get_class($content)) {

					case "docx2jats\objectModel\body\Par":
						/* @var $content Par */
						$jatsPar = new JatsPar($content);

						foreach ($sectionsOrBody as $section) {
							if ($contentId === $section->getAttribute('id') || $section->nodeName === "body") {
								if (!in_array(Par::DOCX_PAR_LIST, $content->getType())) {
									$section->appendChild($jatsPar);
									$jatsPar->setContent();
								} elseif (!in_array(Par::DOCX_PAR_HEADING, $content->getType())) {
									$itemId = $content->getNumberingItemProp()[Par::DOCX_LIST_ITEM_ID];
									$hasSublist = $content->getNumberingItemProp()[Par::DOCX_LIST_HAS_SUBLIST];

									// Creating and appending new list
									// !array_key_exists... is necessary as there can be several lists with the same id, usually it's malformed doc
									// TODO find a way to properly deal with numberings with the same id interrupted by simple regular paragraphs
									if ($listCounter !== $content->getNumberingId()) {
										$newList = $this->createElement('list');
										if ($content->getNumberingType() == Par::DOCX_LIST_TYPE_ORDERED) {
											$newList->setAttribute("list-type", "order");
										} else {
											$newList->setAttribute("list-type", "bullet");
										}
										$this->lists[$content->getNumberingId()] = $newList;
									}

									$section->appendChild($this->lists[$content->getNumberingId()]);

									// appends nested lists and list items based on their level
									if (count($itemId) === $content->getNumberingLevel()+1) {
										$listItem = $this->createElement('list-item');
										$listItem->appendChild($jatsPar);
										$jatsPar->setContent();

										if ($content->getNumberingLevel() === 0) {
											$this->lists[$content->getNumberingId()]->appendChild($listItem);
										} elseif (array_key_exists($content->getNumberingLevel()-1, $subList)) {
											$subList[$content->getNumberingLevel()-1]->appendChild($listItem);
											// Append to first list level if user has set unrealistic level for nested items
										} else {
											$this->lists[$content->getNumberingId()]->appendChild($listItem);
										}

										if ($hasSublist) {
											$subList[$content->getNumberingLevel()] = $this->createElement('list');
											if ($content->getSubNumberingType() == Par::DOCX_LIST_TYPE_ORDERED) {
												$subList[$content->getNumberingLevel()]->setAttribute("list-type", "order");
											} else {
												$subList[$content->getNumberingLevel()]->setAttribute("list-type", "bullet");
											}
											$listItem->appendChild($subList[$content->getNumberingLevel()]);
										}
									}

									// Refreshing list-item ID number
									$listCounter = $content->getNumberingId();
								}
							}
						}
						break;
					case "docx2jats\objectModel\body\Table":
						foreach ($sectionsOrBody as $section) {
							if ($contentId === $section->getAttribute('id') || $section->nodeName === "body") {
								$table = new JatsTable($content);
								$section->appendChild($table);
								$table->setContent();

							}
						}
						break;
					case "docx2jats\objectModel\body\Formula":
						foreach ($sectionsOrBody as $section) {
							if ($contentId === $section->getAttribute('id') || $section->nodeName === "body") {
								$section->appendChild(Formula::createDisplay($this, $content));
							}
						}
						break;
					case "docx2jats\objectModel\body\Quote":
						foreach ($sectionsOrBody as $section) {
							if ($contentId === $section->getAttribute('id') || $section->nodeName === "body") {
								Quote::append($section, $content);
							}
						}
						break;
					case "docx2jats\objectModel\body\Image":
						foreach ($sectionsOrBody as $section) {
							if ($contentId === $section->getAttribute('id') || $section->nodeName === "body") {
								$figure = new JatsFigure($content);
								$section->appendChild($figure);
								$figure->setContent();
							}
						}
				}
			}
		}
		Note::appendGroup($this->back, $document->getNotes());
	}

	/*
	 * @brief MS Word output leaves empty nodes, normalize the final document
	 * elements with attribute and empty table cells should be left; empty table rows can be deleted as do not have semantic meaning
	 */

	private function cleanContent(): void {
		$xpath = new \DOMXPath($this);
		$nodesToRemove = $xpath->query("//body//*[not(normalize-space()) and not(.//@*) and not(self::td)]");
		foreach ($nodesToRemove as $nodeToRemove) {
			$nodeToRemove->parentNode->removeChild($nodeToRemove);
		}
	}

	private function extractMetadata() {
		//TODO find and extract OOXML metadata

		// Needed to make JATS XML document valid
		$journalMetaNode = $this->createElement("journal-meta");
		$this->front->appendChild($journalMetaNode);
		$journalIdNode = $this->createElement("journal-id");
		$journalMetaNode->appendChild($journalIdNode);
		$issnNode = $this->createElement("issn");
		$journalMetaNode->appendChild($issnNode);

		$articleMetaNode = $this->createElement("article-meta");
		$this->front->appendChild($articleMetaNode);
		$titleGroupNode = $this->createElement("title-group");
		$articleMetaNode->appendChild($titleGroupNode);
		$articleTitleNode = $this->createElement("article-title");
		$titleGroupNode->appendChild($articleTitleNode);
	}

	/**
	 * Split the references between the plain-text ones, processed by the citation parser, and the
	 * ones inserted with a reference manager (Zotero or Mendeley), which already carry their CSL
	 * data: the parser only understands plain text and would receive the raw CSL JSON.
	 *
	 * Both arrays are keyed by the reference id in the document model, the same number used
	 * in the rid of the citations in the body (Reference::JATS_REF_ID_PREFIX . id).
	 *
	 * @return array{0: array<int, string>, 1: array<int, \docx2jats\objectModel\body\Reference>}
	 */
	private function filterReferences(array $references): array {
		$parserReferences = [];
		$cslReferences = [];

		foreach ($references as $reference) {
			if ($reference->hasStructure() && $reference->getCSL()) {
				$cslReferences[$reference->getId()] = $reference;
			} else {
				$parserReferences[$reference->getId()] = $reference->getRawReference();
			}
		}

		return [$parserReferences, $cslReferences];
	}

	private function extractParserReferences(): void {
		$document = $this->docxArchive->getDocument();
		$references = $document->getReferences();
		if (empty($references)) return;

		[$parserReferences, $cslReferences] = $this->filterReferences($references);

		if (!empty($parserReferences)) {
			// The citation parser builds the ref-list. It uses the array keys as ids
			// ("parser_" . key), so the ids are renamed to the ones used by the citations.
			$referencesManager = new ReferencesManager($this, $this->back, $parserReferences, $this->citationStyle);
			$refList = $this->back->getElementsByTagName('ref-list')->item(0);
			foreach ($refList->getElementsByTagName('ref') as $refEl) {
				$id = $refEl->getAttribute('id');
				if (str_starts_with($id, \JATSReference::JATS_REF_ID_PREFIX)) {
					$refEl->setAttribute(
						'id',
						Reference::JATS_REF_ID_PREFIX . substr($id, strlen(\JATSReference::JATS_REF_ID_PREFIX))
					);
				}
			}
		} else {
			$refList = $this->createElement('ref-list');
			$this->back->appendChild($refList);
		}

		// References from Zotero or Mendeley are converted from their CSL data
		foreach ($cslReferences as $id => $reference) {
			$referenceEl = new Reference();
			$this->insertRefInOrder($refList, $referenceEl, $id);
			$referenceEl->setContent($reference);
		}

		if (isset($referencesManager)) {
			$this->collectReferenceNotices($referencesManager, $refList);
		}
	}

	/**
	 * Keep the diagnostics of the citation parser (unparsed sections, OpenAlex notices) to report
	 * them to the user instead of writing them into the XML.
	 */
	private function collectReferenceNotices(ReferencesManager $referencesManager, \DOMElement $refList): void {
		$positions = array();
		$position = 0;
		foreach ($refList->childNodes as $child) {
			if ($child instanceof \DOMElement && $child->nodeName === 'ref') {
				$positions[$child->getAttribute('id')] = ++$position;
			}
		}

		foreach ($referencesManager->getJatsList() as $jatsReference) {
			$errors = $jatsReference->getErrors();
			$warnings = $jatsReference->getWarnings();
			if ($errors === '' && empty($warnings)) {
				continue;
			}
			$refEl = $jatsReference->getRefElement();
			$mixedCitation = $refEl->getElementsByTagName('mixed-citation')->item(0);
			$id = $refEl->getAttribute('id');
			$this->referenceNotices[] = array(
				'id' => $id,
				'position' => $positions[$id] ?? null,
				'text' => $mixedCitation ? trim($mixedCitation->textContent) : '',
				'errors' => $errors,
				'warnings' => $warnings,
			);
		}
	}

	/**
	 * The heading of the references in the DOCX ("Referencias", "References"...) is left as an
	 * empty section of the body, because its paragraphs go to the ref-list. Use it as the title
	 * of the ref-list instead, so the heading is not repeated.
	 */
	private function moveReferencesHeading(): void {
		$xpath = new \DOMXPath($this);
		$refList = $xpath->query('/article/back/ref-list[ref]')->item(0);
		if (!$refList) {
			return;
		}

		foreach ($xpath->query('/article/body//sec[title][count(*) = 1][not(normalize-space(text()))]') as $sec) {
			$title = $xpath->query('title', $sec)->item(0);
			if (!in_array(self::normalizeHeading($title->textContent), self::REFERENCES_HEADINGS, true)) {
				continue;
			}

			if (!$xpath->query('title', $refList)->length) {
				$refList->insertBefore($title, $refList->firstChild);
			}
			$sec->parentNode->removeChild($sec);
			return;
		}
	}

	/**
	 * Heading text in lower case, without leading numbering ("6.", "VI -") nor final punctuation.
	 */
	private static function normalizeHeading(string $text): string {
		$text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
		$text = preg_replace('/^(\d+(\.\d+)*[.)\-–:]?|[ivxlcdm]+[.)\-–:])\s*/u', '', $text);
		return trim($text, " \t.:;");
	}

	/**
	 * Insert a <ref> keeping the ref-list in the order of the reference ids in the document.
	 */
	private function insertRefInOrder(\DOMElement $refList, \DOMElement $refEl, int $id): void {
		$prefixLength = strlen(Reference::JATS_REF_ID_PREFIX);
		foreach ($refList->childNodes as $child) {
			if ($child instanceof \DOMElement && $child->nodeName === 'ref') {
				$childId = substr($child->getAttribute('id'), $prefixLength);
				if (ctype_digit($childId) && (int) $childId > $id) {
					$refList->insertBefore($refEl, $child);
					return;
				}
			}
		}
		$refList->appendChild($refEl);
	}

	private function extractReferences() : void {
		$document = $this->docxArchive->getDocument();
		$references = $document->getReferences();
		if (empty($references)) return;

		$refList = $this->createElement('ref-list');
		$this->back->appendChild($refList);
		foreach ($references as $reference) {
			$referenceEl = new Reference();
			$refList->appendChild($referenceEl);
			$referenceEl->setContent($reference);
		}
	}
}
