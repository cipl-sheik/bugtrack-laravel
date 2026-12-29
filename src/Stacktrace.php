<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking;

use ErrorException;
use Throwable;

final class Stacktrace
{
    public const MAX_FRAMES = 30;

    public const CONTEXT_LINES = 5;

    public function __construct(private Options $options)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function frames(Throwable $e): array
    {
        $originAbs = $this->sourceFile($e->getFile());
        $originLine = $e->getLine();
        $origin = $this->relative($originAbs);
        $frames = [array_merge([
            'filename' => $origin,
            'function' => $this->culprit($e),
            'lineno' => $originLine,
            'in_app' => $this->isInApp($origin),
        ], $this->sourceSnippet($originAbs, $originLine))];

        $added = 1;
        foreach ($e->getTrace() as $frame) {
            if ($this->isLibraryCall($frame)) {
                continue;
            }
            if ($added >= self::MAX_FRAMES) {
                break;
            }
            $abs = isset($frame['file']) ? $this->sourceFile((string) $frame['file']) : '';
            $line = (int) ($frame['line'] ?? 0);
            if ($abs === $originAbs && $line === $originLine) {
                continue;
            }
            $file = $abs !== '' ? $this->relative($abs) : '';
            $frames[] = array_merge([
                'filename' => $file,
                'function' => $this->frameFunction($frame),
                'class' => (string) ($frame['class'] ?? ''),
                'lineno' => $line,
                'in_app' => $this->isInApp($file),
            ], $this->sourceSnippet($abs, $line));
            $added++;
        }

        return $frames;
    }

    public function culprit(Throwable $e): string
    {
        foreach ($e->getTrace() as $frame) {
            if ($this->isLibraryCall($frame)) {
                continue;
            }

            return $this->frameFunction($frame);
        }

        return '';
    }

    public function relative(string $file): string
    {
        if ($file === '') {
            return '';
        }

        $normalized = str_replace('\\', '/', $file);
        $base = $this->options->projectRoot();
        $prefix = $base !== '' ? $base.'/' : '';

        if ($prefix !== '/' && $prefix !== '' && str_starts_with($normalized, $prefix)) {
            return substr($normalized, strlen($prefix));
        }

        return $normalized;
    }

    public function sourceFile(string $file): string
    {
        if ($file === '' || ! is_file($file)) {
            return $file;
        }

        $contents = @file_get_contents($file);
        if ($contents !== false && preg_match('#/\*\*PATH (.+?) ENDPATH\*\*/#', $contents, $matches) === 1) {
            return $matches[1];
        }

        return $file;
    }

    /**
     * @return array{
     *     error_file: string,
     *     error_line: int,
     *     pre_context: list<string>,
     *     context_line: string,
     *     post_context: list<string>,
     *     context: list<array{line_number: int, line_content: string, is_error_line: bool}>
     * }
     */
    public function errorFileDetails(Throwable $e): array
    {
        $abs = $this->sourceFile($e->getFile());
        $line = $e->getLine();
        $snippet = $this->sourceSnippet($abs, $line);

        return [
            'error_file' => $this->relative($abs),
            'error_line' => $line,
            'pre_context' => $snippet['pre_context'],
            'context_line' => $snippet['context_line'],
            'post_context' => $snippet['post_context'],
            'context' => $this->codeContext($abs, $line),
        ];
    }

    public function exceptionType(Throwable $e): string
    {
        if ($e instanceof ErrorException) {
            return $this->severityName($e->getSeverity());
        }

        return $e::class;
    }

    public function level(Throwable $e): string
    {
        if ($e instanceof \Error) {
            return 'fatal';
        }

        if ($e instanceof ErrorException) {
            if ($this->isFatalSeverity($e->getSeverity())) {
                return 'fatal';
            }
            $warning = E_WARNING | E_USER_WARNING | E_CORE_WARNING | E_COMPILE_WARNING;
            if (($e->getSeverity() & $warning) !== 0) {
                return 'warning';
            }
        }

        return 'error';
    }

    public function isFatalSeverity(int $severity): bool
    {
        $fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;

        return ($severity & $fatal) !== 0;
    }

    /**
     * @param array<string, mixed> $frame
     */
    public function frameFunction(array $frame): string
    {
        $function = (string) ($frame['function'] ?? '');
        if (! isset($frame['class'])) {
            return $function;
        }

        return $frame['class'].($frame['type'] ?? '::').$function;
    }

    /**
     * @return array{pre_context: list<string>, context_line: string, post_context: list<string>}
     */
    public function sourceSnippet(string $file, int $line, int $around = self::CONTEXT_LINES): array
    {
        $empty = [
            'pre_context' => [],
            'context_line' => '',
            'post_context' => [],
        ];

        if ($file === '' || $line < 1 || $this->isLibraryFile($file)) {
            return $empty;
        }

        $lines = @file($file);
        if ($lines === false || ! isset($lines[$line - 1])) {
            return $empty;
        }

        $start = max(1, $line - $around);
        $end = min(count($lines), $line + $around);
        $pre = [];
        $post = [];

        for ($n = $start; $n < $line; $n++) {
            $pre[] = rtrim($lines[$n - 1], "\r\n");
        }

        for ($n = $line + 1; $n <= $end; $n++) {
            $post[] = rtrim($lines[$n - 1], "\r\n");
        }

        return [
            'pre_context' => $pre,
            'context_line' => rtrim($lines[$line - 1], "\r\n"),
            'post_context' => $post,
        ];
    }

    /**
     * @param array<string, mixed> $frame
     */
    private function isLibraryCall(array $frame): bool
    {
        $file = isset($frame['file']) ? (string) $frame['file'] : '';
        if ($this->isLibraryFile($file)) {
            return true;
        }

        $class = (string) ($frame['class'] ?? '');

        return $class !== '' && str_starts_with($class, 'Ciplnew\\BugTracking\\');
    }

    private function isLibraryFile(string $file): bool
    {
        if ($file === '') {
            return false;
        }

        $normalized = str_replace('\\', '/', $file);

        return str_contains($normalized, '/Ciplnew/BugTracking/')
            || str_contains($normalized, '/bugtrack-laravel/src/');
    }

    private function isInApp(string $file): bool
    {
        if ($file === '') {
            return false;
        }

        $normalized = str_replace('\\', '/', $file);

        return ! str_starts_with($normalized, 'vendor/') && ! str_contains($normalized, '/vendor/');
    }

    /**
     * @return list<array{line_number: int, line_content: string, is_error_line: bool}>
     */
    private function codeContext(string $file, int $errorLine, int $around = self::CONTEXT_LINES): array
    {
        $snippet = $this->sourceSnippet($file, $errorLine, $around);
        $context = [];
        $number = max(1, $errorLine - count($snippet['pre_context']));

        foreach ($snippet['pre_context'] as $text) {
            $context[] = [
                'line_number' => $number,
                'line_content' => $text,
                'is_error_line' => false,
            ];
            $number++;
        }

        if ($snippet['context_line'] !== '' || $errorLine > 0) {
            $context[] = [
                'line_number' => $errorLine,
                'line_content' => $snippet['context_line'],
                'is_error_line' => true,
            ];
            $number = $errorLine + 1;
        }

        foreach ($snippet['post_context'] as $text) {
            $context[] = [
                'line_number' => $number,
                'line_content' => $text,
                'is_error_line' => false,
            ];
            $number++;
        }

        return $context;
    }

    private function severityName(int $severity): string
    {
        $names = [
            E_ERROR => 'E_ERROR',
            E_WARNING => 'E_WARNING',
            E_PARSE => 'E_PARSE',
            E_NOTICE => 'E_NOTICE',
            E_CORE_ERROR => 'E_CORE_ERROR',
            E_CORE_WARNING => 'E_CORE_WARNING',
            E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING => 'E_COMPILE_WARNING',
            E_USER_ERROR => 'E_USER_ERROR',
            E_USER_WARNING => 'E_USER_WARNING',
            E_USER_NOTICE => 'E_USER_NOTICE',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED => 'E_DEPRECATED',
            E_USER_DEPRECATED => 'E_USER_DEPRECATED',
        ];

        return $names[$severity] ?? 'ErrorException';
    }
}
