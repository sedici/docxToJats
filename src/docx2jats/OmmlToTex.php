<?php namespace docx2jats;

/**
 * @file src/docx2jats/OmmlToTex.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief translates the equations of Word (Office MathML, m:oMath) into TeX
 *
 * The result uses only commands known by KaTeX (Texture) and MathJax (article page). A structure
 * that is not known is written with the content of its children, so no text is lost.
 */

class OmmlToTex {

	public const M_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/math';
	public const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

	private const SYMBOLS = [
		'α' => '\alpha', 'β' => '\beta', 'γ' => '\gamma', 'δ' => '\delta', 'ϵ' => '\epsilon', 'ε' => '\varepsilon', 'ζ' => '\zeta',
		'η' => '\eta', 'θ' => '\theta', 'ϑ' => '\vartheta', 'ι' => '\iota', 'κ' => '\kappa', 'ϰ' => '\varkappa', 'λ' => '\lambda',
		'μ' => '\mu', 'µ' => '\mu', 'ν' => '\nu', 'ξ' => '\xi', 'ο' => 'o', 'π' => '\pi', 'ϖ' => '\varpi', 'ρ' => '\rho', 'ϱ' => '\varrho',
		'σ' => '\sigma', 'ς' => '\varsigma', 'τ' => '\tau', 'υ' => '\upsilon', 'φ' => '\varphi', 'ϕ' => '\phi', 'χ' => '\chi',
		'ψ' => '\psi', 'ω' => '\omega', 'Γ' => '\Gamma', 'Δ' => '\Delta', 'Θ' => '\Theta', 'Λ' => '\Lambda', 'Ξ' => '\Xi',
		'Π' => '\Pi', 'Σ' => '\Sigma', 'Υ' => '\Upsilon', 'Φ' => '\Phi', 'Ψ' => '\Psi', 'Ω' => '\Omega', '∆' => '\Delta',
		'Α' => 'A', 'Β' => 'B', 'Ε' => 'E', 'Ζ' => 'Z', 'Η' => 'H', 'Ι' => 'I', 'Κ' => 'K', 'Μ' => 'M', 'Ν' => 'N', 'Ο' => 'O',
		'Ρ' => 'P', 'Τ' => 'T', 'Χ' => 'X',
		'±' => '\pm', '∓' => '\mp', '×' => '\times', '÷' => '\div', '⋅' => '\cdot', '·' => '\cdot', '∙' => '\bullet', '•' => '\bullet',
		'∗' => '*', '∘' => '\circ', '−' => '-', '⊕' => '\oplus', '⊗' => '\otimes', '⊖' => '\ominus', '⊙' => '\odot', '⋆' => '\star',
		'≤' => '\leq', '≥' => '\geq', '≪' => '\ll', '≫' => '\gg', '≠' => '\neq', '≈' => '\approx', '≅' => '\cong', '≃' => '\simeq',
		'∼' => '\sim', '≡' => '\equiv', '∝' => '\propto', '≐' => '\doteq', '≺' => '\prec', '≻' => '\succ', '≲' => '\lesssim', '≳' => '\gtrsim',
		'≔' => ':=', '⩽' => '\leqslant', '⩾' => '\geqslant',
		'∈' => '\in', '∉' => '\notin', '∋' => '\ni', '⊂' => '\subset', '⊃' => '\supset', '⊆' => '\subseteq', '⊇' => '\supseteq',
		'∪' => '\cup', '∩' => '\cap', '∅' => '\emptyset', '∖' => '\setminus', '∧' => '\wedge', '∨' => '\vee', '¬' => '\neg',
		'∀' => '\forall', '∃' => '\exists', '∄' => '\nexists', '∴' => '\therefore', '∵' => '\because', '⊥' => '\perp', '∥' => '\parallel',
		'∠' => '\angle', '⊢' => '\vdash', '⊨' => '\models', '⊤' => '\top', '△' => '\triangle', '□' => '\square',
		'→' => '\rightarrow', '←' => '\leftarrow', '↔' => '\leftrightarrow', '⇒' => '\Rightarrow', '⇐' => '\Leftarrow',
		'⇔' => '\Leftrightarrow', '↦' => '\mapsto', '↑' => '\uparrow', '↓' => '\downarrow', '↕' => '\updownarrow', '⟶' => '\longrightarrow',
		'⟵' => '\longleftarrow', '⟹' => '\Longrightarrow', '⟺' => '\Longleftrightarrow', '⇌' => '\rightleftharpoons', '⇄' => '\rightleftarrows',
		'↪' => '\hookrightarrow', '⇀' => '\rightharpoonup', '↗' => '\nearrow', '↘' => '\searrow',
		'∞' => '\infty', '∂' => '\partial', '∇' => '\nabla', 'ℏ' => '\hbar', 'ℓ' => '\ell', 'ℜ' => '\Re', 'ℑ' => '\Im', 'ℵ' => '\aleph',
		'ı' => '\imath', 'ȷ' => '\jmath', '′' => "'", '″' => "''", '‴' => "'''", '°' => '{}^{\circ}', '√' => '\surd', '†' => '\dagger', '‡' => '\ddagger',
		'…' => '\ldots', '⋯' => '\cdots', '⋮' => '\vdots', '⋱' => '\ddots', '‖' => '\|', '∣' => '\mid', '∤' => '\nmid',
		'⟨' => '\langle', '⟩' => '\rangle', '〈' => '\langle', '〉' => '\rangle', '⌈' => '\lceil', '⌉' => '\rceil', '⌊' => '\lfloor', '⌋' => '\rfloor',
		'∑' => '\sum', '∏' => '\prod', '∐' => '\coprod', '∫' => '\int', '∬' => '\iint', '∭' => '\iiint', '∮' => '\oint',
		'⋃' => '\bigcup', '⋂' => '\bigcap', '⋁' => '\bigvee', '⋀' => '\bigwedge', '⨁' => '\bigoplus', '⨂' => '\bigotimes',
		'ℝ' => '\mathbb{R}', 'ℕ' => '\mathbb{N}', 'ℤ' => '\mathbb{Z}', 'ℚ' => '\mathbb{Q}', 'ℂ' => '\mathbb{C}', 'ℙ' => '\mathbb{P}',
		'ℒ' => '\mathcal{L}', 'ℋ' => '\mathcal{H}', 'ℱ' => '\mathcal{F}', 'ℰ' => '\mathcal{E}', 'ℳ' => '\mathcal{M}', 'ℛ' => '\mathcal{R}', 'ℬ' => '\mathcal{B}', 'ℐ' => '\mathcal{I}',
		'½' => '\frac{1}{2}', '¼' => '\frac{1}{4}', '¾' => '\frac{3}{4}', '²' => '^{2}', '³' => '^{3}', '¹' => '^{1}',
		'\\' => '\backslash', '{' => '\{', '}' => '\}', '$' => '\$', '%' => '\%', '&' => '\&', '#' => '\#', '_' => '\_', '^' => '\hat{}', '~' => '\sim',
		// invisible characters: function application, invisible times, separator and plus, zero width spaces
		"\u{2061}" => '', "\u{2062}" => '', "\u{2063}" => '', "\u{2064}" => '', "\u{200B}" => '', "\u{FEFF}" => '', "\u{200A}" => '',
		"\u{2009}" => '\,', "\u{2006}" => '\,', "\u{205F}" => '\:', "\u{2005}" => '\:', "\u{2004}" => '\;', "\u{2002}" => '\enspace ', "\u{2003}" => '\quad ', "\u{00A0}" => '~',
	];

	/** Functions with their own command */
	private const FUNCTIONS = ['arccos', 'arcsin', 'arctan', 'arg', 'cos', 'cosh', 'cot', 'coth', 'csc', 'deg', 'det', 'dim', 'exp', 'gcd',
		'hom', 'inf', 'ker', 'lg', 'lim', 'liminf', 'limsup', 'ln', 'log', 'max', 'min', 'Pr', 'sec', 'sin', 'sinh', 'sup', 'tan', 'tanh'];

	private const ACCENTS = [
		"\u{0302}" => '\hat', '^' => '\hat', 'ˆ' => '\hat', "\u{0303}" => '\tilde', '~' => '\tilde', '˜' => '\tilde', "\u{0304}" => '\bar', "\u{0305}" => '\overline', '¯' => '\bar', '‾' => '\bar',
		"\u{0307}" => '\dot', '˙' => '\dot', "\u{0308}" => '\ddot', '¨' => '\ddot', "\u{20DB}" => '\dddot', "\u{0301}" => '\acute', '´' => '\acute', "\u{0300}" => '\grave', '`' => '\grave',
		"\u{0306}" => '\breve', '˘' => '\breve', "\u{030C}" => '\check', 'ˇ' => '\check', "\u{030A}" => '\mathring', "\u{20D7}" => '\vec', '→' => '\vec', '⃑' => '\vec',
		"\u{20D6}" => '\overleftarrow', "\u{20E1}" => '\overleftrightarrow',
	];

	private const WIDE_ACCENTS = ['\hat' => '\widehat', '\tilde' => '\widetilde', '\bar' => '\overline', '\vec' => '\overrightarrow'];

	private const GROUP_CHARS = ['⏟' => '\underbrace', '⏞' => '\overbrace', '→' => '\overrightarrow', '←' => '\overleftarrow', '↔' => '\overleftrightarrow',
		'⎵' => '\underline', '⎴' => '\overline', '̲' => '\underline', '̅' => '\overline'];

	private const DELIMITERS = ['(' => '(', ')' => ')', '[' => '[', ']' => ']', '{' => '\{', '}' => '\}', '|' => '|', '‖' => '\|', '∥' => '\|',
		'⟨' => '\langle', '⟩' => '\rangle', '〈' => '\langle', '〉' => '\rangle', '<' => '\langle', '>' => '\rangle', '⌈' => '\lceil', '⌉' => '\rceil',
		'⌊' => '\lfloor', '⌋' => '\rfloor', '/' => '/', '\\' => '\backslash', '↑' => '\uparrow', '↓' => '\downarrow', '⟦' => '[', '⟧' => ']', '' => '.'];

	private const LARGE_OPERATORS = ['∑', '∏', '∐', '⋃', '⋂', '⋁', '⋀', '⨁', '⨂'];

	/** @var string|null number of the equation, written as "#(1)" in Word */
	private $label = null;

	/**
	 * @param \DOMElement $math m:oMath
	 * @return array{0: string, 1: ?string} TeX and number of the equation, if it has one
	 */
	public static function convert(\DOMElement $math): array {
		$converter = new self();
		$tex = $converter->children($math);
		return [trim(preg_replace('/ {2,}/', ' ', $tex)), $converter->label];
	}

	private function children(?\DOMElement $element): string {
		if (!$element) return '';
		$tex = '';
		$nodes = [];
		foreach ($element->childNodes as $child) {
			if ($child instanceof \DOMElement) $nodes[] = $child;
		}
		foreach ($nodes as $i => $node) {
			// Consecutive runs with the same formatting are one text: "s", "e", "n"
			$tex = self::join($tex, $this->element($node));
		}
		return $tex;
	}

	/** Join two pieces of TeX; a space separates a command from a following letter */
	private static function join(string $a, string $b): string {
		if ($a !== '' && $b !== '' && preg_match('/\\\\[A-Za-z]+$/', $a) && preg_match('/^[A-Za-z]/', $b)) return $a . ' ' . $b;
		return $a . $b;
	}

	private function element(\DOMElement $node): string {
		if ($node->namespaceURI === self::W_NS) {
			// Text typed with the format of the paragraph inside an equation
			return $node->localName === 'r' ? $this->text($this->runText($node, self::W_NS)) : '';
		}
		if ($node->namespaceURI !== self::M_NS || substr($node->localName, -2) === 'Pr') return '';

		switch ($node->localName) {
			case 'r': return $this->run($node);
			case 'f': return $this->fraction($node);
			case 'rad':
				$degree = $this->isOn($this->property($node, 'degHide')) ? '' : $this->part($node, 'deg');
				return '\sqrt' . ($degree !== '' ? '[' . $degree . ']' : '') . '{' . $this->part($node, 'e') . '}';
			case 'sSup': return $this->base($node) . $this->superscript($this->part($node, 'sup'));
			case 'sSub': return $this->base($node) . '_{' . $this->part($node, 'sub') . '}';
			case 'sSubSup': return $this->base($node) . '_{' . $this->part($node, 'sub') . '}' . $this->superscript($this->part($node, 'sup'));
			case 'sPre': return '{}_{' . $this->part($node, 'sub') . '}^{' . $this->part($node, 'sup') . '}' . $this->base($node);
			case 'nary': return $this->nary($node);
			case 'd': return $this->delimiters($node);
			case 'm': return '\begin{matrix}' . $this->matrixRows($node) . '\end{matrix}';
			case 'eqArr': return $this->equationArray($node);
			case 'func': return $this->func($node);
			case 'limLow': return $this->limit($node, '_');
			case 'limUpp': return $this->limit($node, '^');
			case 'acc': return $this->accent($node);
			case 'bar':
				return ($this->property($node, 'pos') === 'top' ? '\overline' : '\underline') . '{' . $this->part($node, 'e') . '}';
			case 'groupChr': return $this->groupChar($node);
			case 'borderBox': return '\boxed{' . $this->part($node, 'e') . '}';
			case 'phant':
				$content = $this->part($node, 'e');
				return $this->property($node, 'show') === '0' ? '\phantom{' . $content . '}' : $content;
			default: return $this->children($node);
		}
	}

	private function fraction(\DOMElement $node): string {
		$num = $this->part($node, 'num');
		$den = $this->part($node, 'den');
		switch ($this->property($node, 'type')) {
			case 'noBar': return '{' . $num . ' \atop ' . $den . '}';
			case 'lin':
			case 'skw': return '{' . $num . '}/{' . $den . '}';
			default: return '\frac{' . $num . '}{' . $den . '}';
		}
	}

	private function superscript(string $content): string {
		// x' is the same as x^{\prime}; the apostrophe is already a superscript
		return preg_match("/^'+$/", $content) ? $content : '^{' . $content . '}';
	}

	/** Base of a script: braces unless it is one character or command */
	private function base(\DOMElement $node): string {
		$base = $this->part($node, 'e');
		if ($base === '') return '{}';
		return preg_match('/^(\\\\[A-Za-z]+|\\\\?.|\\\\(mathbf|mathrm|mathbb|mathcal|mathfrak|boldsymbol)\{[^{}]*\})$/u', $base) ||
			preg_match('/^\\\\left.*\\\\right(\\\\[A-Za-z|{}]+|.)$/s', $base) && substr_count($base, '\left') === 1 ? $base : '{' . $base . '}';
	}

	private function nary(\DOMElement $node): string {
		// Without m:chr it is an integral; an empty m:chr hides the operator
		$chr = $this->property($node, 'chr');
		$operator = $chr === null ? '\int' : ($chr === '' ? '{}' : (self::SYMBOLS[$chr] ?? $chr));
		$limits = $this->property($node, 'limLoc');
		$isLarge = in_array($chr, self::LARGE_OPERATORS, true);
		if ($limits === 'undOvr' && !$isLarge) $operator .= '\limits';
		if ($limits === 'subSup' && $isLarge) $operator .= '\nolimits';
		$sub = $this->isOn($this->property($node, 'subHide')) ? '' : $this->part($node, 'sub');
		$sup = $this->isOn($this->property($node, 'supHide')) ? '' : $this->part($node, 'sup');
		if ($sub !== '') $operator .= '_{' . $sub . '}';
		if ($sup !== '') $operator .= '^{' . $sup . '}';
		return self::join($operator, $this->part($node, 'e'));
	}

	private function delimiters(\DOMElement $node): string {
		$begin = $this->property($node, 'begChr') ?? '(';
		$end = $this->property($node, 'endChr') ?? ')';
		$separator = $this->property($node, 'sepChr') ?? '|';
		$parts = $this->elements($node, 'e');

		// Matrices and cases have their own environments
		if (count($parts) === 1) {
			$inner = $this->onlyChild($parts[0]);
			if ($inner && $inner->localName === 'm') {
				$environment = ['()' => 'pmatrix', '[]' => 'bmatrix', '{}' => 'Bmatrix', '||' => 'vmatrix', '‖‖' => 'Vmatrix'][$begin . $end] ?? null;
				if ($environment) return "\\begin{{$environment}}" . $this->matrixRows($inner) . "\\end{{$environment}}";
			}
			if ($inner && $inner->localName === 'eqArr' && $begin === '{' && $end === '') {
				return '\begin{cases}' . $this->arrayRows($inner) . '\end{cases}';
			}
			$fraction = $inner && $inner->localName === 'f' && $this->property($inner, 'type') === 'noBar';
			if ($fraction && $begin . $end === '()') {
				return '\binom{' . $this->part($inner, 'num') . '}{' . $this->part($inner, 'den') . '}';
			}
		}

		$separator = $separator === '' ? ' ' : ($separator === '|' || $separator === '∣' ? ' \middle| ' : (self::SYMBOLS[$separator] ?? $separator));
		$content = implode($separator, array_map(fn ($part) => $this->children($part), $parts));
		return self::join(self::join('\left' . (self::DELIMITERS[$begin] ?? '.'), $content), '\right' . (self::DELIMITERS[$end] ?? '.'));
	}

	private function matrixRows(\DOMElement $matrix): string {
		$rows = [];
		foreach ($this->elements($matrix, 'mr') as $row) {
			$rows[] = implode(' & ', array_map(fn ($cell) => $this->children($cell), $this->elements($row, 'e')));
		}
		return ' ' . implode(' \\\\ ', $rows) . ' ';
	}

	private function arrayRows(\DOMElement $array): string {
		$rows = [];
		foreach ($this->elements($array, 'e') as $row) $rows[] = $this->children($row);
		// "&" marks the alignment points in the text of the rows: there it is not a literal character
		return ' ' . str_replace('\&', '&', implode(' \\\\ ', $rows)) . ' ';
	}

	private function equationArray(\DOMElement $node): string {
		$rows = $this->elements($node, 'e');
		if (count($rows) === 1) {
			// Word numbers an equation with an array of one row that ends in "#(1)"
			$tex = $this->children($rows[0]);
			if (preg_match('/^(.*?)\\\\#(.+)$/s', $tex, $matches)) {
				$this->label = trim(str_replace(['\left', '\right', '\mathrm', '\text', '{', '}', '\\'], '', $matches[2]));
				$tex = $matches[1];
			}
			return str_replace('\&', '', $tex);
		}
		return '\begin{aligned}' . $this->arrayRows($node) . '\end{aligned}';
	}

	private function func(\DOMElement $node): string {
		$name = $this->part($node, 'fName');
		$argument = $this->part($node, 'e');
		if (preg_match('/^\\\\mathrm\{([A-Za-z ]+)\}$/', $name, $matches) || preg_match('/^([A-Za-z]{2,})$/', $name, $matches)) {
			$name = $this->functionName($matches[1]);
		}
		return $name . (preg_match('/^(\\\\left|[({\[])/', $argument) || $argument === '' ? '' : ' ') . $argument;
	}

	private function functionName(string $name): string {
		return in_array($name, self::FUNCTIONS, true) ? '\\' . $name : '\operatorname{' . $name . '}';
	}

	/** Text below (lim under "x→0") or above another one */
	private function limit(\DOMElement $node, string $script): string {
		$base = $this->part($node, 'e');
		$limit = $this->part($node, 'lim');
		if (preg_match('/^\\\\mathrm\{([A-Za-z ]+)\}$/', $base, $matches) || preg_match('/^([A-Za-z]{2,})$/', $base, $matches)) {
			$name = $this->functionName($matches[1]);
			return (str_starts_with($name, '\operatorname') ? '\operatorname*{' . $matches[1] . '}' : $name) . $script . '{' . $limit . '}';
		}
		if (preg_match('/^\\\\(under|over)brace\{/', $base) || preg_match('/^\\\\(' . implode('|', self::FUNCTIONS) . ')$/', $base)) {
			return $base . $script . '{' . $limit . '}';
		}
		return ($script === '_' ? '\underset{' : '\overset{') . $limit . '}{' . $base . '}';
	}

	private function accent(\DOMElement $node): string {
		$content = $this->part($node, 'e');
		$command = self::ACCENTS[$this->property($node, 'chr') ?? "\u{0302}"] ?? null;
		if (!$command) return $content;
		if (!preg_match('/^(\\\\[A-Za-z]+|.|\\\\math[a-z]+\{.\})$/u', $content)) $command = self::WIDE_ACCENTS[$command] ?? $command;
		return $command . '{' . $content . '}';
	}

	private function groupChar(\DOMElement $node): string {
		$chr = $this->property($node, 'chr') ?? '⏟';
		$content = $this->part($node, 'e');
		if ($this->property($node, 'pos') === 'top' || !in_array($chr, ['→', '←', '↔'], true)) {
			if ($command = self::GROUP_CHARS[$chr] ?? null) return $command . '{' . $content . '}';
		}
		// Arrow with a text above or below
		$symbol = self::SYMBOLS[$chr] ?? $chr;
		return ($this->property($node, 'pos') === 'top' ? '\underset{' : '\overset{') . $content . '}{' . $symbol . '}';
	}

	private function run(\DOMElement $run): string {
		$text = $this->runText($run, self::M_NS);
		if ($text === '') return '';
		$properties = $this->elements($run, 'rPr')[0] ?? null;
		$value = function (string $name) use ($properties): ?string {
			$element = $properties ? ($this->elements($properties, $name)[0] ?? null) : null;
			return $element ? $element->getAttributeNS(self::M_NS, 'val') : null;
		};
		if ($properties && $this->elements($properties, 'nor') && !in_array($value('nor'), ['0', 'off', 'false'], true)) return $this->text($text);

		$style = $value('sty');
		$script = $value('scr');
		// Bold set with the format of the text instead of the one of the equation
		$wordBold = $style === null && $run->getElementsByTagNameNS(self::W_NS, 'b')->length > 0;

		$tex = '';
		foreach ($this->tokens($text) as [$isWord, $token]) {
			$piece = $isWord ? $token : $this->symbols($token);
			if ($isWord && preg_match('/[^\x00-\x7F]/', $token)) {
				$piece = $this->text($token);
			} elseif ($isWord && $style === 'p' && in_array($token, self::FUNCTIONS, true)) {
				$piece = '\\' . $token;
			} elseif ($script === 'double-struck' && $isWord) {
				$piece = '\mathbb{' . $token . '}';
			} elseif ($script === 'script' && $isWord) {
				$piece = '\mathcal{' . $token . '}';
			} elseif ($script === 'fraktur' && $isWord) {
				$piece = '\mathfrak{' . $token . '}';
			} elseif ($style === 'b' && $isWord) {
				$piece = '\mathbf{' . $token . '}';
			} elseif (($style === 'bi' || $style === 'b' || $wordBold) && ($isWord || preg_match('/^\\\\[A-Za-z]+$/', $piece))) {
				$piece = '\boldsymbol{' . $piece . '}';
			} elseif ($style === 'p' && $isWord) {
				$piece = '\mathrm{' . $token . '}';
			}
			$tex = self::join($tex, $piece);
		}
		// Decimal comma: without braces TeX leaves a space after it
		return preg_replace('/(?<=\d),(?=\d)/', '{,}', $tex);
	}

	/**
	 * Split a text in words (letters) and symbols. The alphabets of the "Mathematical alphanumeric
	 * symbols" block (𝑥, 𝐱, 𝔁…) are the letters of the keyboard with a style.
	 *
	 * @return array[] [is a word, text]
	 */
	private function tokens(string $text): array {
		$text = preg_replace_callback('/[\x{1D400}-\x{1D7FF}ℎ]/u', function ($matches) {
			if ($matches[0] === 'ℎ') return 'h';
			return class_exists(\Normalizer::class) ? \Normalizer::normalize($matches[0], \Normalizer::FORM_KC) : $matches[0];
		}, $text);
		$tokens = [];
		foreach (preg_split('/([A-Za-zÀ-ÖØ-öø-ÿ]+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
			if ($i % 2) {
				$tokens[] = [true, $part];
				continue;
			}
			foreach (mb_str_split($part) as $char) $tokens[] = [false, $char];
		}
		return $tokens;
	}

	private function symbols(string $text): string {
		$tex = '';
		foreach (mb_str_split($text) as $char) $tex = self::join($tex, self::SYMBOLS[$char] ?? $char);
		return $tex;
	}

	/** Normal text inside an equation */
	private function text(string $text): string {
		if (trim($text) === '') return $text === '' ? '' : '\ ';
		$escape = ['\\' => '\textbackslash ', '{' => '\{', '}' => '\}', '$' => '\$', '%' => '\%', '&' => '\&', '#' => '\#', '_' => '\_', '^' => '', '~' => ' '];
		return '\text{' . strtr($text, $escape) . '}';
	}

	private function runText(\DOMElement $run, string $namespace): string {
		$text = '';
		foreach ($run->childNodes as $child) {
			if (!$child instanceof \DOMElement) continue;
			if ($child->localName === 't') $text .= $child->textContent;
			elseif ($child->localName === 'tab') $text .= ' ';
		}
		return $text;
	}

	/** @return \DOMElement[] */
	private function elements(\DOMElement $parent, string $name): array {
		$found = [];
		foreach ($parent->childNodes as $child) {
			if ($child instanceof \DOMElement && $child->localName === $name && $child->namespaceURI === self::M_NS) $found[] = $child;
		}
		return $found;
	}

	private function part(\DOMElement $node, string $name): string {
		return $this->children($this->elements($node, $name)[0] ?? null);
	}

	/** The only element of $node that is not a property, or null */
	private function onlyChild(\DOMElement $node): ?\DOMElement {
		$children = [];
		foreach ($node->childNodes as $child) {
			if ($child instanceof \DOMElement && substr($child->localName, -2) !== 'Pr') $children[] = $child;
		}
		return count($children) === 1 ? $children[0] : null;
	}

	/** Value of a property (m:fPr/m:type...); null if it is not set, "1" if it has no value */
	private function property(\DOMElement $node, string $name): ?string {
		$properties = $this->elements($node, $node->localName . 'Pr')[0] ?? null;
		$element = $properties ? ($this->elements($properties, $name)[0] ?? null) : null;
		if (!$element) return null;
		if ($element->hasAttributeNS(self::M_NS, 'val')) return $element->getAttributeNS(self::M_NS, 'val');
		return in_array($name, ['chr', 'begChr', 'endChr', 'sepChr'], true) ? '' : '1';
	}

	private function isOn(?string $value): bool {
		return in_array($value, ['1', 'on', 'true'], true);
	}
}
