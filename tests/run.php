<?php
/**
 * @file tests/run.php
 *
 * @brief runs the tests of tests/cases. Usage: php tests/run.php [name of the case]
 *
 * Each file of tests/cases returns an array: description => function that returns [expected, actual].
 */

error_reporting(E_ALL & ~E_DEPRECATED);
set_error_handler(function ($severity, $message, $file, $line) {
	if (!(error_reporting() & $severity) || $severity === E_USER_NOTICE) return true;
	throw new ErrorException($message, 0, $severity, $file, $line);
});

require_once __DIR__ . '/DocxBuilder.php';

/** Inner XML of the nodes found by an XPath expression, joined with "|" */
function xml(DOMDocument $document, string $expression = '//body'): string {
	$found = [];
	foreach ((new DOMXPath($document))->query($expression) as $node) {
		if (!$node instanceof DOMElement) {
			$found[] = $node->nodeValue;
			continue;
		}
		$inner = '';
		foreach ($node->childNodes as $child) $inner .= $document->saveXML($child);
		$found[] = trim(preg_replace('/>\s+</', '><', $inner));
	}
	return implode('|', $found);
}

$passed = $failed = 0;
foreach (glob(__DIR__ . '/cases/' . ($argv[1] ?? '*') . '.php') as $file) {
	echo basename($file, '.php') . "\n";
	foreach (require $file as $description => $test) {
		try {
			[$expected, $actual] = $test();
		} catch (Throwable $e) {
			[$expected, $actual] = ['no error', get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'];
		}
		if ($expected === $actual) {
			$passed++;
			echo "  ok    $description\n";
		} else {
			$failed++;
			echo "  FAIL  $description\n        expected: " . var_export($expected, true) . "\n        actual:   " . var_export($actual, true) . "\n";
		}
	}
}
echo "\n$passed passed, $failed failed\n";
exit($failed || !$passed ? 1 : 0);
