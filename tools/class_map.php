<?php

/** writes src/std/class_map.inc.php, run it with "composer classmap" */

declare(strict_types=1);

require __DIR__ . '/SourceFiles.php';

$src = dirname(__DIR__) . '/src';
$files = new Streber\Tools\SourceFiles($src);
file_put_contents($src . '/std/class_map.inc.php', $files->renderClassMap());
echo count($files->getClassMap()), " classes\n";
