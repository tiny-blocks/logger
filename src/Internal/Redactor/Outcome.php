<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use Closure;

final readonly class Outcome
{
    private function __construct(
        public Effect $effect,
        public Rule $within,
        public array $contents,
        public array $renderings
    ) {
    }

    public static function kept(Rule $within): Outcome
    {
        return new Outcome(effect: Effect::KEPT, within: $within, contents: [], renderings: []);
    }

    public static function hidden(Rule $within, Closure|TextPattern $rendering): Outcome
    {
        return new Outcome(effect: Effect::HIDDEN, within: $within, contents: [], renderings: [$rendering]);
    }

    public static function opened(Rule $within, ScopedRedaction $content): Outcome
    {
        return new Outcome(effect: Effect::KEPT, within: $within, contents: [$content], renderings: []);
    }

    public static function removed(Rule $within): Outcome
    {
        return new Outcome(effect: Effect::REMOVED, within: $within, contents: [], renderings: []);
    }

    public static function concealed(Rule $within, Closure $rendering): Outcome
    {
        return new Outcome(effect: Effect::CONCEALED, within: $within, contents: [], renderings: [$rendering]);
    }
}
