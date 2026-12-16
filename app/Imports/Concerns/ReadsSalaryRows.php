<?php

namespace App\Imports\Concerns;

use App\Models\User;
use RuntimeException;

trait ReadsSalaryRows
{
    /** @var string[] rows skipped because no active employee has that username or ID */
    public array $unmatched = [];

    /** Null when the employee is inactive, unknown or outside the user's branches. */
    private function employee(array $row, int $line): ?User
    {
        $id = $row['employee_id'] ?? null;
        $username = trim((string) ($row['username'] ?? ''));
        if (!$id && $username === '') throw new RuntimeException("employee_id or username is required on import row {$line}.");

        $query = User::query()->where('is_active', 1)->where('status', 'verified');
        $byId = $id && is_numeric($id) ? (clone $query)->whereKey((int) $id)->first() : null;
        $byUsername = $username !== '' ? (clone $query)->where('username', $username)->first() : null;
        if (($id && !$byId) || ($username !== '' && !$byUsername)) {
            $this->unmatched[] = $username !== '' ? $username : "ID {$id}";
            return null;
        }
        if ($byId && $byUsername && $byId->id !== $byUsername->id) {
            throw new RuntimeException("employee_id and username do not match on import row {$line}.");
        }

        return $byId ?: $byUsername;
    }

    /** Accepts Excel currency text such as "$1,250.00 "; "$ -" is how Excel shows an empty amount. */
    private function amount(mixed $value): mixed
    {
        if (!is_string($value)) return $value;
        // Accounting format: "($20)" is a negative amount.
        if (preg_match('/^\s*\((.+)\)\s*$/', $value, $parts)) {
            $positive = $this->amount($parts[1]);
            return is_numeric($positive) ? '-'.$positive : $value;
        }
        $text = preg_replace('/[\s\x{00A0}]+/u', '', mb_scrub($value, 'UTF-8'));
        if (in_array($text, ['', '$-', '-'], true)) return null;
        if (preg_match('/^\$?(\d{1,3}(?:,\d{3})+|\d+)(\.\d+)?$/', $text, $parts)) return str_replace(',', '', $parts[1]).($parts[2] ?? '');

        return $text;
    }

    public function unmatchedMessage(): string
    {
        if (!$this->unmatched) return '';
        return ' '.__('index.salary_import_unmatched', [
            'count' => count($this->unmatched),
            'employees' => implode(', ', array_slice($this->unmatched, 0, 20)).(count($this->unmatched) > 20 ? ', …' : ''),
        ]);
    }

    private function requireMatches(int $rows): void
    {
        if ($rows > 0 && count($this->unmatched) === $rows) throw new RuntimeException(trim($this->unmatchedMessage()));
    }
}
