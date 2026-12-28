<?php

declare(strict_types=1);

namespace Streber\Tools;

/**
 * Reads which classes, functions and constants the files in /src/ declare, use and include.
 * Used for the class map and by tests/unit/AutoloadTest.php, never by streber itself.
 */
final class SourceFiles
{
    /** @var array<string, array{classes: list<string>, functions: list<string>, constants: list<string>, uses: list<array{string, string, int, int}>, requires: list<array{string, int, int}>, class_names: list<array{string, int}>}> */
    private array $files = [];

    public function __construct(private readonly string $src)
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));
            // libraries and the installer include their files themselves
            if (str_ends_with($path, '.php') && !preg_match('#^(lib|install)/#', $path)) {
                $this->files[$path] = $this->read((string) file_get_contents($file->getPathname()));
            }
        }
        ksort($this->files);
        foreach ($this->files as $path => &$file) {
            foreach ($file['requires'] as &$require) {
                // __DIR__ . '/file.php'
                if (!isset($this->files[$require[0]]) && isset($this->files[dirname($path) . '/' . $require[0]])) {
                    $require[0] = dirname($path) . '/' . $require[0];
                }
            }
        }
    }

    /** @return array<string, string> file of each class, relative to /src/ */
    public function getClassMap(): array
    {
        $map = [];
        foreach ($this->files as $path => $file) {
            // index.php includes one of them, depending on the settings
            if (preg_match('#^db/db_\w+_class\.php$#', $path)) {
                continue;
            }
            foreach ($file['classes'] as $class) {
                if (isset($map[$class])) {
                    throw new \RuntimeException("$class is declared in $map[$class] and $path");
                }
                $map[$class] = $path;
            }
        }
        ksort($map);
        return $map;
    }

    /** the content of src/std/class_map.inc.php */
    public function renderClassMap(): string
    {
        $lines = '';
        foreach ($this->getClassMap() as $class => $path) {
            $lines .= sprintf("    %-42s => '%s',\n", "'$class'", $path);
        }
        return "<?php\n# written by \"composer classmap\", do not edit\nreturn [\n$lines];\n";
    }

    /**
     * Functions and constants are not loaded automatically, so their file has to be included
     * at the beginning of the file which uses them, or in the same function.
     *
     * @return list<string> what has been forgotten
     */
    public function findMissingRequires(): array
    {
        $providers = [];
        foreach ($this->files as $path => $file) {
            foreach (['functions', 'constants'] as $kind) {
                foreach ($file[$kind] as $name) {
                    $providers[$kind][$kind === 'functions' ? strtolower($name) : $name][] = $path;
                }
            }
        }
        $always = $this->getAlwaysLoaded();
        $missing = [];
        foreach ($this->files as $path => $file) {
            foreach ($file['uses'] as [$kind, $name, $scope, $line]) {
                $from = $providers[$kind][$kind === 'functions' ? strtolower($name) : $name] ?? [];
                if (!$from || array_intersect($from, $always) || in_array($path, $from, true)) {
                    continue;
                }
                foreach ($file['requires'] as [$required, $required_scope]) {
                    if (in_array($required_scope, [0, $scope], true) && array_intersect($from, $this->follow([$required]))) {
                        continue 2;
                    }
                }
                $missing[] = "$path:$line uses $name of " . implode(' or ', $from);
            }
        }
        return $missing;
    }

    /** @return list<string> includes of files which are loaded anyway, "file:line includes file" */
    public function findNeedlessRequires(): array
    {
        $always = $this->getAlwaysLoaded();
        $needless = [];
        foreach ($this->files as $path => $file) {
            foreach ($file['requires'] as [$required, , $line]) {
                $only_classes = isset($this->files[$required]) && !$this->files[$required]['functions'] && !$this->getSharedConstants($required);
                if ($required === 'std/class_map.inc.php') {
                    continue;
                }
                if ($only_classes || (in_array($required, $always, true) && !in_array($path, $always, true))) {
                    $needless[] = "$path:$line includes $required";
                }
            }
        }
        return $needless;
    }

    /**
     * The names are not case-sensitive in PHP, but they are for the class map.
     *
     * @return list<string>
     */
    public function findWrongCase(): array
    {
        $classes = [];
        foreach (array_keys($this->getClassMap()) as $class) {
            $classes[strtolower($class)] = $class;
        }
        $wrong = [];
        foreach ($this->files as $path => $file) {
            foreach ($file['class_names'] as [$name, $line]) {
                $class = $classes[strtolower($name)] ?? $name;
                if ($class !== $name) {
                    $wrong[] = "$path:$line $name instead of $class";
                }
            }
        }
        return $wrong;
    }

    /** @return list<string> constants of a file which are used in other files */
    private function getSharedConstants(string $path): array
    {
        $shared = [];
        foreach ($this->files as $other => $file) {
            if ($other !== $path) {
                $shared = array_merge($shared, array_intersect($this->files[$path]['constants'], array_column($file['uses'], 1)));
            }
        }
        return $shared;
    }

    /** @return list<string> what index.php includes for each page */
    private function getAlwaysLoaded(): array
    {
        $index = $this->read((string) file_get_contents(dirname($this->src) . '/public/index.php'));
        return $this->follow(array_column($index['requires'], 0));
    }

    /**
     * @param list<string> $paths
     * @return list<string> with everything these files include at their beginning
     */
    private function follow(array $paths): array
    {
        $found = [];
        while ($paths) {
            $path = array_shift($paths);
            if (isset($found[$path]) || !isset($this->files[$path])) {
                continue;
            }
            $found[$path] = true;
            foreach ($this->files[$path]['requires'] as [$required, $scope]) {
                if ($scope === 0) {
                    $paths[] = $required;
                }
            }
        }
        return array_keys($found);
    }

    private function read(string $code): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($code),
            fn($token) => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])
        ));
        $file = ['classes' => [], 'functions' => [], 'constants' => [], 'uses' => [], 'requires' => [], 'class_names' => []];
        $depth = 0;
        $class_depth = null;        // of the body
        $scope = 0;                 // line of the current function, 0 outside
        $scope_depth = null;
        $pending = null;
        foreach ($tokens as $i => $token) {
            $before = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;
            if ($token->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
                if ($pending === 'class') {
                    $class_depth = $depth;
                } elseif ($pending) {
                    [$scope, $scope_depth] = [$pending, $depth];
                }
                $pending = null;
            } elseif ($token->is('}')) {
                if ($depth === $scope_depth) {
                    [$scope, $scope_depth] = [0, null];
                } elseif ($depth === $class_depth) {
                    $class_depth = null;
                }
                $depth--;
            } elseif ($token->is(';') && $pending !== 'class') {
                $pending = null;    // abstract function
            } elseif ($token->is([T_CLASS, T_INTERFACE, T_TRAIT]) && !$before?->is(T_DOUBLE_COLON) && $next?->is(T_STRING)) {
                $file['classes'][] = $next->text;
                $pending = 'class';
            } elseif ($token->is(T_FUNCTION) && $scope === 0) {
                $name = $next?->is(T_STRING) ? $next : ($tokens[$i + 2] ?? null);
                if ($class_depth === null && $name?->is(T_STRING)) {
                    $file['functions'][] = $name->text;
                }
                $pending = $token->line;
            } elseif ($token->is([T_REQUIRE_ONCE, T_REQUIRE, T_INCLUDE_ONCE, T_INCLUDE])) {
                // the last text in: confGet('DIR_STREBER') . 'db/class_task.inc.php'
                $path = '';
                for ($j = $i + 1; isset($tokens[$j]) && !$tokens[$j]->is(';'); $j++) {
                    if ($tokens[$j]->is(T_CONSTANT_ENCAPSED_STRING)) {
                        $path = trim($tokens[$j]->text, '"\'');
                    }
                }
                $file['requires'][] = [preg_replace('#^(\./|/?\.\./|/src/|/)#', '', $path), $scope, $token->line];
            } elseif ($token->is(T_STRING)) {
                if ($before?->is([T_NEW, T_EXTENDS, T_INSTANCEOF]) || $next?->is([T_DOUBLE_COLON, T_VARIABLE])) {
                    $file['class_names'][] = [$token->text, $token->line];
                }
                if ($before?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CLASS, T_CONST])) {
                    continue;
                }
                if (strtolower($token->text) === 'define' && $next?->is('(') && $tokens[$i + 2]->is(T_CONSTANT_ENCAPSED_STRING)) {
                    $file['constants'][] = trim($tokens[$i + 2]->text, '"\'');
                } elseif (!$next?->is(T_DOUBLE_COLON)) {
                    $file['uses'][] = [$next?->is('(') ? 'functions' : 'constants', $token->text, $scope, $token->line];
                }
            }
        }
        return $file;
    }
}
