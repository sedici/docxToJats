<?php
/** Equations of Word */

$r = fn (...$a) => DocxBuilder::r(...$a);
$p = fn (...$a) => DocxBuilder::p(...$a);
$t = fn ($text, $pr = '') => '<m:r>' . ($pr ? "<m:rPr>$pr</m:rPr>" : '') . '<m:t>' . htmlspecialchars($text) . '</m:t></m:r>';
$e = fn ($xml, $name = 'e') => "<m:$name>$xml</m:$name>";
$pr = fn ($name, array $values) => "<m:{$name}Pr>" . implode('', array_map(fn ($k, $v) => "<m:$k m:val=\"$v\"/>", array_keys($values), $values)) . "</m:{$name}Pr>";
$math = fn ($xml) => "<m:oMath>$xml</m:oMath>";
$body = fn ($xml, $expression = '//body') => xml((new DocxBuilder($xml))->convert(), $expression);
$tex = fn ($xml) => html_entity_decode($body($p($math($xml)), '//tex-math'));

$plain = '<m:sty m:val="p"/>';
$frac = fn ($a, $b, $type = null) => '<m:f>' . ($type ? $pr('f', ['type' => $type]) : '') . $e($a, 'num') . $e($b, 'den') . '</m:f>';
$sup = fn ($a, $b) => '<m:sSup>' . $e($a) . $e($b, 'sup') . '</m:sSup>';
$sub = fn ($a, $b) => '<m:sSub>' . $e($a) . $e($b, 'sub') . '</m:sSub>';
$delim = fn ($xml, $b = null, $x = null) => '<m:d>' . ($b === null ? '' : $pr('d', ['begChr' => $b, 'endChr' => $x])) . $e($xml) . '</m:d>';
$matrix = '<m:m><m:mr>' . $e($t('a')) . $e($t('b')) . '</m:mr><m:mr>' . $e($t('c')) . $e($t('d')) . '</m:mr></m:m>';
$cases = [
	'fraction' => ['\frac{a}{b+1}', $frac($t('a'), $t('b+1'))],
	'linear fraction' => ['{a}/{b}', $frac($t('a'), $t('b'), 'lin')],
	'binomial' => ['\binom{n}{k}', $delim($frac($t('n'), $t('k'), 'noBar'))],
	'square root and root with degree' => ['\sqrt{x}+\sqrt[3]{y}', '<m:rad>' . $pr('rad', ['degHide' => 1]) . '<m:deg/>' . $e($t('x')) . '</m:rad>' . $t('+') . '<m:rad>' . $e($t('3'), 'deg') . $e($t('y')) . '</m:rad>'],
	'scripts' => ['x^{2}+a_{ij}+{ab}^{n}', $sup($t('x'), $t('2')) . $t('+') . $sub($t('a'), $t('ij')) . $t('+') . $sup($t('ab'), $t('n'))],
	'subscript and superscript' => ['\sigma_{i}^{2}', '<m:sSubSup>' . $e($t('σ')) . $e($t('i'), 'sub') . $e($t('2'), 'sup') . '</m:sSubSup>'],
	'prescripts' => ['{}_{6}^{14}\mathrm{C}', '<m:sPre>' . $e($t('6'), 'sub') . $e($t('14'), 'sup') . $e($t('C', $plain)) . '</m:sPre>'],
	'sum' => ['\sum_{i=1}^{n}x_{i}', '<m:nary>' . $pr('nary', ['chr' => '∑', 'limLoc' => 'undOvr']) . $e($t('i=1'), 'sub') . $e($t('n'), 'sup') . $e($sub($t('x'), $t('i'))) . '</m:nary>'],
	'integral without operator character' => ['\int_{0}^{\infty}f\left(x\right)dx', '<m:nary>' . $pr('nary', ['limLoc' => 'subSup']) . $e($t('0'), 'sub') . $e($t('∞'), 'sup') . $e($t('f') . $delim($t('x')) . $t('dx')) . '</m:nary>'],
	'operator without limits' => ['\prod p', '<m:nary>' . $pr('nary', ['chr' => '∏', 'subHide' => 1, 'supHide' => 1]) . '<m:sub/><m:sup/>' . $e($t('p')) . '</m:nary>'],
	'delimiters' => ['\left[a\right]\left\{b\right\}\left|c\right|\left\langle d\right\rangle', $delim($t('a'), '[', ']') . $delim($t('b'), '{', '}') . $delim($t('c'), '|', '|') . $delim($t('d'), '⟨', '⟩')],
	'delimiter with separator' => ['P\left(A \middle| B\right)', $t('P') . '<m:d>' . $e($t('A')) . $e($t('B')) . '</m:d>'],
	'matrices' => ['\begin{pmatrix} a & b \\\\ c & d \end{pmatrix}\begin{bmatrix} a & b \\\\ c & d \end{bmatrix}', $delim($matrix) . $delim($matrix, '[', ']')],
	'cases' => ['f=\begin{cases} 1, &x>0 \\\\ 0, &x\leq0 \end{cases}', $t('f=') . $delim('<m:eqArr>' . $e($t('1, &x>0')) . $e($t('0, &x≤0')) . '</m:eqArr>', '{', '')],
	'aligned equations' => ['\begin{aligned} a&=1 \\\\ b&=2 \end{aligned}', '<m:eqArr>' . $e($t('a&=1')) . $e($t('b&=2')) . '</m:eqArr>'],
	'functions' => ['\sin x+\log_{2} 8+\operatorname{sen} y', '<m:func>' . $e($t('sin', $plain), 'fName') . $e($t('x')) . '</m:func>' . $t('+') . '<m:func>' . $e($sub($t('log', $plain), $t('2')), 'fName') . $e($t('8')) . '</m:func>' . $t('+') . '<m:func>' . $e($t('sen', $plain), 'fName') . $e($t('y')) . '</m:func>'],
	'limit' => ['\lim_{x\rightarrow0} f', '<m:func>' . $e('<m:limLow>' . $e($t('lim', $plain)) . $e($t('x→0'), 'lim') . '</m:limLow>', 'fName') . $e($t('f')) . '</m:func>'],
	'accents' => ['\hat{y}+\vec{v}+\overline{AB}+\dot{x}', '<m:acc>' . $e($t('y')) . '</m:acc>' . $t('+') . '<m:acc>' . $pr('acc', ['chr' => "\u{20D7}"]) . $e($t('v')) . '</m:acc>' . $t('+') . '<m:bar>' . $pr('bar', ['pos' => 'top']) . $e($t('AB')) . '</m:bar>' . $t('+') . '<m:acc>' . $pr('acc', ['chr' => "\u{0307}"]) . $e($t('x')) . '</m:acc>'],
	'brace with text' => ['\underbrace{a+b}_{n}', '<m:limLow>' . $e('<m:groupChr>' . $pr('groupChr', ['chr' => '⏟']) . $e($t('a+b')) . '</m:groupChr>') . $e($t('n'), 'lim') . '</m:limLow>'],
	'styles' => ['\mathbf{A}\mathbb{R}\mathcal{L}\mathrm{kg}\boldsymbol{\alpha}', $t('A', '<m:sty m:val="b"/>') . $t('R', '<m:scr m:val="double-struck"/>') . $t('L', '<m:scr m:val="script"/>') . $t('kg', $plain) . $t('α', '<m:sty m:val="bi"/>')],
	'normal text and special characters' => ['p=5\%\text{ si está húmedo}', $t('p=5%') . $t(' si está húmedo', '<m:nor/>')],
	'decimal comma' => ['x=3{,}14', $t('x=3,14')],
	'mathematical alphabets' => ['x+h', $t('𝑥+ℎ')],
	'unknown structure keeps its text' => ['ab', '<m:nueva>' . $e($t('a')) . '</m:nueva>' . $t('b')],
	'tracked changes in an equation' => ['ac', $t('a') . '<w:del w:id="1">' . $t('b') . '</w:del><w:ins w:id="2">' . $t('c') . '</w:ins>'],
];
$tests = [];
foreach ($cases as $name => [$expected, $xml]) $tests["TeX: $name"] = fn () => [$expected, $tex($xml)];

$ref = fn ($name) => '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText> REF ' . $name . ' \h </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r>' . $r('(1)') . '<w:r><w:fldChar w:fldCharType="end"/></w:r>';
$seq = '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText> SEQ Ecuación </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r>' . $r('1') . '<w:r><w:fldChar w:fldCharType="end"/></w:r>';
$cell = fn ($xml) => "<w:tc><w:tcPr/>$xml</w:tc>";

return $tests + [
	'equation in the line of the text' => fn () => [
		'<p>donde <inline-formula><tex-math>x^{2}</tex-math></inline-formula> es el área</p>',
		$body($p($r('donde ') . $math($sup($t('x'), $t('2'))) . $r(' es el área'))),
	],
	'equation alone in its paragraph' => fn () => [
		'<p>A</p><disp-formula id="eq1"><tex-math>a</tex-math></disp-formula><disp-formula id="eq2"><tex-math>b</tex-math></disp-formula>',
		$body($p($r('A')) . $p($math($t('a'))) . $p('<m:oMathPara>' . $math($t('b')) . '</m:oMathPara>')),
	],
	'equation in its own line inside a paragraph' => fn () => [
		'<p>Entonces</p><disp-formula id="eq1"><tex-math>a</tex-math></disp-formula><p>y por lo tanto</p>',
		$body($p($r('Entonces') . '<m:oMathPara>' . $math($t('a')) . '</m:oMathPara>' . $r('y por lo tanto'))),
	],
	'number typed after the equation, and cross-reference' => fn () => [
		'<disp-formula id="eq1"><label>(1)</label><tex-math>a</tex-math></disp-formula><p>Ver <xref ref-type="disp-formula" rid="eq1">(1)</xref></p>',
		$body($p($math($t('a')) . '<w:r><w:tab/></w:r><w:bookmarkStart w:id="1" w:name="_Ref1"/>' . $r('(') . $seq . $r(')') . '<w:bookmarkEnd w:id="1"/>') . $p($r('Ver ') . $ref('_Ref1'))),
	],
	'number written with # in Word' => fn () => [
		'<disp-formula id="eq1"><label>(2)</label><tex-math>E=m</tex-math></disp-formula>',
		$body($p('<m:oMathPara>' . $math('<m:eqArr>' . $e($t('E=m#') . $delim($t('2'))) . '</m:eqArr>') . '</m:oMathPara>')),
	],
	'equation and number in a table' => fn () => [
		'<disp-formula id="eq1"><label>(3)</label><tex-math>a</tex-math></disp-formula>',
		$body('<w:tbl><w:tblGrid/><w:tr>' . $cell($p('')) . $cell($p($math($t('a')))) . $cell($p($r('(3)'))) . '</w:tr></w:tbl>'),
	],
	'equations in the cells of a table and in lists stay in the text' => fn () => [
		'<inline-formula><tex-math>a</tex-math></inline-formula>|<inline-formula><tex-math>b</tex-math></inline-formula>',
		$body('<w:tbl><w:tblGrid/><w:tr>' . $cell($p($math($t('a')))) . $cell($p($r('x'))) . '</w:tr></w:tbl>' .
			$p($math($t('b')), '', '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr>'), '//td/p[inline-formula]|//list-item/p'),
	],
	'fields keep their text' => fn () => [
		'<p>Caso 1 y 7</p>',
		$body($p($r('Caso ') . $seq . $r(' y ') . '<w:fldSimple w:instr=" SEQ x ">' . $r('7') . '</w:fldSimple>')),
	],
];
