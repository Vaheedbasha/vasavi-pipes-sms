<?php

namespace App\Services\Analytics;

use App\Support\FinancialYear;

/** Normalised, validated filter set shared by every analytics page, chart, table and export. */
final class AnalyticsFilters
{
    /**
     * @param  array<int, int>  $compare  financial-year start years to compare (may be empty)
     */
    public function __construct(
        public readonly ?string $from = null,
        public readonly ?string $to = null,
        public readonly ?int $fy = null,
        public readonly ?int $departmentId = null,
        public readonly ?string $machine = null, // machine id or 'none'
        public readonly ?int $categoryId = null,
        public readonly ?int $itemId = null,
        public readonly ?int $supplierId = null,
        public readonly ?int $uomId = null,
        public readonly array $compare = [],
    ) {}

    /** @param  array<string, mixed>|null  $state */
    public static function fromArray(?array $state): self
    {
        $state ??= [];
        $int = fn ($k) => isset($state[$k]) && $state[$k] !== '' && $state[$k] !== null ? (int) $state[$k] : null;

        $fyRaw = $state['fy'] ?? FinancialYear::current();
        $fy = ($fyRaw === 'all' || $fyRaw === '' || $fyRaw === null) ? null : (int) $fyRaw;

        $from = ! empty($state['from']) ? (string) $state['from'] : null;
        $to = ! empty($state['to']) ? (string) $state['to'] : null;

        $machine = $state['machine'] ?? null;
        $machine = ($machine === 'none') ? 'none' : (($machine !== null && $machine !== '') ? (string) (int) $machine : null);

        $compare = collect($state['compare'] ?? [])->map(fn ($v) => (int) $v)->filter()->unique()->values();
        // At most four years are compared; when more are ticked, the four newest stay.
        $compare = ($compare->count() > 4 ? $compare->sort()->slice(-4) : $compare)->values()->all();

        return new self($from, $to, $fy, $int('department'), $machine, $int('category'), $int('item'), $int('supplier'), $int('uom'), $compare);
    }

    /** Explicit dates win over the financial year; no FY and no dates means all time. @return array{0: ?string, 1: ?string} */
    public function dateRange(): array
    {
        if ($this->from || $this->to) {
            return [$this->from, $this->to];
        }

        return $this->fy ? FinancialYear::range($this->fy) : [null, null];
    }

    public function withRange(?string $from, ?string $to): self
    {
        return new self($from, $to, null, $this->departmentId, $this->machine, $this->categoryId, $this->itemId, $this->supplierId, $this->uomId, []);
    }

    public function withUom(?int $uomId): self
    {
        return new self($this->from, $this->to, $this->fy, $this->departmentId, $this->machine, $this->categoryId, $this->itemId, $this->supplierId, $uomId, $this->compare);
    }

    public function describe(): string
    {
        [$from, $to] = $this->dateRange();
        $parts = [($from || $to) ? 'Period: '.($from ?? 'start').' to '.($to ?? 'today') : 'Period: all time'];
        if (! $this->from && ! $this->to && $this->fy) {
            $parts[0] = FinancialYear::label($this->fy).' ('.$parts[0].')';
        }

        return implode(' · ', $parts);
    }
}
