<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Logger\Exceptions\MalformedRedactionPattern;
use TinyBlocks\Logger\Exceptions\NegativeMaskLength;
use TinyBlocks\Logger\Exceptions\NegativeVisibleLength;
use TinyBlocks\Logger\Redactions\BirthDateRedaction;
use TinyBlocks\Logger\Redactions\DocumentRedaction;
use TinyBlocks\Logger\Redactions\EmailRedaction;
use TinyBlocks\Logger\Redactions\FilterExpressionRedaction;
use TinyBlocks\Logger\Redactions\GenericRedaction;
use TinyBlocks\Logger\Redactions\Mask;
use TinyBlocks\Logger\Redactions\NameRedaction;
use TinyBlocks\Logger\Redactions\PhoneRedaction;
use TinyBlocks\Logger\Redactions\PostalCodeRedaction;
use TinyBlocks\Logger\Redactions\QueryParametersRedaction;
use TinyBlocks\Logger\Redactions\QueryStringRedaction;
use TinyBlocks\Logger\Redactions\Redaction;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\Redactions\Visibility;
use TinyBlocks\Logger\StreamLogger;

final class RedactionsTest extends TestCase
{
    private InMemoryStream $logStream;

    protected function setUp(): void
    {
        $this->logStream = InMemoryStream::create();
    }

    protected function tearDown(): void
    {
        $this->logStream->close();
    }

    #[DataProvider('strategyDataProvider')]
    public function testRedactWhenAppliedAloneThenMasks(
        mixed $value,
        string $field,
        mixed $expected,
        Redaction $redaction
    ): void {
        /** @When applying the strategy by itself */
        $redacted = $redaction->redact([$field => $value]);

        /** @Then the field comes back redacted */
        self::assertSame([$field => $expected], $redacted);
    }

    public function testRedactWhenVisibleEdgesThenKeepsBothEnds(): void
    {
        /** @Given a structured logger keeping the head and the tail of the phone */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'contact-service')
            ->withRedactions(
                GenericRedaction::masking(
                    mask: Mask::proportional(),
                    fields: ['phone'],
                    visibility: Visibility::edges(prefixLength: 5, suffixLength: 4)
                )
            )
            ->build();

        /** @When logging with a phone field */
        $logger->info(message: 'contact.updated', context: ['phone' => '+5511999887766']);

        /** @Then both edges of the value stay visible and the middle is masked */
        self::assertStringContainsString('data={"phone":"+5511*****7766"}', $this->logStream->contents());
    }

    public function testRedactWhenFullMaskThenHidesTheValueLength(): void
    {
        /** @Given a structured logger masking two fields of different lengths with a fixed mask */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'audit-service')
            ->withRedactions(
                GenericRedaction::masking(mask: Mask::fixed(length: 4), fields: ['user_agent', 'session_id'])
            )
            ->build();

        /** @When logging with both fields and an unrelated one */
        $logger->info(message: 'request.received', context: [
            'user_agent' => 'Mozilla/5.0',
            'session_id' => 'abc',
            'route'      => '/v1/users'
        ]);

        /** @Then both masks have the same width regardless of the original length */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"user_agent":"****"', $output);
        self::assertStringContainsString('"session_id":"****"', $output);
        self::assertStringContainsString('"route":"/v1/users"', $output);
    }

    public function testRedactWhenValueIsNumericThenMasksItAsText(): void
    {
        /** @Given a structured logger with document redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'kyc-service')
            ->withRedactions(DocumentRedaction::default())
            ->build();

        /** @When logging with a document decoded from JSON as an integer */
        $logger->info(message: 'kyc.verified', context: ['document' => 12345678900, 'amount' => 100]);

        /** @Then the numeric document is masked as text and the unrelated number is preserved */
        self::assertStringContainsString('data={"document":"*********00","amount":100}', $this->logStream->contents());
    }

    #[DataProvider('secretNameDataProvider')]
    public function testRedactWhenFieldIsNamedAsASecretThenMasksIt(string $field): void
    {
        /** @Given the common secrets redaction */
        $redaction = SecretRedaction::default();

        /** @When redacting a field with a name secrets travel under */
        $redacted = $redaction->redact(payload: [$field => 'value']);

        /** @Then the value is masked */
        self::assertSame([$field => '********'], $redacted);
    }

    public function testRedactWhenListOfValuesThenMasksEachElement(): void
    {
        /** @Given a structured logger with phone redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'notification-service')
            ->withRedactions(PhoneRedaction::from(fields: ['phone'], visibleSuffixLength: 4))
            ->build();

        /** @When logging with a sensitive field holding a list of values */
        $logger->info(message: 'sms.queued', context: ['phone' => ['+5511999887766', '+5521988776655']]);

        /** @Then every element of the list is masked */
        $output = $this->logStream->contents();

        self::assertStringContainsString('data={"phone":["**********7766","**********6655"]}', $output);
        self::assertStringNotContainsString('+5511999887766', $output);
    }

    public function testRedactWhenValueIsNullThenLeavesItUntouched(): void
    {
        /** @Given a structured logger with document redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'kyc-service')
            ->withRedactions(DocumentRedaction::default())
            ->build();

        /** @When logging with a sensitive field holding no value */
        $logger->info(message: 'kyc.skipped', context: ['document' => null, 'status' => 'pending']);

        /** @Then the absent value is written as is */
        self::assertStringContainsString('data={"document":null,"status":"pending"}', $this->logStream->contents());
    }

    public function testRedactWhenWildcardFieldThenMasksEveryMatch(): void
    {
        /** @Given a structured logger with a name redaction targeting a field name pattern */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'messaging-service')
            ->withRedactions(NameRedaction::from(fields: ['*_name'], visiblePrefixLength: 2))
            ->build();

        /** @When logging with a matching field, a field that does not match, and a list */
        $logger->info(message: 'message.dispatched', context: [
            'client_name' => 'João Silva',
            'name'        => 'Maria',
            'tags'        => ['first', 'retry']
        ]);

        /** @Then only the matching field is masked */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"client_name":"Jo********"', $output);
        self::assertStringContainsString('"name":"Maria"', $output);

        /** @And the numeric keys of the list are matched against the pattern without failing */
        self::assertStringContainsString('"tags":["first","retry"]', $output);
    }

    public function testRedactWhenScopedThenMasksOnlyInsideTheScope(): void
    {
        /** @Given a structured logger masking the value field only under a document parent */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(
                GenericRedaction::under(
                    parent: 'document',
                    redaction: DocumentRedaction::from(fields: ['value'], visibleSuffixLength: 2)
                )
            )
            ->build();

        /** @When logging with the same field name inside and outside the scope */
        $logger->info(message: 'payment.created', context: [
            'document' => ['type' => 'cpf', 'value' => '12345678901'],
            'metadata' => ['value' => 'operational-marker'],
            'charge'   => ['document' => ['value' => '98765432100']]
        ]);

        /** @Then the value inside the scope is masked */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"document":{"type":"cpf","value":"*********01"}', $output);

        /** @And the value outside the scope is preserved */
        self::assertStringContainsString('"metadata":{"value":"operational-marker"}', $output);

        /** @And the scope is honored at any depth */
        self::assertStringContainsString('"charge":{"document":{"value":"*********00"}}', $output);
    }

    public function testRedactWhenFieldNameIsHugeThenItIsStillMasked(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @And a field name of many characters that ends in a covered word */
        $field = sprintf('%spassword', str_repeat('A', 65536));

        /** @When logging that field */
        $logger->info(message: 'entry.written', context: [$field => 1]);

        /** @Then the value is masked */
        self::assertStringContainsString('password":"********"}', $this->logStream->contents());
    }

    #[DataProvider('spellingDataProvider')]
    public function testRedactWhenSecretIsSpelledInAnyWayThenMasksIt(string $field): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging that field next to an ordinary one */
        $logger->info(message: 'entry.written', context: [$field => 'hunter2', 'plan' => 'saas']);

        /** @Then the field is masked and the other one is not */
        $template = 'data={"%s":"********","plan":"saas"}';

        self::assertStringContainsString(sprintf($template, $field), $this->logStream->contents());
    }

    public function testRedactWhenVisibleWordsThenMasksEachWordApart(): void
    {
        /** @Given a structured logger masking each word of a name with a fixed-width mask */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(
                GenericRedaction::masking(
                    mask: Mask::fixed(length: 3),
                    fields: ['name'],
                    visibility: Visibility::words(prefixLength: 2)
                )
            )
            ->build();

        /** @When logging with a name made of several words */
        $logger->info(message: 'user.created', context: ['name' => 'Gustavo Freze']);

        /** @Then every word keeps its own visible prefix */
        self::assertStringContainsString('data={"name":"Gu*** Fr***"}', $this->logStream->contents());
    }

    public function testRedactWhenPatternMatchesTextThenMasksTheMatch(): void
    {
        /** @Given a structured logger masking eleven-digit runs found in any text */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'error-service')
            ->withRedactions(GenericRedaction::replacing(pattern: '/\d{11}/', replacement: '[REDACTED]'))
            ->build();

        /** @When logging an exception message and a URI carrying the document */
        $logger->error(message: 'request.failed', context: [
            'message'  => 'Document 12345678901 is invalid.',
            'attempts' => 3,
            'nested'   => ['uri' => '/clients/12345678901']
        ]);

        /** @Then the match inside the free text is replaced */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"message":"Document [REDACTED] is invalid."', $output);

        /** @And the match inside the nested URI is replaced */
        self::assertStringContainsString('"nested":{"uri":"/clients/[REDACTED]"}', $output);

        /** @And values that are not text are left alone */
        self::assertStringContainsString('"attempts":3', $output);
    }

    #[DataProvider('ordinaryNameDataProvider')]
    public function testRedactWhenFieldOnlyResemblesASecretThenKeepsIt(string $field): void
    {
        /** @Given the common secrets redaction */
        $redaction = SecretRedaction::default();

        /** @When redacting a field with a name close to the one of a secret */
        $redacted = $redaction->redact(payload: [$field => 'value']);

        /** @Then the value stays readable */
        self::assertSame([$field => 'value'], $redacted);
    }

    public function testRedactWhenGlobHasNoMeaningThenItMatchesNothing(): void
    {
        /** @Given a structured logger masking the fields of an impossible range and of a valid name */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::masking(mask: Mask::fixed(), fields: ['x[z-a]*', '*token']))
            ->build();

        /** @When logging a field that resembles the range and the valid one */
        $logger->info(message: 'entry.written', context: ['xz' => 'a', 'token' => 'b']);

        /** @Then the valid name still protects its field */
        self::assertStringContainsString('data={"xz":"a","token":"********"}', $this->logStream->contents());
    }

    public function testRedactWhenMaskIsEmptyThenTheValueLeavesNoTrace(): void
    {
        /** @Given a secrets redaction with a mask of no characters */
        $redaction = SecretRedaction::from(fields: ['pin'], fixedMaskLength: 0);

        /** @When redacting a covered field */
        $redacted = $redaction->redact(payload: ['pin' => '1234']);

        /** @Then nothing takes the place of the value */
        self::assertSame(['pin' => ''], $redacted);
    }

    public function testRedactWhenUrlCarriesUserInformationThenDropsIt(): void
    {
        /** @Given a structured logger dropping query strings */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(QueryStringRedaction::default())
            ->build();

        /** @When logging URLs with user information, encoded and not */
        $logger->info(message: 'entry.written', context: [
            'dsn'     => 'amqp://user:p@ss@queue:5672/orders',
            'uri'     => 'https://user:pass@example.com/v1?page=2 and https://token@example.com',
            'body'    => 'https:\\/\\/user:pass@example.com\\/v1',
            'path'    => 'https://example.com/@user',
            'contact' => '<https://example.com>,user@example.com'
        ]);

        /** @Then the host and the path survive alone */
        self::assertStringContainsString('"dsn":"amqp://queue:5672/orders"', $this->logStream->contents());
        self::assertStringContainsString(
            '"uri":"https://example.com/v1? and https://example.com"',
            $this->logStream->contents()
        );
        self::assertStringContainsString('"body":"https:\\\\/\\\\/example.com\\\\/v1"', $this->logStream->contents());

        /** @And an at sign outside the authority is left alone */
        self::assertStringContainsString(
            '"path":"https://example.com/@user","contact":"<https://example.com>,user@example.com"',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenAllowListThenMasksEveryFieldOutsideIt(): void
    {
        /** @Given a structured logger allowing only the city and the state under the address */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(
                GenericRedaction::under(
                    parent: 'address',
                    redaction: GenericRedaction::keeping(fields: ['city', 'state'], mask: Mask::fixed(length: 3))
                )
            )
            ->build();

        /** @When logging with an address and a sibling field outside the scope */
        $logger->info(message: 'payment.created', context: [
            'address' => ['city' => 'São Paulo', 'state' => 'BR-SP', 'street' => 'Rua Example'],
            'name'    => 'Maria'
        ]);

        /** @Then the allowed fields survive and everything else in the scope is masked */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"city":"São Paulo","state":"BR-SP","street":"***"', $output);

        /** @And fields outside the scope are untouched */
        self::assertStringContainsString('"name":"Maria"', $output);
    }

    public function testRedactWhenPatternIsSerializedThenItStillApplies(): void
    {
        /** @Given a redaction that rewrites text */
        $redaction = GenericRedaction::replacing(pattern: '/\d+/', replacement: '#');

        /** @When serializing it and reading it back */
        $restored = unserialize(serialize($redaction));

        /** @Then it rewrites the text and leaves a number as it is */
        self::assertInstanceOf(GenericRedaction::class, $restored);
        self::assertSame(
            ['message' => 'order #', 'attempt' => 2],
            $restored->redact(payload: ['message' => 'order 42', 'attempt' => 2])
        );
    }

    public function testRedactWhenScopeHoldsScalarThenLeavesItUntouched(): void
    {
        /** @Given a structured logger masking the value field only under a document parent */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(
                GenericRedaction::under(
                    parent: 'document',
                    redaction: DocumentRedaction::from(fields: ['value'], visibleSuffixLength: 2)
                )
            )
            ->build();

        /** @When logging with the scope parent holding a scalar instead of a sub payload */
        $logger->info(message: 'payment.created', context: ['document' => 'plain-value']);

        /** @Then the scalar is written as is */
        self::assertStringContainsString('data={"document":"plain-value"}', $this->logStream->contents());
    }

    public function testRedactWhenCommonSecretsThenMasksEverySecretField(): void
    {
        /** @Given a structured logger with the common secrets redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'auth-service')
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging with one field per secret naming convention */
        $logger->info(message: 'auth.check', context: [
            'user_id'          => 'u-1',
            'credentials'      => 'basic',
            'access_token'     => 'at-1',
            'authorization'    => 'Bearer x',
            'client_secret'    => 'cs-1',
            'stripe_api_key'   => 'ak-1',
            'rsa_private_key'  => 'pk-1',
            'current_password' => 'pw-1'
        ]);

        /** @Then every secret field is fully masked */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"credentials":"********"', $output);
        self::assertStringContainsString('"access_token":"********"', $output);
        self::assertStringContainsString('"authorization":"********"', $output);
        self::assertStringContainsString('"client_secret":"********"', $output);
        self::assertStringContainsString('"stripe_api_key":"********"', $output);
        self::assertStringContainsString('"rsa_private_key":"********"', $output);
        self::assertStringContainsString('"current_password":"********"', $output);

        /** @And fields outside the convention are preserved */
        self::assertStringContainsString('"user_id":"u-1"', $output);
    }

    public function testRedactWhenFieldsRemovedThenDropsThemFromTheEntry(): void
    {
        /** @Given a structured logger dropping the trace and every token field */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'error-service')
            ->withRedactions(GenericRedaction::removing(fields: ['trace', '*_token']))
            ->build();

        /** @When logging with those fields at the root and nested */
        $logger->error(message: 'request.failed', context: [
            'message' => 'boom',
            'trace'   => '#0 stack',
            'nested'  => ['access_token' => 'at-1', 'id' => '7']
        ]);

        /** @Then the dropped fields leave no trace in the entry */
        self::assertStringContainsString('data={"message":"boom","nested":{"id":"7"}}', $this->logStream->contents());
    }

    public function testRedactWhenPatternExceedsItsLimitThenHidesTheText(): void
    {
        /** @Given a structured logger rewriting with a pattern that backtracks without end */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::replacing(pattern: '/(?:\D+|<\d+>)*[!?]/', replacement: '#'))
            ->build();

        /** @When logging text that exhausts the engine */
        $logger->info(message: 'entry.written', context: ['message' => 'foobar foobar foobar', 'plan' => 'x!']);

        /** @Then the text is not written as if it were clean */
        self::assertStringContainsString(
            'data={"message":"[unreadable text]","plan":"#"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenSeparatorsKeptThenPreservesPunctuation(): void
    {
        /** @Given a structured logger masking a postal code while keeping its separators */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(
                GenericRedaction::masking(
                    mask: Mask::preservingSeparators(),
                    fields: ['postal_code', 'reference', 'coordinates'],
                    visibility: Visibility::edges(prefixLength: 3)
                )
            )
            ->build();

        /** @When logging with a formatted postal code, an accented reference, and a coordinate */
        $logger->info(message: 'address.saved', context: [
            'postal_code' => '01310-100',
            'reference'   => 'Rua Açaí, 42',
            'coordinates' => 'S 23° 33'
        ]);

        /** @Then digits are hidden and the separator survives */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"postal_code":"013**-***"', $output);

        /** @And accented letters are hidden as single characters */
        self::assertStringContainsString('"reference":"Rua ****, **"', $output);

        /** @And symbols outside the letter and digit categories survive */
        self::assertStringContainsString('"coordinates":"S 2*° **"', $output);
    }

    public function testRedactWhenCredentialsAreNamedThenMasksTheWholeMap(): void
    {
        /** @Given a secrets redaction told to cover the credentials */
        $redaction = SecretRedaction::from(fields: ['credentials']);

        /** @When redacting credentials that carry a user */
        $redacted = $redaction->redact(payload: ['credentials' => ['user' => 'ana', 'pin' => 1234]]);

        /** @Then every value below them is masked */
        self::assertSame(['credentials' => ['user' => '********', 'pin' => '********']], $redacted);
    }

    public function testRedactWhenMapOfValuesThenDescendsInsteadOfMasking(): void
    {
        /** @Given a structured logger with document redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'kyc-service')
            ->withRedactions(DocumentRedaction::default())
            ->build();

        /** @When logging with a sensitive field holding a map instead of a value */
        $logger->info(message: 'kyc.verified', context: [
            'document' => ['type' => 'cnpj', 'value' => '12345678000199', 'issued_at' => '2020-01-01']
        ]);

        /** @Then the map is descended into, so the fields that carry their own meaning survive */
        self::assertStringContainsString(
            'data={"document":{"type":"cnpj","value":"12345678000199","issued_at":"2020-01-01"}}',
            $this->logStream->contents()
        );
    }

    #[DataProvider('secretMapDataProvider')]
    public function testRedactWhenSecretHoldsAMapThenMasksEveryValueBelow(
        string $field,
        array $secret,
        array $expected
    ): void {
        /** @Given the common secrets redaction */
        $redaction = SecretRedaction::default();

        /** @When redacting a secret field that groups several values */
        $redacted = $redaction->redact(payload: ['id' => 7, $field => $secret]);

        /** @Then every value below it is masked and the keys stay */
        self::assertSame(['id' => 7, $field => $expected], $redacted);
    }

    public function testRedactWhenTextIsNotUtf8ThenThePatternStillApplies(): void
    {
        /** @Given a structured logger rewriting digits with a Unicode pattern */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::replacing(pattern: '/\d{11}/u', replacement: '#'))
            ->build();

        /** @When logging text in another encoding */
        $logger->info(message: 'entry.written', context: ['message' => "caf\xE9 12345678901"]);

        /** @Then the match is rewritten and the bad byte is replaced */
        self::assertStringContainsString('data={"message":"caf? #"}', $this->logStream->contents());
    }

    #[DataProvider('allowedListDataProvider')]
    public function testRedactWhenAllowedFieldHoldsAListThenKeepsItsValues(array $tags, array $expected): void
    {
        /** @Given an allow list of one field */
        $redaction = GenericRedaction::keeping(fields: ['tags'], mask: Mask::fixed(length: 3));

        /** @When redacting a payload where that field holds a list */
        $redacted = $redaction->redact(payload: ['tags' => $tags, 'cpf' => ['1', '2']]);

        /** @Then its values stay readable, and a text key still needs a name of its own */
        self::assertSame(['tags' => $expected, 'cpf' => ['***', '***']], $redacted);
    }

    #[DataProvider('globDataProvider')]
    public function testRedactWhenGlobIsRichThenItMatchesLikeAShellPattern(
        string $matched,
        string $pattern,
        string $unmatched
    ): void {
        /** @Given a structured logger masking the fields a pattern names */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::masking(mask: Mask::fixed(), fields: [$pattern]))
            ->build();

        /** @When logging a field that matches and one that does not */
        $logger->info(message: 'entry.written', context: [$matched => 'a', $unmatched => 'b']);

        /** @Then only the field that matches is masked */
        $template = 'data={"%s":"********","%s":"b"}';

        self::assertStringContainsString(sprintf($template, $matched, $unmatched), $this->logStream->contents());
    }

    public function testRedactWhenPatternIsInvalidThenThrowsInvalidPattern(): void
    {
        /** @Then an exception describing the rejected pattern is raised */
        $this->expectException(MalformedRedactionPattern::class);

        /** @And the message names the offending pattern */
        $this->expectExceptionMessage('Pattern is not a valid regular expression: /[unclosed/.');

        /** @When building a redaction from a pattern the engine cannot compile */
        GenericRedaction::replacing(pattern: '/[unclosed/', replacement: '[REDACTED]');
    }

    public function testRedactWhenPrefixIsNegativeThenThrowsNegativeLength(): void
    {
        /** @Then an exception describing the rejected configuration is raised */
        $this->expectException(NegativeVisibleLength::class);

        /** @And the message names both visible lengths */
        $this->expectExceptionMessage('Visible length cannot be negative, got prefix -1 and suffix 4.');

        /** @When building a redaction that leaves a negative number of leading characters visible */
        GenericRedaction::masking(
            mask: Mask::proportional(),
            fields: ['phone'],
            visibility: Visibility::edges(prefixLength: -1, suffixLength: 4)
        );
    }

    public function testRedactWhenSuffixIsNegativeThenThrowsNegativeLength(): void
    {
        /** @Then an exception describing the rejected configuration is raised */
        $this->expectException(NegativeVisibleLength::class);

        /** @And the message names both visible lengths */
        $this->expectExceptionMessage('Visible length cannot be negative, got prefix 2 and suffix -1.');

        /** @When building a redaction that leaves a negative number of trailing characters visible */
        GenericRedaction::masking(
            mask: Mask::proportional(),
            fields: ['phone'],
            visibility: Visibility::edges(prefixLength: 2, suffixLength: -1)
        );
    }

    public function testRedactWhenPatternIgnoresUtf8ThenOnlyTheMatchChanges(): void
    {
        /** @Given a structured logger rewriting digits with a pattern that reads bytes */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::replacing(pattern: '/\d{11}/', replacement: '#'))
            ->build();

        /** @When logging text in another encoding */
        $logger->info(message: 'entry.written', context: ['message' => "caf\xE9 12345678901"]);

        /** @Then the match is rewritten and the rest reaches the encoder as it was given */
        self::assertStringContainsString("data={\"message\":\"caf\u{FFFD} #\"}", $this->logStream->contents());
    }

    public function testRedactWhenSeparatorsKeptAndTextIsNotUtf8ThenHidesIt(): void
    {
        /** @Given a structured logger masking a name while keeping its separators */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::masking(mask: Mask::preservingSeparators(), fields: ['name']))
            ->build();

        /** @When logging a name in another encoding */
        $logger->info(message: 'entry.written', context: ['name' => "lo-\xFF"]);

        /** @Then no letter and no unknown byte survives */
        self::assertStringContainsString('data={"name":"**-*"}', $this->logStream->contents());
    }

    public function testRedactWhenAllowListAndNullValueThenLeavesItUntouched(): void
    {
        /** @Given a structured logger allowing only the city field */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(GenericRedaction::keeping(fields: ['city'], mask: Mask::fixed(length: 3)))
            ->build();

        /** @When logging with an absent value and a nested allowed field */
        $logger->info(message: 'address.saved', context: [
            'city'   => 'São Paulo',
            'street' => null,
            'nested' => ['city' => 'Rio', 'label' => 'x']
        ]);

        /** @Then the absent value is written as is and the nested allow list still applies */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"city":"São Paulo","street":null', $output);
        self::assertStringContainsString('"nested":{"city":"Rio","label":"***"}', $output);
    }

    #[DataProvider('combiningMarksDataProvider')]
    public function testRedactWhenSeparatorsKeptAndTextHasMarksThenHidesThem(string $name, string $expected): void
    {
        /** @Given a redaction masking a name while keeping its separators */
        $redaction = GenericRedaction::masking(mask: Mask::preservingSeparators(), fields: ['name']);

        /** @When redacting a name written with combining marks */
        $redacted = $redaction->redact(payload: ['name' => $name]);

        /** @Then no mark is left readable */
        self::assertSame(['name' => $expected], $redacted);
    }

    public function testFixedWhenLengthIsNegativeThenThrowsNegativeMaskLength(): void
    {
        /** @Then an exception indicating that the length of a mask cannot be negative should be thrown */
        $this->expectException(NegativeMaskLength::class);
        $this->expectExceptionMessage('Mask length cannot be negative, got -1.');

        /** @When creating a fixed mask with a negative length */
        Mask::fixed(length: -1);
    }

    #[DataProvider('filterDataProvider')]
    public function testRedactWhenFilterIsWrittenThenOnlyTheOperandsAreMasked(string $filter, string $expected): void
    {
        /** @Given a structured logger masking filter operands */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(FilterExpressionRedaction::default())
            ->build();

        /** @When logging that filter */
        $logger->info(message: 'entry.written', context: ['filter' => $filter]);

        /** @Then every operand is masked and nothing else */
        $data = json_encode(['filter' => $expected], (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        self::assertStringEndsWith(sprintf("data=%s\n", $data), $this->logStream->contents());
    }

    #[DataProvider('severalAtSignsDataProvider')]
    public function testRedactWhenEmailHasSeveralAtSignsThenTheLastDomainStays(string $email, string $expected): void
    {
        /** @Given an email redaction */
        $redaction = EmailRedaction::default();

        /** @When redacting a value with more than one at sign */
        $redacted = $redaction->redact(payload: ['email' => $email]);

        /** @Then everything before the last of them is treated as the address */
        self::assertSame(['email' => $expected], $redacted);
    }

    public function testRedactWhenFieldNameIsNotUtf8ThenThePatternStillApplies(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging a secret under a name with a byte that is not text */
        $logger->info(message: 'entry.written', context: ["\xFFpassword" => 'hunter2']);

        /** @Then the secret is masked */
        self::assertStringNotContainsString('hunter2', $this->logStream->contents());
    }

    public function testRedactWhenUrlCarriesAQueryStringThenOnlyThePathSurvives(): void
    {
        /** @Given a structured logger dropping every query string */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'client-gateway')
            ->withRedactions(QueryStringRedaction::default())
            ->build();

        /** @When logging a route, a URL quoted inside a message, and a path with no query string */
        $logger->info(message: 'request.received', context: [
            'uri'     => '/v1/clients?document=12345678900&page=2',
            'route'   => '/v1/clients',
            'message' => 'GET https://api.example.com/v1/clients?token=abc123 failed'
        ]);

        /** @Then what follows the question mark is gone and the path is intact in all of them */
        self::assertStringContainsString(
            'data={"uri":"/v1/clients?","route":"/v1/clients",'
            . '"message":"GET https://api.example.com/v1/clients? failed"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenValueCarriesNoComparisonThenLeavesItUntouched(): void
    {
        /** @Given a structured logger masking filter operands */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'ledger')
            ->withRedactions(FilterExpressionRedaction::default())
            ->build();

        /** @When logging a value that carries no comparison at all */
        $logger->info(message: 'query.received', context: ['sort' => 'created_at desc']);

        /** @Then it travels unchanged, because there is no operand to mask */
        self::assertStringContainsString('data={"sort":"created_at desc"}', $this->logStream->contents());
    }

    public function testRedactWhenVisibleWordsHaveNoPrefixThenMasksEveryWordHead(): void
    {
        /** @Given a structured logger masking each word down to its last character */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(
                GenericRedaction::masking(
                    mask: Mask::proportional(),
                    fields: ['name'],
                    visibility: Visibility::words(suffixLength: 1)
                )
            )
            ->build();

        /** @When logging with a name made of several words */
        $logger->info(message: 'user.created', context: ['name' => 'Gustavo Freze']);

        /** @Then every word keeps only its trailing character */
        self::assertStringContainsString('data={"name":"******o ****e"}', $this->logStream->contents());
    }

    public function testRedactWhenAllowedQueryParameterRepeatsThenKeepsEveryValue(): void
    {
        /** @Given a redaction keeping one query parameter */
        $redaction = QueryParametersRedaction::keeping(fields: ['sort']);

        /** @When redacting a query that sends two parameters more than once */
        $redacted = $redaction->redact(payload: ['query_parameters' => ['sort' => ['name', 'date'], 'id' => ['7']]]);

        /** @Then every value of the allowed one is kept */
        self::assertSame(['query_parameters' => ['sort' => ['name', 'date'], 'id' => ['********']]], $redacted);
    }

    public function testRedactWhenBirthDateWindowIsGivenThenItOverridesTheDefault(): void
    {
        /** @Given a structured logger hiding the year as well */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(BirthDateRedaction::from(fields: ['birth_date'], visiblePrefixLength: 0))
            ->build();

        /** @When logging a payer carrying a date of birth */
        $logger->info(message: 'payer.registered', context: ['birth_date' => '1990-07-21']);

        /** @Then nothing of the date survives but its shape, and not the year the default would keep */
        self::assertStringContainsString('data={"birth_date":"****-**-**"}', $this->logStream->contents());
    }

    public function testRedactWhenVisibleWordsAndTextIsNotUtf8ThenKeepsTheirStart(): void
    {
        /** @Given a redaction leaving the start of each word visible */
        $redaction = GenericRedaction::masking(
            mask: Mask::proportional(),
            fields: ['name'],
            visibility: Visibility::words(prefixLength: 2)
        );

        /** @When redacting a name in another encoding */
        $redacted = $redaction->redact(payload: ['name' => "Jos\xE9  Silva"]);

        /** @Then every word is masked on its own */
        self::assertSame(['name' => 'Jo** Si***'], $redacted);
    }

    public function testRedactWhenPostalCodeWindowIsGivenThenItOverridesTheDefault(): void
    {
        /** @Given a structured logger keeping more of the code than the default three characters */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(PostalCodeRedaction::from(fields: ['postal_code'], visiblePrefixLength: 5))
            ->build();

        /** @When logging an address */
        $logger->info(message: 'address.given', context: ['postal_code' => '01310-100']);

        /** @Then five characters survive, and not the three the default would keep */
        self::assertStringContainsString('data={"postal_code":"01310-***"}', $this->logStream->contents());
    }

    public function testRedactWhenEmailPrefixIsGivenThenItOverridesTheDefaultWindow(): void
    {
        /** @Given a structured logger showing more of the local part than the default two characters */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(EmailRedaction::from(fields: ['email'], visiblePrefixLength: 4))
            ->build();

        /** @When logging an address */
        $logger->info(message: 'user.created', context: ['email' => 'maria.silva@example.com']);

        /** @Then four characters of the local part survive, and not the two the default would keep */
        self::assertStringContainsString('data={"email":"mari*******@example.com"}', $this->logStream->contents());
    }

    public function testRedactWhenFieldIsSpelledInAnotherCaseThenTheSameRuleCoversIt(): void
    {
        /** @Given a structured logger with the strategies that name their fields in snake case */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(SecretRedaction::default(), PostalCodeRedaction::default(), BirthDateRedaction::default())
            ->build();

        /** @When logging a payload that spells the same names in camel case and with an acronym */
        $logger->info(message: 'payer.registered', context: [
            'postalCode'     => '01310-100',
            'birthDate'      => '1990-07-21',
            'accessToken'    => 'at-1',
            'debitCardToken' => 'tok-1',
            'APIKey'         => 'ak-1',
            'plan'           => 'saas'
        ]);

        /** @Then every spelling of a covered name is masked, and the field nobody named survives */
        self::assertStringContainsString(
            'data={"postalCode":"013**-***","birthDate":"1990-**-**","accessToken":"********",'
            . '"debitCardToken":"********","APIKey":"********","plan":"saas"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenFilterComparesAgainstAListThenTheWholeListIsMasked(): void
    {
        /** @Given a structured logger masking filter operands */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'ledger')
            ->withRedactions(FilterExpressionRedaction::default())
            ->build();

        /** @When logging a filter whose operand is a parenthesized list */
        $logger->info(message: 'query.received', context: [
            'filter' => 'document=in=(12345678900,98765432100);status=out=(canceled,failed)'
        ]);

        /** @Then no value inside the parentheses survives, which is where a list leaks */
        self::assertStringContainsString(
            'data={"filter":"document=in=********;status=out=********"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenPostalCodeThenKeepsTheLeadingCharactersOfTheRegion(): void
    {
        /** @Given a structured logger with postal code redaction over three shapes of code */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(PostalCodeRedaction::from(fields: ['postal_code', 'zip', 'outward']))
            ->build();

        /** @When logging an address carrying each of them */
        $logger->info(message: 'address.given', context: [
            'postal_code' => '01310-100',
            'zip'         => '94103',
            'outward'     => 'SW1A 1AA'
        ]);

        /** @Then each keeps the leading characters that name the region, with the separators preserved */
        self::assertStringContainsString(
            'data={"postal_code":"013**-***","zip":"941**","outward":"SW1* ***"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenNoQueryParameterIsAllowedThenEveryOneOfThemIsMasked(): void
    {
        /** @Given a structured logger allowing no query parameter at all */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'identity')
            ->withRedactions(QueryParametersRedaction::default())
            ->build();

        /** @When logging a request carrying two of them */
        $logger->info(message: 'request.received', context: [
            'query_parameters' => ['sort' => 'created_at', 'document' => '12345678900']
        ]);

        /** @Then both are masked, because a parameter is readable only when it is named */
        self::assertStringContainsString(
            'data={"query_parameters":{"sort":"********","document":"********"}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenQueryParametersAreAllowedThenOnlyTheOthersAreMasked(): void
    {
        /** @Given a structured logger keeping the query parameters this API answers by */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'ledger')
            ->withRedactions(QueryParametersRedaction::keeping(fields: ['sort', 'page*']))
            ->build();

        /** @When logging a request carrying an allowed parameter, a wildcard match, and one nobody declared */
        $logger->info(message: 'request.received', context: [
            'uri'              => '/v1/clients',
            'query_parameters' => ['sort' => 'created_at', 'page_size' => '20', 'document' => '12345678900'],
            'body'            => ['document' => '12345678900']
        ]);

        /** @Then the undeclared parameter is masked, the allowed ones survive, and nothing outside the branch moves */
        self::assertStringContainsString(
            'data={"uri":"/v1/clients","query_parameters":{"sort":"created_at","page_size":"20",'
            . '"document":"********"},"body":{"document":"12345678900"}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenFilterComparesThenOperandIsMaskedAndOperatorSurvives(): void
    {
        /** @Given a structured logger masking filter operands */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'ledger')
            ->withRedactions(FilterExpressionRedaction::default())
            ->build();

        /** @When logging filters that compare, negate, and range over values */
        $logger->info(message: 'query.received', context: [
            'equality' => 'status==active;document==12345678900',
            'negation' => 'status!=canceled',
            'range'    => 'created_at=ge=2026-01-01,created_at=le=2026-02-01'
        ]);

        /** @Then every operand is masked and every field and operator stays readable */
        self::assertStringContainsString(
            'data={"equality":"status==********;document==********","negation":"status!=********",'
            . '"range":"created_at=ge=********,created_at=le=********"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenPatternRequiresASeparatorThenTheBareFieldStaysOutOfIt(): void
    {
        /** @Given a structured logger covering only field names that carry a qualifier */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(NameRedaction::from(fields: ['*_name']))
            ->build();

        /** @When logging the qualified name in two spellings, next to the bare one */
        $logger->info(message: 'user.created', context: [
            'client_name' => 'Maria Silva',
            'clientName'  => 'Maria Silva',
            'name'        => 'Maria Silva'
        ]);

        /** @Then both spellings of the qualified name are masked and the bare one is not */
        self::assertStringContainsString(
            'data={"client_name":"Ma*********","clientName":"Ma*********","name":"Maria Silva"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenSecretFieldsFollowTheNamingConventionThenEachIsMasked(): void
    {
        /** @Given a structured logger with the default secret redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'identity')
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging fields that carry credentials under the conventional names */
        $logger->info(message: 'session.started', context: [
            'access_token'  => 'eyJhbGciOi',
            'client_secret' => 'super-secret',
            'authorization' => 'Bearer abc123',
            'credentials'   => 'user:password',
            'private_key'   => '-----BEGIN',
            'api_key'       => 'ak_live_1',
            'role'          => 'owner'
        ]);

        /** @Then each of them is masked to the same width and the field that is not a secret survives */
        self::assertStringContainsString(
            'data={"access_token":"********","client_secret":"********","authorization":"********",'
            . '"credentials":"********","private_key":"********","api_key":"********","role":"owner"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenBirthDateTravelsUnderAnotherNameThenTheDefaultCoversIt(): void
    {
        /** @Given a structured logger with the default birth date redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(BirthDateRedaction::default())
            ->build();

        /** @When logging the same date under each name it travels by, next to a field that only looks alike */
        $logger->info(message: 'payer.registered', context: [
            'birth_date'    => '1990-07-21',
            'birthdate'     => '1990-07-21',
            'date_of_birth' => '1990-07-21',
            'birthplace'    => 'São Paulo',
            'plan'          => 'saas'
        ]);

        /** @Then the year and the separators survive in each of them, and the lookalike is untouched */
        self::assertStringContainsString(
            'data={"birth_date":"1990-**-**","birthdate":"1990-**-**","date_of_birth":"1990-**-**",'
            . '"birthplace":"São Paulo","plan":"saas"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenPostalCodeTravelsUnderAnotherNameThenTheDefaultStillCoversIt(): void
    {
        /** @Given a structured logger with the default postal code redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(PostalCodeRedaction::default())
            ->build();

        /** @When logging the same value under each name it travels by, next to fields that only look alike */
        $logger->info(message: 'address.given', context: [
            'postal_code' => '01310-100',
            'postcode'    => '01310-100',
            'zip_code'    => '01310-100',
            'zip'         => 'invoices.zip',
            'area_code'   => '11',
            'city'        => 'São Paulo'
        ]);

        /** @Then every name of the postal code is masked past the region, and the lookalikes are not */
        self::assertStringContainsString(
            'data={"postal_code":"013**-***","postcode":"013**-***","zip_code":"013**-***",'
            . '"zip":"invoices.zip","area_code":"11","city":"São Paulo"}',
            $this->logStream->contents()
        );
    }

    public static function globDataProvider(): array
    {
        return [
            'one character'  => ['matched' => 'code1', 'pattern' => 'code?', 'unmatched' => 'code'],
            'nothing after'  => ['matched' => 'step1', 'pattern' => 'step?', 'unmatched' => 'step12'],
            'set'            => ['matched' => 'item_b', 'pattern' => 'item_[abc]', 'unmatched' => 'item_d'],
            'range'          => ['matched' => 'line_2', 'pattern' => 'line-[1-3]', 'unmatched' => 'line_4'],
            'negated set'    => ['matched' => 'row_c', 'pattern' => 'row_[!ab]', 'unmatched' => 'row_a'],
            'caret set'      => ['matched' => 'row_c', 'pattern' => 'row_[^ab]', 'unmatched' => 'row_a'],
            'named class'    => ['matched' => 'key_7', 'pattern' => 'key_[[:digit:]]', 'unmatched' => 'key_x'],
            'bracket in set' => ['matched' => 'set]', 'pattern' => 'set[]a]', 'unmatched' => 'setb'],
            'open bracket'   => ['matched' => 'a[bc', 'pattern' => 'a[b*', 'unmatched' => 'ab'],
            'several stars'  => ['matched' => 'a1b2c3d', 'pattern' => 'a*b**c*d', 'unmatched' => 'a1c2b3d'],
            'upper case set' => ['matched' => 'gradeA+', 'pattern' => 'grade_[AB]*', 'unmatched' => 'grade_c'],
            'escaped star'   => ['matched' => 'rate*2', 'pattern' => 'rate\\**', 'unmatched' => 'rate2'],
            'middle star'    => ['matched' => 'home_street_no', 'pattern' => 'home*no', 'unmatched' => 'home_nos'],
            'symbols'        => ['matched' => 'a_b~(c)d', 'pattern' => 'a.b~(c)*', 'unmatched' => 'a_b~c'],
            'caret member'   => ['matched' => 'x^', 'pattern' => 'x[a^]*', 'unmatched' => 'x-'],
            'tilde member'   => ['matched' => 'x~', 'pattern' => 'x[~]*', 'unmatched' => 'xa'],
            'accented one'   => ['matched' => 'xé', 'pattern' => 'x?', 'unmatched' => 'xéé'],
            'accented none'  => ['matched' => 'xé', 'pattern' => 'x[!a]', 'unmatched' => 'xa'],
            'dot member'     => ['matched' => 'x.y', 'pattern' => 'x[a.]y', 'unmatched' => 'xby'],
            'space member'   => ['matched' => 'x y', 'pattern' => 'x[ a]y', 'unmatched' => 'xby'],
            'hyphen first'   => ['matched' => 'x-y', 'pattern' => 'x[-a]y', 'unmatched' => 'xby'],
            'hyphen last'    => ['matched' => 'x-y', 'pattern' => 'x[a-]y', 'unmatched' => 'xby'],
            'only the start' => ['matched' => 'code_name', 'pattern' => 'code*', 'unmatched' => 'postal_code']
        ];
    }

    public static function filterDataProvider(): array
    {
        return [
            'double quotes' => [
                'filter'   => 'name=="Smith, John";plan==saas',
                'expected' => 'name==********;plan==********'
            ],
            'single quotes' => [
                'filter'   => 'name==\'John Smith\',plan==saas',
                'expected' => 'name==********,plan==********'
            ],
            'escaped quote' => [
                'filter'   => 'name=="a\\"b; c";plan==saas',
                'expected' => 'name==********;plan==********'
            ],
            'escaped single quote' => [
                'filter'   => 'name==\'a\\\'b c\';plan==saas',
                'expected' => 'name==********;plan==********'
            ],
            'quote left open' => [
                'filter'   => 'name=="John Smi',
                'expected' => 'name==********'
            ],
            'single quote left open' => [
                'filter'   => 'name==\'John Smi',
                'expected' => 'name==********'
            ],
            'backslash at the end' => [
                'filter'   => 'name=="John Smi\\',
                'expected' => 'name==********'
            ],
            'text after quotes' => [
                'filter'   => 'name=="John"son;plan==saas',
                'expected' => 'name==********;plan==********'
            ],
            'quotes in a list' => [
                'filter'   => 'id=in=(\'a)b\', "c,d)",7);plan==saas',
                'expected' => 'id=in=********;plan==********'
            ],
            'text after quotes in a list' => [
                'filter'   => 'id=in=("a"b,7);plan==saas',
                'expected' => 'id=in=********;plan==********'
            ],
            'apostrophe in a list' => [
                'filter'   => 'id=in=(O\'Brien,7);plan==saas',
                'expected' => 'id=in=********;plan==********'
            ],
            'list left open' => [
                'filter'   => 'id=in=(123,456 78',
                'expected' => 'id=in=********'
            ],
            'at least' => [
                'filter'   => 'cpf>=12345678901',
                'expected' => 'cpf>=********'
            ],
            'at most' => [
                'filter'   => 'created_at<=2026-01-01T00:00:00Z',
                'expected' => 'created_at<=********'
            ],
            'more than' => [
                'filter'   => 'user.age>18;plan==saas',
                'expected' => 'user.age>********;plan==********'
            ],
            'less than a quoted text' => [
                'filter'   => 'name<"M, N"',
                'expected' => 'name<********'
            ],
            'groups' => [
                'filter'   => '((age>18;age<30),plan==saas);score>=7',
                'expected' => '((age>********;age<********),plan==********);score>=********'
            ],
            'words' => [
                'filter'   => 'age>18 and (score<=7 or plan==saas)',
                'expected' => 'age>******** and (score<=******** or plan==********)'
            ],
            'upper case words' => [
                'filter'   => 'age>18 OR score<7',
                'expected' => 'age>******** OR score<********'
            ],
            'trace' => [
                'filter'   => '#0 /app/Kernel.php(42): Error->handle(Object(Request), Object(Handler))',
                'expected' => '#0 /app/Kernel.php(42): Error->handle(Object(Request), Object(Handler))'
            ],
            'arrow alone' => [
                'filter'   => 'ErrorMiddleware->process',
                'expected' => 'ErrorMiddleware->process'
            ],
            'markup' => [
                'filter'   => 'Total<br>of <b>items</b>&nbsp;sum<i>',
                'expected' => 'Total<br>of <b>items</b>&nbsp;sum<i>'
            ],
            'generic' => [
                'filter'   => 'List<int>',
                'expected' => 'List<int>'
            ],
            'prose' => [
                'filter'   => 'a > b, c>d',
                'expected' => 'a > b, c>d'
            ],
            'array' => [
                'filter'   => 'key=>value,other=>thing',
                'expected' => 'key=>value,other=>thing'
            ],
            'custom operator' => [
                'filter'   => 'name=ilike=John;id=between=(1,2);code=x=7;plan=notAssigned=no',
                'expected' => 'name=ilike=********;id=between=********;code=x=********;plan=notAssigned=********'
            ],
            'list in a query string' => [
                'filter'   => '/customers?filter=cpf=in=(12345678900,98765432100)&page=2',
                'expected' => '/customers?filter=cpf=in=********&page=2'
            ],
            'quotes in a query string' => [
                'filter'   => '/customers?filter=name=="Maria Silva"',
                'expected' => '/customers?filter=name==********'
            ],
            'operand with equals signs' => [
                'filter'   => 'name=like=YWJj=;plan==saas',
                'expected' => 'name=like=********;plan==********'
            ]
        ];
    }

    public static function spellingDataProvider(): array
    {
        return [
            'apikey'              => ['field' => 'apikey'],
            'api-key'             => ['field' => 'api-key'],
            'api.key'             => ['field' => 'api.key'],
            'API KEY'             => ['field' => 'API KEY'],
            'API_KEY'             => ['field' => 'API_KEY'],
            'X-Api-Key'           => ['field' => 'X-Api-Key'],
            'XApiKey'             => ['field' => 'XApiKey'],
            'Cookie'              => ['field' => 'Cookie'],
            'Set-Cookie'          => ['field' => 'Set-Cookie'],
            'passwd'              => ['field' => 'passwd'],
            'DB_PASSWD'           => ['field' => 'DB_PASSWD'],
            'PASSWORD'            => ['field' => 'PASSWORD'],
            'private-key'         => ['field' => 'private-key'],
            'PrivateKey'          => ['field' => 'PrivateKey'],
            'privatekey'          => ['field' => 'privatekey'],
            'passphrase'          => ['field' => 'passphrase'],
            'ssh_passphrase'      => ['field' => 'ssh_passphrase'],
            'Proxy-Authorization' => ['field' => 'Proxy-Authorization'],
            'clientCredentials'   => ['field' => 'clientCredentials'],
            'toKen'               => ['field' => 'toKen']
        ];
    }

    public static function strategyDataProvider(): array
    {
        return [
            'name'             => [
                'value'     => 'Maria',
                'field'     => 'name',
                'expected'  => 'Ma***',
                'redaction' => NameRedaction::default()
            ],
            'email'            => [
                'value'     => 'john@example.com',
                'field'     => 'email',
                'expected'  => 'jo**@example.com',
                'redaction' => EmailRedaction::default()
            ],
            'phone'            => [
                'value'     => '11999887766',
                'field'     => 'phone',
                'expected'  => '*******7766',
                'redaction' => PhoneRedaction::default()
            ],
            'secret'           => [
                'value'     => ['token' => 'abc'],
                'field'     => 'user',
                'expected'  => ['token' => '********'],
                'redaction' => SecretRedaction::default()
            ],
            'document'         => [
                'value'     => '12345678900',
                'field'     => 'document',
                'expected'  => '*********00',
                'redaction' => DocumentRedaction::default()
            ],
            'birth date'       => [
                'value'     => '1990-05-17',
                'field'     => 'birth_date',
                'expected'  => '1990-**-**',
                'redaction' => BirthDateRedaction::default()
            ],
            'postal code'      => [
                'value'     => '01310-100',
                'field'     => 'postal_code',
                'expected'  => '013**-***',
                'redaction' => PostalCodeRedaction::default()
            ],
            'query string'     => [
                'value'     => '/v1/clients?document=1',
                'field'     => 'uri',
                'expected'  => '/v1/clients?',
                'redaction' => QueryStringRedaction::default()
            ],
            'query parameters' => [
                'value'     => ['document' => '1'],
                'field'     => 'query_parameters',
                'expected'  => ['document' => '********'],
                'redaction' => QueryParametersRedaction::default()
            ],
            'filter'           => [
                'value'     => 'status==ACTIVE',
                'field'     => 'filter',
                'expected'  => 'status==********',
                'redaction' => FilterExpressionRedaction::default()
            ]
        ];
    }

    public static function secretMapDataProvider(): array
    {
        return [
            'confirmed password'     => [
                'field'    => 'plainPassword',
                'secret'   => ['first' => 'hunter2', 'second' => 'hunter2'],
                'expected' => ['first' => '********', 'second' => '********']
            ],
            'several levels'         => [
                'field'    => 'tokens',
                'secret'   => ['web' => ['access' => 'a-1', 'ttl' => 60], 'app' => ['b-1', null]],
                'expected' => ['web' => ['access' => '********', 'ttl' => '********'], 'app' => ['********', null]]
            ],
            'inside the credentials' => [
                'field'    => 'credentials',
                'secret'   => ['user' => 'ana', 'secret' => ['old' => 'pw-1']],
                'expected' => ['user' => 'ana', 'secret' => ['old' => '********']]
            ]
        ];
    }

    public static function secretNameDataProvider(): array
    {
        return [
            'password'            => ['field' => 'pwd'],
            'database password'   => ['field' => 'mysql_pwd'],
            'passcode'            => ['field' => 'passcode'],
            'one time code'       => ['field' => 'otp'],
            'card code'           => ['field' => 'cvv'],
            'card check'          => ['field' => 'cvc'],
            'signed token'        => ['field' => 'jwt'],
            'bearer'              => ['field' => 'Bearer'],
            'session cookie'      => ['field' => 'PHPSESSID'],
            'identity credential' => ['field' => 'googleCredential'],
            'access key'          => ['field' => 'aws_access_key_id'],
            'signing key'         => ['field' => 'signingKey'],
            'encryption key'      => ['field' => 'data_encryption_key']
        ];
    }

    public static function allowedListDataProvider(): array
    {
        return [
            'list'               => [
                'tags'     => ['a', 'b'],
                'expected' => ['a', 'b']
            ],
            'list of lists'      => [
                'tags'     => [['a'], ['b']],
                'expected' => [['a'], ['b']]
            ],
            'map under the list' => [
                'tags'     => ['a', ['cpf' => '1', 'tags' => 'b']],
                'expected' => ['a', ['cpf' => '***', 'tags' => 'b']]
            ]
        ];
    }

    public static function ordinaryNameDataProvider(): array
    {
        return [
            'session'               => ['field' => 'session_id'],
            'signature'             => ['field' => 'signature'],
            'routing key'           => ['field' => 'routing_key'],
            'credential identifier' => ['field' => 'credential_id'],
            'author'                => ['field' => 'author'],
            'shipping'              => ['field' => 'shipping']
        ];
    }

    public static function combiningMarksDataProvider(): array
    {
        return [
            'accent'              => ['name' => "Jose\u{301} Lima", 'expected' => '***** ****'],
            'vowel signs'         => ['name' => 'कुमार', 'expected' => '*****'],
            'accent in bad UTF-8' => ['name' => "Z\u{301}9-\xFF ok", 'expected' => '****-* **']
        ];
    }

    public static function severalAtSignsDataProvider(): array
    {
        return [
            'two addresses'     => [
                'email'    => 'john@a.com, maria@b.com',
                'expected' => 'jo***************@b.com'
            ],
            'quoted local part' => ['email' => '"john@home"@a.com', 'expected' => '"j*********@a.com'],
            'one too many'      => ['email' => 'john@doe@a.com', 'expected' => 'jo******@a.com']
        ];
    }
}
