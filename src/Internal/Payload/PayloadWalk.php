<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use ReflectionReference;
use TinyBlocks\Logger\Internal\Redactor\Coverage;
use TinyBlocks\Logger\Internal\Redactor\Effect;
use TinyBlocks\Logger\Internal\Redactor\FieldPlan;

final readonly class PayloadWalk
{
    private const int MAXIMUM_DEPTH = 64;

    private function __construct(private Visits $visits, private ObjectReading $objects)
    {
    }

    public static function keeping(): PayloadWalk
    {
        return new PayloadWalk(visits: new Visits(), objects: new KeptObjects());
    }

    public static function opening(): PayloadWalk
    {
        $visits = new Visits();

        return new PayloadWalk(visits: $visits, objects: new OpenedObjects(visits: $visits));
    }

    public function from(array $payload, Coverage $coverage): array
    {
        return $coverage->over(walk: $this, depth: 1, payload: $payload);
    }

    public function branch(int|string $key, int $depth, array $payload, Coverage $coverage): mixed
    {
        if ($depth >= self::MAXIMUM_DEPTH) {
            return Marker::TOO_DEEP->value;
        }

        $branch = $payload[$key];
        $reference = ReflectionReference::fromArrayElement($payload, $key);

        return is_null($reference)
            ? $coverage->over(walk: $this, depth: ($depth + 1), payload: $branch)
            : $this->visits->visit(
                reading: fn(): array => $coverage->over(walk: $this, depth: ($depth + 1), payload: $branch),
                identity: $reference->getId()
            );
    }

    public function opaque(FieldPlan $plan, int $depth, mixed $value): mixed
    {
        return match (true) {
            is_null($value)                     => null,
            $plan->effect === Effect::CONCEALED => $plan->concealed(value: $value),
            default                             => $this->objects->read(
                plan: $plan,
                walk: $this,
                depth: $depth,
                value: $value
            )
        };
    }
}
