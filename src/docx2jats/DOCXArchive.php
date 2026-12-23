<?php namespace docx2jats;

/**
 * @file src/docx2jats/DOCXArchive.php
 *
 * Copyright (c) 2018-2019 Vitalii Bezsheiko
 * Distributed under the GNU GPL v3.
 *
 * @brief represents DOCX archive; provides unpacking
 */

use docx2jats\objectModel\Document;

class DOCXArchive extends \ZipArchive {

	public const CONTENT_TYPES_PATH = '[Content_Types].xml';
	public const CONTENT_TYPE_DOCUMENT_MAIN = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';
	public const CONTENT_TYPE_STYLES = 'application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml';
	public const CONTENT_TYPE_FOOTNOTES = 'application/vnd.openxmlformats-officedocument.wordprocessingml.footnotes+xml';
	public const CONTENT_TYPE_ENDNOTES = 'application/vnd.openxmlformats-officedocument.wordprocessingml.endnotes+xml';
	public const CONTENT_TYPE_SETTINGS = 'application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml';
	public const CONTENT_TYPE_NUMBERING = 'application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml';
	public const CONTENT_TYPE_CUSTOM_PROP = 'application/vnd.openxmlformats-officedocument.custom-properties+xml';
	public const CONTENT_TYPE_RELATIONSHIPS = 'application/vnd.openxmlformats-package.relationships+xml';

	/* @var $contentType \DOMDocument */
	private $contentType;

	static $contentTypeXpath;

	/* @var $filePath string */
	private $filePath;

	/* @var $ooxmlDocument \DOMDocument contains the main content of the document */
	private $ooxmlDocument;

	/* @var $document Document the document object model */
	private $document;

	/* @var $mediaFiles array of strings, paths to media files inside the archive */
	private $mediaFiles = array();

	/* @var $wordSources WordSources sources of the citations made with Word */
	private $wordSources;

	/* @var $bookmarkProperties array name of a bookmark => data of the citation or bibliography that it marks */
	private $bookmarkProperties = [];

	public function __construct(string $filepath) {
		$this->filePath = $filepath;

		if ($this->open($filepath)) {
			$this->contentType = $this->transformToXml(self::CONTENT_TYPES_PATH);
			self::$contentTypeXpath = new \DOMXPath($this->contentType);

			// Custom Document properties, this is used by Zotero and Mendeley plugins export from LibreOffice Writer
			$docPropsCustom = $this->getRealFileDocumentPath('docProps/custom.xml', self::CONTENT_TYPE_CUSTOM_PROP);
			$docPropsCustom = $this->transformToXml($docPropsCustom);
			$this->bookmarkProperties = $this->readBookmarkProperties($docPropsCustom);
			$this->wordSources = $this->readWordSources();

			// Set the Main Document Part
			$ooxmlDocumentPath = $this->getRealFileDocumentPath('word/document.xml', self::CONTENT_TYPE_DOCUMENT_MAIN);
			$this->ooxmlDocument = $this->transformToXml($ooxmlDocumentPath);
			if ($this->ooxmlDocument) DOCXNormalizer::normalize($this->ooxmlDocument, $this->wordSources, $this->bookmarkProperties);

			// Relationships of the Main Document Part
			$partRelationshipsPath = $this->getRealFileDocumentPath('word/_rels/document.xml.rels', self::CONTENT_TYPE_RELATIONSHIPS, $ooxmlDocumentPath);
			$partRelationships = $this->transformToXml($partRelationshipsPath);

			foreach ([self::CONTENT_TYPE_FOOTNOTES, self::CONTENT_TYPE_ENDNOTES] as $contentType) {
				if ($this->ooxmlDocument) $this->importNotes($contentType, $partRelationships);
			}

			// Style names used in the document, styles should be checked recursively, see docx2jats\objectModel\Document::getBuiltinStyle
			$stylePath = $this->getRealFileDocumentPath('word/styles.xml', self::CONTENT_TYPE_STYLES);
			$styles = $this->transformToXml($stylePath);

			// Media files, e.g., images
			$this->mediaFiles = $this->extractMediaFiles();

			// Description of all numbered content, e.g., lists
			$numberingPath = $this->getRealFileDocumentPath('word/numbering.xml', self::CONTENT_TYPE_NUMBERING);
			$numbering = $this->transformToXml($numberingPath);

			$this->close();

			// construct as an array
			$params = array();

			$params["ooxmlDocument"] = $this->ooxmlDocument;

			if ($partRelationships) $params["partRelationships"] = $partRelationships;
			if ($styles) $params["styles"] = $styles;
			if ($numbering) $params["numbering"] = $numbering;
			if ($docPropsCustom) $params["docPropsCustom"] = $docPropsCustom;

			$document = new Document($params);

			$this->document = $document;
		}
	}

	/**
	 * Footnotes and endnotes are in their own parts. They are added after the body of the main document, so that they
	 * are read in the same way as the rest of the text; the ids of their relationships and bookmarks, which are
	 * unique only inside each part, are renamed.
	 */
	private function importNotes(string $contentType, ?\DOMDocument &$partRelationships): void {
		$path = null;
		foreach ($this->contentType->getElementsByTagName('Override') as $override) {
			if ($override->getAttribute('ContentType') === $contentType) $path = ltrim($override->getAttribute('PartName'), '/');
		}
		$notes = $path ? $this->transformToXml($path) : null;
		if (!$notes || !$notes->documentElement) return;
		DOCXNormalizer::normalize($notes, $this->wordSources, $this->bookmarkProperties);

		$prefix = pathinfo($path)['filename'] . '_';
		$xpath = new \DOMXPath($notes);
		foreach ($xpath->query('//@r:id | //@r:embed | //@r:link | //w:bookmarkStart/@w:id | //w:bookmarkEnd/@w:id') as $id) {
			$id->nodeValue = $prefix . $id->nodeValue;
		}
		$this->ooxmlDocument->documentElement->appendChild($this->ooxmlDocument->importNode($notes->documentElement, true));

		$relationships = $this->transformToXml(pathinfo($path)['dirname'] . '/_rels/' . basename($path) . '.rels');
		if (!$relationships || !$relationships->documentElement) return;
		foreach ($relationships->getElementsByTagName('Relationship') as $relationship) {
			$relationship->setAttribute('Id', $prefix . $relationship->getAttribute('Id'));
		}
		if (!$partRelationships) {
			$partRelationships = $relationships;
			return;
		}
		foreach ($relationships->getElementsByTagName('Relationship') as $relationship) {
			$partRelationships->documentElement->appendChild($partRelationships->importNode($relationship, true));
		}
	}

	private function readWordSources(): WordSources {
		$sources = new WordSources();
		for ($i = 0; $i < $this->numFiles; $i++) {
			if (preg_match('~^customXml/item\d+\.xml$~i', $this->getNameIndex($i))) $sources->add($this->getFromIndex($i));
		}
		return $sources;
	}

	/**
	 * A property has 255 characters at most: longer data is split into <name>_1, <name>_2...
	 */
	private function readBookmarkProperties(?\DOMDocument $customProperties): array {
		$parts = [];
		foreach ($customProperties ? $customProperties->getElementsByTagName('property') : [] as $property) {
			if (preg_match('/^(.+)_(\d+)$/', $property->getAttribute('name'), $match)) $parts[$match[1]][(int) $match[2]] = $property->textContent;
		}
		foreach ($parts as &$part) {
			ksort($part);
			$part = implode('', $part);
		}
		return $parts;
	}

	public function getDocumentOoxml(): \DOMDocument {
		return $this->ooxmlDocument;
	}

	public function getDocument(): Document {
		return $this->document;
	}

	private function transformToXml(string $path): ?\DOMDocument {
		$index = $this->locateName($path);
		if ($index === false) return null;
		$data = $this->getFromIndex($index);
		$xml = new \DOMDocument();
		// The parts of a DOCX need no other options
		$xml->loadXML($data, LIBXML_NOERROR | LIBXML_NOWARNING);
		return $xml;
	}

	private function extractMediaFiles() {
		$paths = array();
		for ($i = 0; $i < $this->numFiles; $i++) {
			$filePath = $this->getNameIndex($i);

			if (!strpos($filePath, "media/")) continue;

			$paths[] = $filePath;
		}

		return $paths;
	}

	/**
	 * @param string $path
	 * @return string|null file extracted from DOCX archive
	 */

	public function getFile(string $path): ?string {
		if ($this->open($this->filePath)) {
			$index = $this->locateName("word/" . $path);
			if (!$index) return null;
			$data = $this->getFromIndex($index);
			$this->close();
			return $data;
		}

		return null;
	}

	/**
	 * @param $outputDir string, should include trailing slash
	 * @brief writes media files to the specified dir; preserves original filename and extension
	 */
	public function getMediaFiles(string $outputDir): void {

		if (empty($this->mediaFiles)) return;

		if ($this->open($this->filePath)) {
			foreach ($this->mediaFiles as $mediaFile) {
				$index = $this->locateName($mediaFile);
				$data = $this->getFromIndex($index);
				file_put_contents($outputDir . pathinfo($mediaFile)['basename'], $data);
			}
			$this->close();
		}
	}

	/**
	 * @return array
	 */
	public function getMediaFilesContent(): array {
		$filesContent = array();

		if (empty($this->mediaFiles)) return $filesContent;

		if ($this->open($this->filePath)) {
			foreach ($this->mediaFiles as $mediaFile) {
				$index = $this->locateName($mediaFile);
				$data = $this->getFromIndex($index);
				$filesContent[$mediaFile] = $data;
			}
			$this->close();
		}

		return $filesContent;
	}

	private function getRealFileDocumentPath(string $defaultPath, string $contentType = null, string $parentPath = null): string {
		$path = null;
		if (!is_null($contentType)) {
			foreach ($this->contentType->getElementsByTagName('Override') as $override) {
				if ($override->hasAttribute('PartName') &&
					$override->hasAttribute('ContentType') &&
					$override->getAttribute('ContentType') == $contentType) {
					if ($contentType !== self::CONTENT_TYPE_RELATIONSHIPS) {
						$path = $override->getAttribute('PartName');
						break;
					} else {
						// Find the file associated with relationships, compare by filename
						$partName = $override->getAttribute('PartName');
						if (strpos(pathinfo($partName)['basename'], pathinfo($parentPath)['basename']) !== false) {
							$path = $partName;
							break;
						}
					}
				}
			}

			// MS Word may not specify the path to the relationships files trying to guess based on the parent path
			if ($contentType === self::CONTENT_TYPE_RELATIONSHIPS && is_null($path)) {
				$path = 'word/_rels/' . pathinfo($parentPath)['basename'] . '.rels';
			}
		}

		if (is_null($path)) {
			$path = $defaultPath;
		}

		$path = ltrim($path, '/');

		try {
			$this->findDocumentByPath($path);
		} catch (\Exception $e) {
			if ($defaultPath === self::CONTENT_TYPE_DOCUMENT_MAIN) {
				trigger_error($e->getMessage(), E_USER_ERROR);
			} else {
				trigger_error($e->getMessage(), E_USER_NOTICE);
			}
		}

		return $path;
	}

	/**
	 * @param string $path
	 * @return \DOMDocument
	 * @throws \Exception if the document inside the archive isn't found
	 */
	private function findDocumentByPath(string $path): void {
		$domDocument = $this->transformToXml($path);
		if (!$domDocument) {
			throw new \Exception('Cannot find document inside the archive by the path ' . $path);
		}
	}
}
