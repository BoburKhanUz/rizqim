<?php

namespace App\Domain\Agents\Pay;

/**
 * Accounts, devices and doors joined into people (OpeningPeople): whatever two things have in common makes them one, whatever that one was
 * joined with before. A person counts once they have ordered, and not at all once one of them is left out.
 */
final class PeopleGroups
{
    /** @var array<string, string> */
    private array $parent = [];

    /** @var array<string, array{first: int|null, orders: int, out: bool, size: int}> by root; `first`: the order number */
    private array $groups = [];

    /** @var array<int, int> order id => its number */
    private array $numbers = [];

    private int $counted = 0;

    public function join(string $one, string $other): void
    {
        [$a, $b] = [$this->root($one), $this->root($other)];
        if ($a === $b) {
            return;
        }
        if ($this->groups[$a]['size'] < $this->groups[$b]['size']) {
            [$a, $b] = [$b, $a];
        }
        [$to, $from] = [$this->groups[$a], $this->groups[$b]];
        $this->counted -= (int) self::counts($to) + (int) self::counts($from);
        $this->parent[$b] = $a;
        unset($this->groups[$b]);
        $firsts = array_filter([$to['first'], $from['first']], fn (?int $first) => $first !== null);
        $this->put($a, ['first' => $firsts !== [] ? min($firsts) : null, 'orders' => $to['orders'] + $from['orders'], 'out' => $to['out'] || $from['out'], 'size' => $to['size'] + $from['size']]);
    }

    /** An order of $who, in the order they were delivered; what it shares with others joins them. */
    public function order(int $id, string $who, string ...$shares): void
    {
        $this->numbers[$id] = count($this->numbers);
        foreach ($shares as $share) {
            $this->join($who, $share);
        }
        $root = $this->root($who);
        $group = $this->groups[$root];
        $this->counted -= (int) self::counts($group);
        $this->put($root, ['first' => $group['first'] ?? $this->numbers[$id], 'orders' => $group['orders'] + 1] + $group);
    }

    public function leaveOut(string $who): void
    {
        $root = $this->root($who);
        $this->counted -= (int) self::counts($this->groups[$root]);
        $this->put($root, ['out' => true] + $this->groups[$root]);
    }

    public function counted(): int
    {
        return $this->counted;
    }

    /** Of the people who count. */
    public function orders(): int
    {
        return array_sum(array_column(array_filter($this->groups, self::counts(...)), 'orders'));
    }

    /**
     * @return list<int> the id of each person's first order, the earliest first
     */
    public function firstOrders(): array
    {
        $firsts = array_column(array_filter($this->groups, self::counts(...)), 'first');
        sort($firsts);
        $ids = array_flip($this->numbers);

        return array_map(fn (int $number) => $ids[$number], $firsts);
    }

    /**
     * @param  array{first: int|null, orders: int, out: bool, size: int}  $group
     */
    private function put(string $root, array $group): void
    {
        $this->groups[$root] = $group;
        $this->counted += (int) self::counts($group);
    }

    /**
     * @param  array{first: int|null, orders: int, out: bool, size: int}  $group
     */
    private static function counts(array $group): bool
    {
        return $group['first'] !== null && !$group['out'];
    }

    private function root(string $one): string
    {
        if (!isset($this->parent[$one])) {
            $this->parent[$one] = $one;
            $this->groups[$one] = ['first' => null, 'orders' => 0, 'out' => false, 'size' => 1];
        }
        while ($this->parent[$one] !== $one) {
            $one = $this->parent[$one] = $this->parent[$this->parent[$one]];
        }

        return $one;
    }
}
