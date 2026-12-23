<?php namespace docx2jats;

/**
 * @file src/docx2jats/WordSources.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief sources of the citations made with Word (References > Insert Citation). Word keeps them in a part of
 * customXml, apart from the text; here they are read as CSL data, the format of Zotero and Mendeley
 */

class WordSources {

	private const TYPES = [
		'JournalArticle' => 'article-journal',
		'ArticleInAPeriodical' => 'article-magazine',
		'Book' => 'book',
		'BookSection' => 'chapter',
		'ConferenceProceedings' => 'paper-conference',
		'Report' => 'report',
		'InternetSite' => 'webpage',
		'DocumentFromInternetSite' => 'webpage',
		'ElectronicSource' => 'webpage',
		'Patent' => 'patent',
	];

	/** First letters of the months in Spanish, English and Portuguese: Word has a free text field */
	private const MONTHS = [
		'ene' => 1, 'jan' => 1, 'feb' => 2, 'fev' => 2, 'mar' => 3, 'abr' => 4, 'apr' => 4, 'may' => 5, 'mai' => 5,
		'jun' => 6, 'jul' => 7, 'ago' => 8, 'aug' => 8, 'sep' => 9, 'set' => 9, 'oct' => 10, 'out' => 10,
		'nov' => 11, 'dic' => 12, 'dec' => 12, 'dez' => 12,
	];

	/** @var \stdClass[] tag => CSL data */
	private $items = [];

	/** Read the sources of a part of customXml; other parts are ignored */
	public function add(string $xml): void {
		$document = new \DOMDocument();
		if (!$document->loadXML($xml, LIBXML_NOERROR | LIBXML_NOWARNING) || $document->documentElement->localName !== 'Sources') return;
		foreach ($document->documentElement->childNodes as $source) {
			if (!$source instanceof \DOMElement || $source->localName !== 'Source') continue;
			$tag = $this->text($source, 'Tag');
			$data = $this->toCSL($source);
			// A placeholder, whose data was never written, only has a tag
			if ($tag !== '' && (isset($data['title']) || isset($data['author']))) {
				$this->items[$tag] = json_decode(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
			}
		}
	}

	/**
	 * @param string $instruction of a CITATION field, e.g. CITATION Per20 \p 15 \l 3082 \m Gom19
	 * @return array|null CSL items; null if it is not a citation or some of its sources is missing
	 */
	public function getCited(string $instruction): ?array {
		if (!preg_match_all('/"([^"]*)"|(\S+)/u', $instruction, $matches, PREG_SET_ORDER)) return null;
		$words = array_map(fn ($match) => $match[2] ?? $match[1], $matches);
		if (strtoupper(array_shift($words)) !== 'CITATION' || !$words) return null;

		$tags = [array_shift($words)];
		while ($words) {
			$word = strtolower(array_shift($words));
			if ($word === '\m') {
				$tags[] = (string) array_shift($words);
			} elseif (in_array($word, ['\l', '\p', '\f', '\s', '\v'], true)) {
				array_shift($words); // value of the switch
			}
		}

		$items = [];
		foreach ($tags as $tag) {
			if (!isset($this->items[$tag])) return null;
			$items[] = ['id' => $tag, 'uris' => ["urn:word-source:$tag"], 'itemData' => $this->items[$tag]];
		}
		return $items;
	}

	private function toCSL(\DOMElement $source): array {
		$get = fn (string ...$names) => $this->firstText($source, $names);
		$wordType = $get('SourceType');
		$type = self::TYPES[$wordType] ?? 'book';
		// Word has no type for theses: the usual one is the report, which has a field for the type of thesis
		if ($wordType === 'Report' && preg_match('/thes[ie]s|tesis|tesina|tese|dissert|disert/iu', $get('ThesisType'))) $type = 'thesis';

		$title = $get('Title');
		$container = $get('JournalName', 'PeriodicalTitle', 'BookTitle', 'PublicationTitle', 'InternetSiteTitle');
		if ($type === 'paper-conference') $container = $get('BookTitle', 'JournalName');
		if ($title === '') [$title, $container] = [$container, ''];

		$number = $get('StandardNumber');
		$isBook = in_array($type, ['book', 'chapter', 'paper-conference'], true);
		$data = array_filter([
			'type' => $type,
			'title' => $title,
			'container-title' => $container,
			'publisher' => $get('Publisher', 'Institution', 'ProductionCompany', 'Distributor'),
			'publisher-place' => $type === 'paper-conference' ? '' : $this->place($source),
			'event' => $get('ConferenceName'),
			'event-place' => $type === 'paper-conference' ? $this->place($source) : '',
			'genre' => $get('ThesisType'),
			'edition' => $get('Edition'),
			'volume' => $get('Volume'),
			'issue' => $get('Issue'),
			'page' => $get('Pages'),
			'number' => $get('PatentNumber'),
			'DOI' => $get('DOI'),
			'URL' => $get('URL'),
			$isBook ? 'ISBN' : 'ISSN' => $isBook || $type === 'article-journal' ? $number : '',
		], fn ($value) => $value !== '');

		$names = $this->names($source);
		$data += array_filter([
			'author' => $names['Author'] ?? $names['Inventor'] ?? $names['Artist'] ?? $names['Interviewee'] ?? $names['Performer']
				?? $names['Composer'] ?? $names['Director'] ?? null,
			'editor' => $names['Editor'] ?? null,
			'issued' => $this->date($source, 'Year', 'Month', 'Day'),
			'accessed' => $this->date($source, 'YearAccessed', 'MonthAccessed', 'DayAccessed'),
		]);
		return $data;
	}

	/** @return array role => CSL names; each role has a list of people or the name of an institution */
	private function names(\DOMElement $source): array {
		$result = [];
		$roles = $this->child($source, 'Author');
		foreach ($roles ? $roles->childNodes : [] as $role) {
			if (!$role instanceof \DOMElement) continue;
			$names = [];
			if (($corporate = $this->text($role, 'Corporate')) !== '') $names[] = ['literal' => $corporate];
			$list = $this->child($role, 'NameList');
			foreach ($list ? $list->childNodes : [] as $person) {
				if (!$person instanceof \DOMElement) continue;
				$family = $this->text($person, 'Last');
				$given = trim($this->text($person, 'First') . ' ' . $this->text($person, 'Middle'));
				if ($family === '' && $given === '') continue;
				$names[] = $family === '' ? ['literal' => $given] : array_filter(['family' => $family, 'given' => $given]);
			}
			if ($names) $result[$role->localName] = $names;
		}
		return $result;
	}

	private function date(\DOMElement $source, string $year, string $month, string $day): ?array {
		if (!preg_match('/\d{4}/', $this->text($source, $year), $match)) return null;
		$parts = [(int) $match[0]];
		$month = $this->text($source, $month);
		$month = ctype_digit($month) ? (int) $month : (self::MONTHS[mb_strtolower(mb_substr($month, 0, 3))] ?? 0);
		if ($month >= 1 && $month <= 12) {
			$parts[] = $month;
			$day = (int) $this->text($source, $day);
			if ($day >= 1 && $day <= 31) $parts[] = $day;
		}
		return ['date-parts' => [$parts]];
	}

	private function place(\DOMElement $source): string {
		$parts = array_map(fn ($name) => $this->text($source, $name), ['City', 'StateProvince', 'CountryRegion']);
		return implode(', ', array_filter($parts, fn ($part) => $part !== ''));
	}

	private function firstText(\DOMElement $parent, array $names): string {
		foreach ($names as $name) {
			if (($text = $this->text($parent, $name)) !== '') return $text;
		}
		return '';
	}

	private function text(\DOMElement $parent, string $name): string {
		$child = $this->child($parent, $name);
		return $child ? trim(preg_replace('/\s+/u', ' ', $child->textContent)) : '';
	}

	/** The namespace is not compared: it is not the same in the two variants of OOXML */
	private function child(\DOMElement $parent, string $name): ?\DOMElement {
		foreach ($parent->childNodes as $child) {
			if ($child instanceof \DOMElement && $child->localName === $name) return $child;
		}
		return null;
	}
}
