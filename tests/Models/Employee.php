<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

final class Employee
{
    public array $peers = [];

    public function __construct(public string $name)
    {
    }

    public static function groupOf(int $size): Employee
    {
        $employees = array_map(
            static fn(int $number): Employee => new Employee(name: (string)$number),
            range(1, $size)
        );

        foreach ($employees as $employee) {
            $employee->peers = $employees;
        }

        return $employees[0];
    }
}
