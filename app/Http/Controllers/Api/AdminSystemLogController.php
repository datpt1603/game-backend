<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AdminAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AdminSystemLogController extends Controller
{
    private const MAX_TAIL_BYTES = 524288; // 512 KB

    private const ALLOWED_LEVELS = [
        'debug',
        'info',
        'notice',
        'warning',
        'error',
        'critical',
        'alert',
        'emergency',
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $admin = $request->user();
        if (! $admin instanceof AdminAccount || ! $admin->is_master) {
            throw new ApiException('Chỉ admin master mới được xem file log hệ thống.', 403);
        }

        $validated = $request->validate([
            'file' => ['nullable', 'string', 'max:64', 'regex:/^laravel(?:-\d{4}-\d{2}-\d{2})?\.log$/'],
            'lines' => ['nullable', 'integer', 'min:20', 'max:500'],
            'level' => ['nullable', Rule::in(array_merge(['all'], self::ALLOWED_LEVELS))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $logsDir = storage_path('logs');
        $files = $this->listLogFiles($logsDir);

        $requestedFile = $validated['file'] ?? null;
        $selectedFile = null;

        if ($requestedFile !== null) {
            $match = collect($files)->firstWhere('name', $requestedFile);
            if ($match === null) {
                return response()->json([
                    'files' => $files,
                    'selected_file' => $requestedFile,
                    'lines_limit' => (int) ($validated['lines'] ?? 200),
                    'truncated' => false,
                    'entries' => [],
                ]);
            }
            $selectedFile = $match['name'];
        } elseif ($files !== []) {
            $selectedFile = $files[0]['name'];
        }

        $linesLimit = (int) ($validated['lines'] ?? 200);
        if ($selectedFile === null) {
            return response()->json([
                'files' => [],
                'selected_file' => null,
                'lines_limit' => $linesLimit,
                'truncated' => false,
                'entries' => [],
            ]);
        }

        $realDir = realpath($logsDir);
        $realPath = realpath($logsDir.DIRECTORY_SEPARATOR.$selectedFile);
        if ($realDir === false
            || $realPath === false
            || ! str_starts_with($realPath, $realDir.DIRECTORY_SEPARATOR)
            || ! is_readable($realPath)) {
            throw new ApiException('Không thể đọc file log được yêu cầu.', 404);
        }

        [$content, $truncated] = $this->readTail($realPath, self::MAX_TAIL_BYTES);
        $entries = $this->parseEntries($content);

        $levelFilter = isset($validated['level']) && $validated['level'] !== 'all'
            ? strtoupper($validated['level'])
            : null;
        $search = isset($validated['search']) ? trim($validated['search']) : '';

        if ($levelFilter !== null || $search !== '') {
            $entries = array_values(array_filter(
                $entries,
                static function (array $entry) use ($levelFilter, $search): bool {
                    if ($levelFilter !== null && $entry['level'] !== $levelFilter) {
                        return false;
                    }

                    if ($search !== '' && stripos($entry['raw'], $search) === false) {
                        return false;
                    }

                    return true;
                },
            ));
        }

        $entries = array_slice(array_reverse($entries), 0, $linesLimit);

        return response()->json([
            'files' => $files,
            'selected_file' => $selectedFile,
            'lines_limit' => $linesLimit,
            'truncated' => $truncated,
            'entries' => $entries,
        ]);
    }

    /**
     * @return array<int, array{name: string, size: int, updated_at: string}>
     */
    private function listLogFiles(string $logsDir): array
    {
        if (! is_dir($logsDir)) {
            return [];
        }

        $realDir = realpath($logsDir);
        if ($realDir === false) {
            return [];
        }

        $items = [];
        $entries = scandir($realDir);
        if ($entries === false) {
            return [];
        }

        foreach ($entries as $name) {
            if (preg_match('/^laravel(?:-\d{4}-\d{2}-\d{2})?\.log$/', $name) !== 1) {
                continue;
            }

            $path = $realDir.DIRECTORY_SEPARATOR.$name;
            if (! is_file($path)) {
                continue;
            }

            $mtime = filemtime($path);
            $size = filesize($path);

            $items[] = [
                'name' => $name,
                'size' => $size === false ? 0 : $size,
                'updated_at' => Carbon::createFromTimestamp($mtime === false ? time() : $mtime)->toIso8601String(),
                '_sort' => $mtime === false ? 0 : $mtime,
            ];
        }

        usort($items, static function (array $a, array $b): int {
            $nameCompare = strcmp($b['name'], $a['name']);

            return $nameCompare !== 0 ? $nameCompare : ($b['_sort'] <=> $a['_sort']);
        });

        return array_map(
            static fn (array $item): array => [
                'name' => $item['name'],
                'size' => $item['size'],
                'updated_at' => $item['updated_at'],
            ],
            $items,
        );
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function readTail(string $path, int $maxBytes): array
    {
        $size = filesize($path);
        if ($size === false || $size === 0) {
            return ['', false];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new ApiException('Không thể mở file log.', 500);
        }

        $truncated = $size > $maxBytes;
        try {
            if ($truncated) {
                fseek($handle, -$maxBytes, SEEK_END);
                // Discard the potentially cut first line.
                fgets($handle);
            }

            $content = stream_get_contents($handle);
        } finally {
            fclose($handle);
        }

        return [$content === false ? '' : $content, $truncated];
    }

    /**
     * @return array<int, array{timestamp: string|null, env: string|null, level: string, message: string, raw: string}>
     */
    private function parseEntries(string $content): array
    {
        if (trim($content) === '') {
            return [];
        }

        $lines = preg_split("/\r\n|\r|\n/", $content) ?: [];
        $entries = [];
        $current = null;
        $headerPattern = '/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?)\]\s+([^\s.]+)\.([A-Z]+):\s?(.*)$/';

        foreach ($lines as $line) {
            if (preg_match($headerPattern, $line, $matches) === 1) {
                if ($current !== null) {
                    $entries[] = $this->finalizeEntry($current);
                }

                $current = [
                    'timestamp' => $matches[1],
                    'env' => $matches[2],
                    'level' => $matches[3],
                    'message' => $matches[4],
                    'raw' => $line,
                ];
            } elseif ($current !== null) {
                $current['message'] .= "\n".$line;
                $current['raw'] .= "\n".$line;
            } elseif (trim($line) !== '') {
                $current = [
                    'timestamp' => null,
                    'env' => null,
                    'level' => 'INFO',
                    'message' => $line,
                    'raw' => $line,
                ];
            }
        }

        if ($current !== null) {
            $entries[] = $this->finalizeEntry($current);
        }

        return $entries;
    }

    /**
     * @param  array{timestamp: string|null, env: string|null, level: string, message: string, raw: string}  $entry
     * @return array{timestamp: string|null, env: string|null, level: string, message: string, raw: string}
     */
    private function finalizeEntry(array $entry): array
    {
        $entry['message'] = $this->redactSecrets(trim($entry['message']));
        $entry['raw'] = $this->redactSecrets(trim($entry['raw']));

        return $entry;
    }

    private function redactSecrets(string $text): string
    {
        $patterns = [
            '/((?:monetag_secret|adsgram_secret|bot_token|secret|password|token)\s*["\']?\s*[:=]\s*["\']?)([^"\'\s,&}]+)/i',
            '/(Authorization\s*:\s*Bearer\s+)([^\s"\']+)/i',
        ];

        $redacted = (string) preg_replace($patterns, '$1[REDACTED]', $text);

        return (string) preg_replace('/\bbot\d+:[A-Za-z0-9_-]{20,}/', 'bot[REDACTED]', $redacted);
    }
}
