<?php

/**
 * CI only (.github/workflows/ci.yml: backend-tests, tests-app-role, tests-app-role-reads): one part of the default suites.
 *
 *     php tests/ci-shard.php 2/3
 *
 * Rewrites phpunit.xml of this checkout: the Unit and Feature suites keep only the files of the given part, everything
 * else (the env, the Redis suite) stays. Every *Test.php of those directories is in exactly one part: the files are dealt
 * out by size, largest first, there and back (1 2 3 3 2 1 ...), so the parts take about the same time. Deterministic: the
 * parts run on different machines, each works out the whole deal and takes its own.
 */
[$part, $parts] = array_map(intval(...), explode('/', $argv[1] ?? '') + [0, 0]);
if ($parts < 1 || $part < 1 || $part > $parts) {
    fwrite(STDERR, "usage: php tests/ci-shard.php <part>/<parts>\n");
    exit(2);
}

$root = dirname(__DIR__);
$xml = file_get_contents("$root/phpunit.xml");

$files = [];
foreach (['Unit', 'Feature'] as $suite) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/tests/$suite", FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), 'Test.php')) {
            $files[substr($file->getPathname(), strlen($root) + 1)] = $file->getSize();
        }
    }
}
uksort($files, fn (string $a, string $b): int => [$files[$b], $a] <=> [$files[$a], $b]);

$mine = ['Unit' => [], 'Feature' => []];
foreach (array_keys($files) as $i => $path) {
    $k = $i % (2 * $parts);
    if (($k < $parts ? $k : 2 * $parts - 1 - $k) === $part - 1) {
        $mine[explode('/', $path)[1]][] = $path;
    }
}

foreach ($mine as $suite => $paths) {
    sort($paths);
    $list = implode("\n", array_map(fn (string $path): string => "            <file>$path</file>", $paths));
    $xml = str_replace("            <directory>tests/$suite</directory>", $list, $xml, $replaced);
    if ($replaced !== 1 || $paths === []) {
        fwrite(STDERR, "phpunit.xml: the suite $suite is not one <directory>tests/$suite</directory>, or its part is empty\n");
        exit(1);
    }
}
file_put_contents("$root/phpunit.xml", $xml);
echo "part $part of $parts: ", count($mine['Unit']) + count($mine['Feature']), ' of ', count($files), " test files\n";
