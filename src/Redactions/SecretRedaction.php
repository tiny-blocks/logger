<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Redactions;

use TinyBlocks\Logger\Exceptions\NegativeMaskLength;
use TinyBlocks\Logger\Internal\Redactor\ComposedRedaction;
use TinyBlocks\Logger\Internal\Redactor\FieldMatcher;
use TinyBlocks\Logger\Internal\Redactor\MaskingRule;
use TinyBlocks\Logger\Internal\Redactor\Rules;
use TinyBlocks\Logger\Internal\Redactor\RuleSet;
use TinyBlocks\Logger\Internal\Redactor\SecretRule;

/**
 * Masks credential field values entirely, leaving neither the value nor its length visible.
 *
 * <p>A secret carries no operational meaning once logged, and its length is itself a clue, so the
 * mask is fixed. The default field list follows the naming conventions credentials travel under
 * rather than a fixed set of names, which is what covers the field nobody remembered to declare.</p>
 */
final readonly class SecretRedaction implements ComposedRedaction
{
    private const array DEFAULT_FIELDS = [
        'cvc',
        'cvv',
        'jwt',
        'otp',
        'pwd',
        '*_pwd',
        'bearer',
        '*token*',
        '*apikey*',
        '*cookie*',
        '*passwd*',
        '*secret*',
        'passcode',
        '*api_key*',
        'phpsessid',
        '*password*',
        '*credential',
        '*access_key*',
        '*passphrase*',
        '*privatekey*',
        '*private_key*',
        '*signing_key*',
        '*authorization*',
        '*encryption_key*'
    ];
    private const array DEFAULT_CONTAINERS = ['*credentials*'];
    private const int DEFAULT_FIXED_MASK_LENGTH = 8;

    private function __construct(private RuleSet $rules)
    {
    }

    /**
     * Creates a SecretRedaction from the fields to mask and the length of the fixed mask.
     *
     * <p>Whatever a covered field holds is masked, so the values of an array with text keys are hidden too
     * and only its keys stay.</p>
     *
     * @param string[] $fields The field names whose values are masked, wildcards accepted.
     * @param int $fixedMaskLength The number of mask characters emitted for every value.
     * @return SecretRedaction The created instance.
     * @throws NegativeMaskLength If the length is negative.
     */
    public static function from(array $fields, int $fixedMaskLength = self::DEFAULT_FIXED_MASK_LENGTH): SecretRedaction
    {
        return new SecretRedaction(
            rules: RuleSet::single(
                rule: new SecretRule(
                    mask: Mask::fixed(length: $fixedMaskLength),
                    fields: new FieldMatcher(fields: $fields)
                )
            )
        );
    }

    /**
     * Builds a SecretRedaction covering the field name patterns credentials commonly travel under.
     *
     * <p>A field named after <code>credentials</code> also groups what is not a secret, such as the name of
     * the user, so an array with text keys under it is masked only where its keys are covered.</p>
     *
     * @return SecretRedaction The created instance.
     */
    public static function default(): SecretRedaction
    {
        $mask = Mask::fixed();

        return new SecretRedaction(
            rules: RuleSet::from(
                rules: Rules::of(
                    new SecretRule(mask: $mask, fields: new FieldMatcher(fields: self::DEFAULT_FIELDS)),
                    new MaskingRule(
                        mask: $mask,
                        fields: new FieldMatcher(fields: self::DEFAULT_CONTAINERS),
                        visibility: Visibility::none()
                    )
                )
            )
        );
    }

    public function core(): Redaction
    {
        return $this->rules;
    }

    public function redact(array $payload): array
    {
        return $this->rules->redact(payload: $payload);
    }
}
