<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\Exceptions\MalformedTemplate;
use TinyBlocks\Logger\Exceptions\UnknownLogLevel;
use TinyBlocks\Logger\Exceptions\UnwritableStream;
use TinyBlocks\Logger\Logger;
use TinyBlocks\Logger\Redactions\DocumentRedaction;
use TinyBlocks\Logger\Redactions\EmailRedaction;
use TinyBlocks\Logger\Redactions\GenericRedaction;
use TinyBlocks\Logger\Redactions\Mask;
use TinyBlocks\Logger\Redactions\NameRedaction;
use TinyBlocks\Logger\Redactions\PhoneRedaction;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;

final class StreamLoggerTest extends TestCase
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

    public function testLogWhenDebugEntryThenWritesDebugLevel(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'debug-service')
            ->build();

        /** @When logging a debug entry */
        $logger->debug(message: 'query.executed', context: ['sql' => 'SELECT 1']);

        /** @Then the output should contain the debug level */
        $output = $this->logStream->contents();

        self::assertStringContainsString('level=DEBUG', $output);
        self::assertStringContainsString('key=query.executed', $output);
    }

    public function testLogWhenErrorEntryThenWritesErrorLevel(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->build();

        /** @When logging an error entry */
        $logger->error(message: 'payment.failed', context: ['reason' => 'timeout']);

        /** @Then the output should contain the error level */
        $output = $this->logStream->contents();

        self::assertStringContainsString('level=ERROR', $output);
        self::assertStringContainsString('key=payment.failed', $output);
    }

    public function testRedactWhenShortPasswordThenMasksFully(): void
    {
        /** @Given a structured logger with password redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'auth-service')
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging with a short password */
        $logger->info(message: 'login.attempt', context: ['password' => 'ab']);

        /** @Then the password should still be fully masked */
        $output = $this->logStream->contents();

        self::assertStringContainsString('********', $output);
        self::assertStringNotContainsString('"password":"ab"', $output);
    }

    public function testLogWhenInfoEntryThenWritesLevelAndData(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'account-service')
            ->build();

        /** @When logging an info entry */
        $logger->info(message: 'account.created', context: ['accountId' => 1]);

        /** @Then the output should contain the expected level, component, key, and data */
        $output = $this->logStream->contents();

        self::assertStringContainsString('component=account-service', $output);
        self::assertStringContainsString('level=INFO', $output);
        self::assertStringContainsString('key=account.created', $output);
        self::assertStringContainsString('"accountId":1', $output);
    }

    public function testLogWhenNoContextThenCorrelationIdIsEmpty(): void
    {
        /** @Given a structured logger without any context */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'no-context-service')
            ->build();

        /** @When logging without a context */
        $logger->info(message: 'no.context.event');

        /** @Then the correlation ID should be empty between the markers */
        self::assertMatchesRegularExpression('/correlation_id= level=/', $this->logStream->contents());
    }

    public function testLogWhenNoPayloadThenWritesEmptyDataArray(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'minimal-service')
            ->build();

        /** @When logging with no data */
        $logger->info(message: 'heartbeat');

        /** @Then the output should contain an empty JSON array for data */
        self::assertStringContainsString('data=[]', $this->logStream->contents());
    }

    public function testRedactWhenNameFieldThenMasksAllButPrefix(): void
    {
        /** @Given a structured logger with name redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(NameRedaction::default())
            ->build();

        /** @When logging with a name field */
        $logger->info(message: 'user.created', context: ['name' => 'Gustavo', 'role' => 'admin']);

        /** @Then the name should be redacted preserving only the first 2 characters */
        $output = $this->logStream->contents();

        self::assertStringContainsString('Gu*****', $output);
        self::assertStringNotContainsString('"name":"Gustavo"', $output);
        self::assertStringContainsString('admin', $output);
    }

    public function testLogWhenWarningEntryThenWritesWarningLevel(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'inventory-service')
            ->build();

        /** @When logging a warning entry */
        $logger->warning(message: 'stock.low', context: ['productId' => 7, 'remaining' => 2]);

        /** @Then the output should contain the warning level */
        $output = $this->logStream->contents();

        self::assertStringContainsString('level=WARNING', $output);
        self::assertStringContainsString('key=stock.low', $output);
    }

    public function testRedactWhenMultipleNameFieldsThenMasksEach(): void
    {
        /** @Given a structured logger with name redaction targeting multiple field names */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(
                NameRedaction::from(
                    fields: ['name', 'full_name', 'firstName'],
                    visiblePrefixLength: 3
                )
            )
            ->build();

        /** @When logging with multiple name field variations */
        $logger->info(message: 'user.updated', context: [
            'name'      => 'Gustavo',
            'full_name' => 'Gustavo Freze',
            'firstName' => 'Maria'
        ]);

        /** @Then all name fields should be redacted showing only the first 3 characters */
        $output = $this->logStream->contents();

        self::assertStringContainsString('Gus****', $output);
        self::assertStringContainsString('Gus**********', $output);
        self::assertStringContainsString('Mar**', $output);
        self::assertStringNotContainsString('"name":"Gustavo"', $output);
        self::assertStringNotContainsString('"full_name":"Gustavo Freze"', $output);
        self::assertStringNotContainsString('"firstName":"Maria"', $output);
    }

    public function testRedactWhenPhoneFieldThenMasksAllButSuffix(): void
    {
        /** @Given a structured logger with phone redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'notification-service')
            ->withRedactions(PhoneRedaction::default())
            ->build();

        /** @When logging with a phone field */
        $logger->info(message: 'sms.sent', context: ['phone' => '+5511999887766']);

        /** @Then the phone should be redacted showing only the last 4 characters */
        $output = $this->logStream->contents();

        self::assertStringContainsString('**********7766', $output);
        self::assertStringNotContainsString('+5511999887766', $output);
    }

    public function testRedactWhenSeveralRulesThenAppliesEachRule(): void
    {
        /** @Given a structured logger with multiple redactions */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(
                DocumentRedaction::default(),
                EmailRedaction::default(),
                PhoneRedaction::default()
            )
            ->build();

        /** @When logging with multiple sensitive fields */
        $logger->info(message: 'user.registered', context: [
            'document' => '12345678900',
            'email'    => 'john@example.com',
            'phone'    => '+5511999887766',
            'name'     => 'John'
        ]);

        /** @Then each field should be redacted according to its rule */
        $output = $this->logStream->contents();

        self::assertStringContainsString('*********00', $output);
        self::assertStringContainsString('jo**@example.com', $output);
        self::assertStringContainsString('**********7766', $output);
        self::assertStringContainsString('John', $output);
    }

    public function testLogWhenNoRedactionThenLeavesDataUnmodified(): void
    {
        /** @Given a structured logger without any redactions */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'simple-service')
            ->build();

        /** @When logging with data that could be sensitive */
        $logger->info(message: 'data.processed', context: ['document' => '12345678900']);

        /** @Then the data should appear unmodified */
        self::assertStringContainsString('12345678900', $this->logStream->contents());
    }

    public function testRedactWhenMultipleEmailFieldsThenMasksEach(): void
    {
        /** @Given a structured logger with email redaction targeting multiple field names */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'notification-service')
            ->withRedactions(
                EmailRedaction::from(
                    fields: ['email', 'contact_email', 'recoveryEmail'],
                    visiblePrefixLength: 2
                )
            )
            ->build();

        /** @When logging with multiple email field variations */
        $logger->info(message: 'notification.sent', context: [
            'email'         => 'john@example.com',
            'contact_email' => 'jane@corp.io',
            'recoveryEmail' => 'admin@recovery.org'
        ]);

        /** @Then all email fields should be redacted */
        $output = $this->logStream->contents();

        self::assertStringContainsString('jo**@example.com', $output);
        self::assertStringContainsString('ja**@corp.io', $output);
        self::assertStringContainsString('ad***@recovery.org', $output);
    }

    public function testRedactWhenMultiplePhoneFieldsThenMasksEach(): void
    {
        /** @Given a structured logger with phone redaction targeting multiple field names */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'contact-service')
            ->withRedactions(
                PhoneRedaction::from(
                    fields: ['phone', 'mobile', 'whatsapp'],
                    visibleSuffixLength: 4
                )
            )
            ->build();

        /** @When logging with multiple phone field variations */
        $logger->info(message: 'contact.updated', context: [
            'phone'    => '+5511999887766',
            'mobile'   => '+5521988776655',
            'whatsapp' => '+5531977665544'
        ]);

        /** @Then all phone fields should be redacted */
        $output = $this->logStream->contents();

        self::assertStringContainsString('**********7766', $output);
        self::assertStringContainsString('**********6655', $output);
        self::assertStringContainsString('**********5544', $output);
    }

    public function testLogWhenCustomTemplateThenFollowsCustomFormat(): void
    {
        /** @Given a structured logger with a custom template */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withTemplate(template: "[%s] %s | %s | %s | %s | %s\n")
            ->withComponent(component: 'custom-service')
            ->build();

        /** @When logging an info entry */
        $logger->info(message: 'custom.event', context: ['value' => 42]);

        /** @Then the output should follow the custom format */
        $output = $this->logStream->contents();

        self::assertStringContainsString('custom-service', $output);
        self::assertStringContainsString('custom.event', $output);
        self::assertStringContainsString('"value":42', $output);
        self::assertStringNotContainsString('component=', $output);
    }

    #[DataProvider('unusualTemplatesDataProvider')]
    public function testLogWhenTemplateIsUnusualThenTheLineFollowsIt(string $template, string $expected): void
    {
        /** @Given a logger with a template that does not name each column once */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withTemplate(template: $template)
            ->withComponent(component: 'orders')
            ->build();

        /** @When logging an entry */
        $logger->info(message: 'order.placed');

        /** @Then the line has only what the template asks for */
        self::assertSame($expected, $this->logStream->contents());
    }

    public function testRedactWhenDocumentFieldThenMasksAllButSuffix(): void
    {
        /** @Given a structured logger with document redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'payment-service')
            ->withRedactions(DocumentRedaction::default())
            ->build();

        /** @When logging with a document field */
        $logger->error(message: 'payment.failed', context: ['document' => '12345678900', 'amount' => 100.50]);

        /** @Then the document should be redacted showing only the last 3 characters */
        $output = $this->logStream->contents();

        self::assertStringContainsString('*********00', $output);
        self::assertStringNotContainsString('12345678900', $output);
        self::assertStringContainsString('100.5', $output);
    }

    public function testRedactWhenEmailFieldThenMasksLocalPartSuffix(): void
    {
        /** @Given a structured logger with email redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(EmailRedaction::default())
            ->build();

        /** @When logging with an email field */
        $logger->info(message: 'user.registered', context: ['email' => 'john@example.com']);

        /** @Then the email should be redacted preserving only the first 2 characters of the local part */
        $output = $this->logStream->contents();

        self::assertStringContainsString('jo**@example.com', $output);
        self::assertStringNotContainsString('john@example.com', $output);
    }

    public function testRedactWhenNestedNameThenMasksAndKeepsSibling(): void
    {
        /** @Given a structured logger with name redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(NameRedaction::default())
            ->build();

        /** @When logging with a nested structure containing a name field */
        $logger->info(message: 'profile.loaded', context: [
            'profile' => [
                'name'  => 'Gustavo',
                'email' => 'gustavo@example.com'
            ]
        ]);

        /** @Then the nested name should be redacted */
        $output = $this->logStream->contents();

        self::assertStringContainsString('Gu*****', $output);
        self::assertStringNotContainsString('"name":"Gustavo"', $output);

        /** @And the sibling field should be preserved */
        self::assertStringContainsString('"email":"gustavo@example.com"', $output);
    }

    public function testRedactWhenMultipleDocumentFieldsThenMasksEach(): void
    {
        /** @Given a structured logger with document redaction targeting multiple field names */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'kyc-service')
            ->withRedactions(DocumentRedaction::from(fields: ['cpf', 'cnpj'], visibleSuffixLength: 5))
            ->build();

        /** @When logging with both fields */
        $logger->info(message: 'kyc.verified', context: [
            'cpf'  => '12345678900',
            'cnpj' => '12345678000199'
        ]);

        /** @Then both fields should be redacted showing only the last 5 characters */
        $output = $this->logStream->contents();

        self::assertStringContainsString('******78900', $output);
        self::assertStringContainsString('*********00199', $output);
        self::assertStringNotContainsString('12345678900', $output);
        self::assertStringNotContainsString('12345678000199', $output);
    }

    public function testRedactWhenMultiplePasswordFieldsThenMasksEach(): void
    {
        /** @Given a structured logger with password redaction targeting multiple field names */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'auth-service')
            ->withRedactions(SecretRedaction::from(fields: ['password', 'secret', 'token']))
            ->build();

        /** @When logging with multiple password field variations */
        $logger->info(message: 'auth.check', context: [
            'password' => 'myP@ssw0rd',
            'secret'   => 'hidden-value',
            'token'    => 'abc123xyz'
        ]);

        /** @Then all password fields should be fully masked */
        $output = $this->logStream->contents();

        self::assertStringNotContainsString('myP@ssw0rd', $output);
        self::assertStringNotContainsString('hidden-value', $output);
        self::assertStringNotContainsString('abc123xyz', $output);
    }

    public function testBuildWhenRedactionsAddedSeparatelyThenAllApply(): void
    {
        /** @Given a structured logger built with redactions added in separate calls */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'multi-call-service')
            ->withRedactions(DocumentRedaction::default())
            ->withRedactions(EmailRedaction::default())
            ->build();

        /** @When logging with both sensitive fields */
        $logger->info(message: 'multi.call', context: [
            'document' => '12345678900',
            'email'    => 'john@example.com'
        ]);

        /** @Then both fields should be redacted */
        $output = $this->logStream->contents();

        self::assertStringContainsString('*********00', $output);
        self::assertStringContainsString('jo**@example.com', $output);
        self::assertStringNotContainsString('12345678900', $output);
        self::assertStringNotContainsString('john@example.com', $output);
    }

    public function testLogWhenDefaultTemplateThenFollowsDefaultFormat(): void
    {
        /** @Given a structured logger using the default template */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'default-service')
            ->build();

        /** @When logging an info entry */
        $logger->info(message: 'default.event');

        /** @Then the output should use the default template format */
        $output = $this->logStream->contents();

        self::assertStringContainsString('component=default-service', $output);
        self::assertStringContainsString('level=INFO', $output);
        self::assertStringContainsString('key=default.event', $output);
        self::assertStringContainsString('correlation_id=', $output);
    }

    public function testLogWhenLevelIsUnknownThenThrowsUnknownLogLevel(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'level-service')
            ->build();

        /** @Then logging at an unsupported level raises an unknown log level error */
        $this->expectException(UnknownLogLevel::class);

        /** @When logging at a level outside the supported set */
        $logger->log('not-a-level', 'some.key');
    }

    public function testRedactWhenAllRulesThenMasksEverySensitiveField(): void
    {
        /** @Given a structured logger with all available redactions */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'full-service')
            ->withRedactions(
                DocumentRedaction::default(),
                EmailRedaction::default(),
                PhoneRedaction::default(),
                SecretRedaction::default(),
                NameRedaction::default()
            )
            ->build();

        /** @When logging with all sensitive fields */
        $logger->info(message: 'user.full.register', context: [
            'document' => '12345678900',
            'email'    => 'john@example.com',
            'phone'    => '+5511999887766',
            'password' => 's3cr3t!',
            'name'     => 'John',
            'status'   => 'active'
        ]);

        /** @Then each field should be redacted according to its rule */
        $output = $this->logStream->contents();

        self::assertStringContainsString('*********00', $output);
        self::assertStringContainsString('jo**@example.com', $output);
        self::assertStringContainsString('**********7766', $output);
        self::assertStringNotContainsString('s3cr3t!', $output);
        self::assertStringContainsString('Jo**', $output);
        self::assertStringNotContainsString('"name":"John"', $output);
        self::assertStringContainsString('active', $output);
    }

    public function testWithTemplateWhenGivenThenTheBuilderDescribesIt(): void
    {
        /** @Given a builder */
        $builder = StreamLogger::builder();

        /** @When giving it a template */
        $derived = $builder->withTemplate(template: '%s');

        /** @Then the copy describes the template and the earlier builder does not */
        self::assertSame('%s', $derived->template);
        self::assertSame('', $builder->template);
    }

    public function testLogWhenKeyHasNewlineThenEscapesControlCharacter(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'injection-test')
            ->build();

        /** @When logging with a message key that contains a newline */
        $logger->info(message: "safe\nkey");

        /** @Then newline characters should appear escaped in the log line */
        self::assertStringContainsString('key=safe\\nkey', $this->logStream->contents());
    }

    public function testRedactWhenPasswordFieldThenMasksAndKeepsSibling(): void
    {
        /** @Given a structured logger with password redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'auth-service')
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging with a password field */
        $logger->info(message: 'login.attempt', context: ['password' => 's3cr3t!', 'username' => 'john']);

        /** @Then the password should be fully masked */
        $output = $this->logStream->contents();

        self::assertStringContainsString('*******', $output);
        self::assertStringNotContainsString('s3cr3t!', $output);
        self::assertStringContainsString('john', $output);
    }

    public function testRedactWhenNestedPasswordThenMasksAndKeepsSibling(): void
    {
        /** @Given a structured logger with password redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'auth-service')
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging with a nested structure containing a password field */
        $logger->info(message: 'credentials.received', context: [
            'credentials' => [
                'password' => 'sup3rS3cret',
                'username' => 'admin'
            ]
        ]);

        /** @Then the nested password should be fully masked */
        $output = $this->logStream->contents();

        self::assertStringNotContainsString('sup3rS3cret', $output);
        self::assertStringContainsString('"username":"admin"', $output);
    }

    public function testBuildWhenNoStreamConfiguredThenUsesStderrFallback(): void
    {
        /** @Given a logger builder without an explicit stream */
        $builder = StreamLogger::builder()->withComponent(component: 'stderr-service');

        /** @When building the logger so the stream falls back to standard error */
        $logger = $builder->build();

        /** @Then the built logger implements the PSR-3 logger contract */
        self::assertInstanceOf(Logger::class, $logger);
    }

    #[DataProvider('writableStreamsDataProvider')]
    public function testBuildWhenStreamCanBeWrittenThenTheLoggerIsCreated(mixed $stream): void
    {
        /** @Given a builder described with an open stream */
        $builder = StreamLogger::builder()->withStream(stream: $stream);

        /** @When building the logger */
        $logger = $builder->build();

        /** @Then the stream is accepted */
        self::assertInstanceOf(StreamLogger::class, $logger);
    }

    public function testRedactWhenNestedAndScalarAtSameLevelThenMasksBoth(): void
    {
        /** @Given a structured logger with document redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'multi-level-service')
            ->withRedactions(DocumentRedaction::default())
            ->build();

        /** @When logging with a nested array followed by a scalar field that both require redaction */
        $logger->info(message: 'multi.level', context: [
            'nested'   => ['document' => '11111111100'],
            'document' => '99999999900'
        ]);

        /** @Then both the nested and scalar documents should be redacted */
        $output = $this->logStream->contents();

        self::assertStringContainsString(
            'data={"nested":{"document":"*********00"},"document":"*********00"}',
            $output
        );
        self::assertStringNotContainsString('11111111100', $output);
        self::assertStringNotContainsString('99999999900', $output);
    }

    #[DataProvider('repeatedArgumentDataProvider')]
    public function testBuildWhenRedactionsShareAnArgumentNameThenAllApply(array $first, array $second): void
    {
        /** @Given a structured logger built with two calls that give the argument the same name */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(...$first)
            ->withRedactions(...$second)
            ->build();

        /** @When logging the fields of both */
        $logger->info(message: 'user.registered', context: ['password' => 'hunter2', 'document' => '12345678900']);

        /** @Then both are redacted */
        self::assertStringContainsString(
            'data={"password":"********","document":"*********00"}',
            $this->logStream->contents()
        );
    }

    #[DataProvider('unwritableStreamsDataProvider')]
    public function testBuildWhenStreamCannotBeWrittenThenUnwritableStream(mixed $stream, string $received): void
    {
        /** @Given a builder described with something that no line can be written to */
        $builder = StreamLogger::builder()->withStream(stream: $stream);

        /** @Then an exception telling what was received is raised */
        $this->expectException(UnwritableStream::class);
        $this->expectExceptionMessage(sprintf('A logger needs an open and writable stream, got <%s>.', $received));

        /** @When building the logger */
        $builder->build();
    }

    public function testRedactWhenCustomMaskLengthThenMaskMatchesThatWidth(): void
    {
        /** @Given a structured logger with password redaction configured with a custom fixed mask length */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'auth-service')
            ->withRedactions(SecretRedaction::from(fields: ['password'], fixedMaskLength: 12))
            ->build();

        /** @When logging with a password field */
        $logger->info(message: 'login.attempt', context: ['password' => 'abc']);

        /** @Then the mask should have exactly 12 asterisks */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"password":"************"', $output);
        self::assertStringNotContainsString('abc', $output);
    }

    public function testLogWhenContextDerivedThenOriginalOmitsCorrelationId(): void
    {
        /** @Given a structured logger */
        $original = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'auth-service')
            ->build();

        /** @And a contextual logger derived from it */
        $correlated = $original->withCorrelation(correlation: Correlation::from(correlationId: 'ctx-999'));

        /** @When logging from the original instance */
        $original->info(message: 'auth.check');

        /** @Then the original line does not carry the correlation ID */
        self::assertStringNotContainsString('correlation_id=ctx-999', $this->logStream->contents());

        /** @And deriving a context yields a new instance, leaving the original untouched */
        self::assertNotSame($original, $correlated);
    }

    public function testRedactWhenEmailHasNoAtSignThenMasksByCharacterCount(): void
    {
        /** @Given a structured logger with email redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(EmailRedaction::default())
            ->build();

        /** @When logging with a multibyte value missing an @ sign */
        $logger->info(message: 'user.attempt', context: ['email' => 'çãoabc']);

        /** @Then the mask length matches the number of characters, not bytes */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"email":"******"', $output);
        self::assertStringNotContainsString('çãoabc', $output);
    }

    public function testRedactWhenNameIsMultibyteThenPrefixCountsCharacters(): void
    {
        /** @Given a structured logger with name redaction and a multibyte value */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'profile-service')
            ->withRedactions(NameRedaction::from(fields: ['name'], visiblePrefixLength: 2))
            ->build();

        /** @When logging with a name that contains a multibyte character */
        $logger->info(message: 'profile.viewed', context: ['name' => 'Ümit']);

        /** @Then the visible prefix should contain whole characters, not bytes */
        self::assertStringContainsString('"name":"Üm**"', $this->logStream->contents());
    }

    public function testLogWhenContextBoundAtCreationThenWritesCorrelationId(): void
    {
        /** @Given a structured logger created with a correlation context */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withCorrelation(correlation: Correlation::from(correlationId: 'req-initial'))
            ->withComponent(component: 'order-service')
            ->build();

        /** @When logging */
        $logger->info(message: 'order.started');

        /** @Then the output should contain the correlation ID */
        self::assertStringContainsString('correlation_id=req-initial', $this->logStream->contents());
    }

    public function testRedactWhenEmailStartsWithAtSignThenLeavesValueIntact(): void
    {
        /** @Given a structured logger with email redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(EmailRedaction::from(fields: ['email'], visiblePrefixLength: 2))
            ->build();

        /** @When logging with an email whose @ sign is at position zero */
        $logger->info(message: 'user.registered', context: ['email' => '@example.com']);

        /** @Then the result keeps the @ at the start because the search begins at offset zero */
        self::assertStringContainsString('"email":"@example.com"', $this->logStream->contents());
    }

    public function testRedactWhenNestedArrayThenMasksTargetAndKeepsSiblings(): void
    {
        /** @Given a structured logger with document redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'nested-service')
            ->withRedactions(DocumentRedaction::default())
            ->build();

        /** @When logging with a nested array containing the target field and multiple sibling fields */
        $logger->info(message: 'nested.check', context: [
            'profile' => [
                'document' => '12345678900',
                'name'     => 'John',
                'role'     => 'admin',
                'active'   => true
            ]
        ]);

        /** @Then the document should be redacted within the nested structure */
        $output = $this->logStream->contents();

        self::assertStringContainsString('*********00', $output);
        self::assertStringNotContainsString('12345678900', $output);

        /** @And all sibling fields in the nested array must be preserved */
        self::assertStringContainsString('"name":"John"', $output);
        self::assertStringContainsString('"role":"admin"', $output);
        self::assertStringContainsString('"active":true', $output);
    }

    #[DataProvider('passwordsOfVaryingLength')]
    public function testRedactWhenPasswordVariesInLengthThenMaskIsFixedWidth(string $password): void
    {
        /** @Given a password whose length varies across runs */
        /** @And a structured logger with password redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'auth-service')
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging with the provided password */
        $logger->info(message: 'login.attempt', context: ['password' => $password]);

        /** @Then the mask is a fixed-width run independent of the input length */
        self::assertStringContainsString('"password":"********"', $this->logStream->contents());
    }

    public function testRedactWhenPhoneIsMultibyteThenSuffixCountsCharacters(): void
    {
        /** @Given a structured logger with phone redaction and a multibyte suffix */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'contact-service')
            ->withRedactions(PhoneRedaction::from(fields: ['phone'], visibleSuffixLength: 3))
            ->build();

        /** @When logging with a phone that ends with a multibyte character */
        $logger->info(message: 'contact.updated', context: ['phone' => '+5511ÿÿÿ']);

        /** @Then the visible suffix should contain whole characters, not bytes */
        self::assertStringContainsString('"phone":"*****ÿÿÿ"', $this->logStream->contents());
    }

    public function testRedactWhenDeeplyNestedThenMasksTargetsAndKeepsSibling(): void
    {
        /** @Given a structured logger with document redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'deep-service')
            ->withRedactions(DocumentRedaction::default())
            ->build();

        /** @When logging with a deeply nested structure where a sub-array precedes a target scalar field */
        $logger->info(message: 'deep.check', context: [
            'level1' => [
                'level2'   => [
                    'document' => '12345678900',
                    'label'    => 'deep-value'
                ],
                'document' => '99988877700'
            ]
        ]);

        /** @Then the deeply nested document should be redacted */
        $output = $this->logStream->contents();

        self::assertStringContainsString('*********00', $output);
        self::assertStringNotContainsString('12345678900', $output);

        /** @And the sibling field in the deepest level must be preserved */
        self::assertStringContainsString('"label":"deep-value"', $output);

        /** @And the scalar document after the sub-array must also be redacted */
        self::assertStringContainsString('*********00', $output);
        self::assertStringNotContainsString('99988877700', $output);
    }

    public function testRedactWhenNameShorterThanVisibleThenLeavesValueIntact(): void
    {
        /** @Given a structured logger with name redaction configured to show 10 characters */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(NameRedaction::from(fields: ['name'], visiblePrefixLength: 10))
            ->build();

        /** @When logging with a name shorter than the visible length */
        $logger->info(message: 'user.check', context: ['name' => 'Ana']);

        /** @Then the value should remain exactly as-is with no masking asterisks */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"name":"Ana"', $output);
        self::assertStringNotContainsString('*', $output);
    }

    public function testWithContextWhenCustomTemplateThenTemplateStillApplies(): void
    {
        /** @Given a structured logger with a custom template */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withTemplate(template: "[%s] %s | %s | %s | %s | %s\n")
            ->withComponent(component: 'template-service')
            ->build();

        /** @And a contextual logger derived from it */
        $correlated = $logger->withCorrelation(correlation: Correlation::from(correlationId: 'ctx-tmpl'));

        /** @When logging through the contextual logger */
        $correlated->info(message: 'template.event');

        /** @Then the custom template should be preserved */
        $output = $this->logStream->contents();

        self::assertStringNotContainsString('component=', $output);
        self::assertStringContainsString('template-service', $output);
    }

    #[DataProvider('malformedTemplatesDataProvider')]
    public function testBuildWhenTemplateCannotBeRenderedThenMalformedTemplate(string $template): void
    {
        /** @Given a builder described with a template that can never be rendered */
        $builder = StreamLogger::builder()->withStream(stream: $this->logStream->handle())->withTemplate(
            template: $template
        );

        /** @Then an exception that shows the template is raised */
        $this->expectException(MalformedTemplate::class);
        $this->expectExceptionMessage(sprintf('The template <%s> is not a format for up to six texts.', $template));

        /** @When building the logger */
        $builder->build();
    }

    public function testLogWhenContextDerivedThenContextualWritesCorrelationId(): void
    {
        /** @Given a structured logger */
        $original = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'auth-service')
            ->build();

        /** @And a contextual logger derived from it */
        $correlated = $original->withCorrelation(correlation: Correlation::from(correlationId: 'ctx-999'));

        /** @When logging from the contextual instance */
        $correlated->info(message: 'auth.success');

        /** @Then the contextual line carries the correlation ID */
        self::assertStringContainsString('correlation_id=ctx-999', $this->logStream->contents());
    }

    public function testLogWhenDataHasSlashesAndUnicodeThenLeavesThemUnescaped(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'encoding-service')
            ->build();

        /** @When logging with data containing slashes and Unicode characters */
        $logger->info(message: 'path.resolved', context: [
            'url'  => 'https://example.com/api/v1/users',
            'name' => 'José María'
        ]);

        /** @Then the slashes should not be escaped */
        $output = $this->logStream->contents();

        self::assertStringContainsString('https://example.com/api/v1/users', $output);
        self::assertStringNotContainsString('https:\/\/example.com\/api\/v1\/users', $output);

        /** @And the Unicode characters should not be escaped */
        self::assertStringContainsString('José María', $output);
        self::assertStringNotContainsString('\u00e9', $output);
    }

    public function testRedactWhenNameLengthEqualsVisibleThenLeavesValueIntact(): void
    {
        /** @Given a structured logger with name redaction where visible length equals value length */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(NameRedaction::from(fields: ['name'], visiblePrefixLength: 3))
            ->build();

        /** @When logging with a name whose length equals the visible prefix length */
        $logger->info(message: 'user.check', context: ['name' => 'Ana']);

        /** @Then the value should remain exactly as-is with no masking asterisks */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"name":"Ana"', $output);
        self::assertStringNotContainsString('*', $output);
    }

    public function testRedactWhenPhoneShorterThanVisibleThenLeavesValueIntact(): void
    {
        /** @Given a structured logger with phone redaction configured to show 10 characters */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'notification-service')
            ->withRedactions(PhoneRedaction::from(fields: ['phone'], visibleSuffixLength: 10))
            ->build();

        /** @When logging with a phone shorter than the visible length */
        $logger->info(message: 'sms.check', context: ['phone' => '1234']);

        /** @Then the value should remain exactly as-is with no masking asterisks */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"phone":"1234"', $output);
        self::assertStringNotContainsString('*', $output);
    }

    public function testLogWhenContextBoundAfterCreationThenWritesCorrelationId(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'order-service')
            ->build();

        /** @And a contextual logger derived after creation */
        $correlatedLogger = $logger->withCorrelation(correlation: Correlation::from(correlationId: 'req-abc-123'));

        /** @When logging from the contextual logger */
        $correlatedLogger->info(message: 'order.placed', context: ['orderId' => 42]);

        /** @Then the output should contain the correlation ID */
        self::assertStringContainsString('correlation_id=req-abc-123', $this->logStream->contents());
    }

    public function testRedactWhenDocumentIsMultibyteThenSuffixCountsCharacters(): void
    {
        /** @Given a structured logger with document redaction and a multibyte suffix */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'kyc-service')
            ->withRedactions(DocumentRedaction::from(fields: ['document'], visibleSuffixLength: 3))
            ->build();

        /** @When logging with a document that ends with multibyte characters */
        $logger->info(message: 'kyc.check', context: ['document' => '1234ção']);

        /** @Then the visible suffix should contain whole characters, not bytes */
        self::assertStringContainsString('"document":"****ção"', $this->logStream->contents());
    }

    public function testRedactWhenPhoneLengthEqualsVisibleThenLeavesValueIntact(): void
    {
        /** @Given a structured logger with phone redaction where visible length equals value length */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'notification-service')
            ->withRedactions(PhoneRedaction::from(fields: ['phone'], visibleSuffixLength: 4))
            ->build();

        /** @When logging with a phone whose length equals the visible suffix length */
        $logger->info(message: 'sms.check', context: ['phone' => '1234']);

        /** @Then the value should remain exactly as-is with no masking asterisks */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"phone":"1234"', $output);
        self::assertStringNotContainsString('*', $output);
    }

    public function testBuildWhenStandardErrorCannotBeOpenedThenUnwritableStream(): void
    {
        /** @Given a process that cannot open its standard error */
        stream_wrapper_unregister('php');

        /** @And a handler that receives the warning of PHP and brings the streams back */
        set_error_handler(static fn(): bool => stream_wrapper_restore('php'));

        /** @Then an exception is raised */
        $this->expectException(UnwritableStream::class);
        $this->expectExceptionMessage('A logger needs an open and writable stream, got <bool>.');

        try {
            /** @When building a logger without a stream */
            StreamLogger::builder()->build();
        } finally {
            restore_error_handler();
        }
    }

    public function testRedactWhenDocumentShorterThanVisibleThenLeavesValueIntact(): void
    {
        /** @Given a structured logger with document redaction configured to show 10 characters */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'kyc-service')
            ->withRedactions(DocumentRedaction::from(fields: ['document'], visibleSuffixLength: 10))
            ->build();

        /** @When logging with a document shorter than the visible length */
        $logger->info(message: 'kyc.check', context: ['document' => 'abc']);

        /** @Then the value should remain exactly as-is with no masking asterisks */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"document":"abc"', $output);
        self::assertStringNotContainsString('*', $output);
    }

    public function testRedactWhenDocumentLengthEqualsVisibleThenLeavesValueIntact(): void
    {
        /** @Given a structured logger with document redaction where visible length equals value length */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'kyc-service')
            ->withRedactions(DocumentRedaction::from(fields: ['document'], visibleSuffixLength: 3))
            ->build();

        /** @When logging with a document whose length equals the visible suffix length */
        $logger->info(message: 'kyc.check', context: ['document' => 'abc']);

        /** @Then the value should remain exactly as-is with no masking asterisks */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"document":"abc"', $output);
        self::assertStringNotContainsString('*', $output);
    }

    public function testWithContextWhenRedactionConfiguredThenRedactionStillApplies(): void
    {
        /** @Given a structured logger with a redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'secure-service')
            ->withRedactions(
                DocumentRedaction::from(
                    fields: ['secret'],
                    visibleSuffixLength: 3
                )
            )
            ->build();

        /** @And a contextual logger derived from it */
        $correlated = $logger->withCorrelation(correlation: Correlation::from(correlationId: 'ctx-preserve'));

        /** @When logging through the contextual logger */
        $correlated->error(message: 'secure.action', context: ['secret' => 'my-secret-value']);

        /** @Then the redaction should still be applied */
        $output = $this->logStream->contents();

        self::assertStringNotContainsString('my-secret-value', $output);
        self::assertStringContainsString('correlation_id=ctx-preserve', $output);
    }

    public function testBuildWhenJsonLinesReplaceAMalformedTemplateThenTheLineIsJson(): void
    {
        /** @Given a logger whose malformed template gave place to JSON lines */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withTemplate(template: '%z')
            ->withJsonLines()
            ->build();

        /** @When logging an entry */
        $logger->info(message: 'order.placed');

        /** @Then the entry is written as JSON */
        self::assertJson($this->logStream->contents());
    }

    public function testRedactWhenScalarsFollowNestedArrayThenMasksAllAndKeepsStatus(): void
    {
        /** @Given a structured logger with redaction for two fields */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'batch-service')
            ->withRedactions(DocumentRedaction::from(fields: ['document', 'taxId'], visibleSuffixLength: 3))
            ->build();

        /** @When logging with a nested array followed by multiple scalar fields that need redaction */
        $logger->info(message: 'batch.process', context: [
            'metadata' => ['document' => '11111111100'],
            'document' => '22222222200',
            'taxId'    => '33333333300',
            'status'   => 'active'
        ]);

        /** @Then all three documents should be redacted and status preserved */
        $output = $this->logStream->contents();

        self::assertStringContainsString('********100', $output);
        self::assertStringContainsString('********200', $output);
        self::assertStringContainsString('********300', $output);
        self::assertStringNotContainsString('11111111100', $output);
        self::assertStringNotContainsString('22222222200', $output);
        self::assertStringNotContainsString('33333333300', $output);
        self::assertStringContainsString('active', $output);
    }

    public function testRedactWhenDeeplyNestedAcrossLevelsThenMasksAllSensitiveFields(): void
    {
        /** @Given a StreamLogger configured with redactions for password, email, document, phone, and name */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'test')
            ->withRedactions(
                GenericRedaction::masking(mask: Mask::fixed(), fields: ['password']),
                EmailRedaction::default(),
                DocumentRedaction::default(),
                PhoneRedaction::default(),
                NameRedaction::default()
            )
            ->build();

        /** @When the logger receives an info entry with the deeply nested context */
        $logger->info(message: 'order_processed', context: [
            'order_id' => 'ORD-12345',
            'customer' => [
                'name'     => 'Maria Silva',
                'email'    => 'maria.silva@example.com',
                'document' => '12345678900',
                'phone'    => '+5511999998888',
                'address'  => [
                    'street'  => 'Rua Example, 123',
                    'city'    => 'São Paulo',
                    'contact' => [
                        'phone' => '+5511888887777',
                        'email' => 'contact@example.com'
                    ]
                ]
            ],
            'payment'  => [
                'method'      => 'credit_card',
                'credentials' => [
                    'password' => 'super-secret-123',
                    'token'    => 'not-to-be-redacted'
                ]
            ],
            'items'    => [
                ['name' => 'Item A', 'price' => 100.00],
                ['name' => 'Item B', 'price' => 50.00]
            ],
            'metadata' => [
                'source' => 'mobile_app',
                'nested' => [
                    'deep' => [
                        'deeper' => [
                            'email'    => 'deep@example.com',
                            'password' => 'deep-secret'
                        ]
                    ]
                ]
            ]
        ]);

        /** @Then all sensitive fields are redacted regardless of nesting depth,
         *        and non-sensitive fields pass through unchanged */
        $output = $this->logStream->contents();
        $decoded = json_decode(explode(' data=', $output)[1], true);

        self::assertSame('ORD-12345', $decoded['order_id']);

        self::assertStringStartsWith('Ma', $decoded['customer']['name']);
        self::assertStringContainsString('*', $decoded['customer']['name']);
        self::assertStringNotContainsString('Maria Silva', $decoded['customer']['name']);

        self::assertStringStartsWith('ma', $decoded['customer']['email']);
        self::assertStringContainsString('*', $decoded['customer']['email']);
        self::assertStringContainsString('@example.com', $decoded['customer']['email']);
        self::assertStringNotContainsString('maria.silva@example.com', $decoded['customer']['email']);

        self::assertStringEndsWith('00', $decoded['customer']['document']);
        self::assertStringContainsString('*', $decoded['customer']['document']);
        self::assertStringNotContainsString('12345678900', $decoded['customer']['document']);

        self::assertStringEndsWith('8888', $decoded['customer']['phone']);
        self::assertStringContainsString('*', $decoded['customer']['phone']);
        self::assertStringNotContainsString('+5511999998888', $decoded['customer']['phone']);

        /** @And non-sensitive address fields pass through unchanged */
        self::assertSame('Rua Example, 123', $decoded['customer']['address']['street']);
        self::assertSame('São Paulo', $decoded['customer']['address']['city']);

        /** @And sensitive fields at nesting level 3 are also redacted */
        self::assertStringEndsWith('7777', $decoded['customer']['address']['contact']['phone']);
        self::assertStringContainsString('*', $decoded['customer']['address']['contact']['phone']);
        self::assertStringNotContainsString('+5511888887777', $decoded['customer']['address']['contact']['phone']);

        self::assertStringStartsWith('co', $decoded['customer']['address']['contact']['email']);
        self::assertStringContainsString('*', $decoded['customer']['address']['contact']['email']);
        self::assertStringContainsString('@example.com', $decoded['customer']['address']['contact']['email']);
        self::assertStringNotContainsString('contact@example.com', $decoded['customer']['address']['contact']['email']);

        /** @And payment fields are handled according to their redaction rules */
        self::assertSame('credit_card', $decoded['payment']['method']);

        self::assertStringContainsString('*', $decoded['payment']['credentials']['password']);
        self::assertStringNotContainsString('super-secret-123', $decoded['payment']['credentials']['password']);

        self::assertSame('not-to-be-redacted', $decoded['payment']['credentials']['token']);

        /** @And items name fields are masked because NameRedaction matches the literal key 'name' */
        self::assertStringContainsString('*', $decoded['items'][0]['name']);
        self::assertStringNotContainsString('Item A', $decoded['items'][0]['name']);
        self::assertSame(100, $decoded['items'][0]['price']);

        self::assertStringContainsString('*', $decoded['items'][1]['name']);
        self::assertStringNotContainsString('Item B', $decoded['items'][1]['name']);
        self::assertSame(50, $decoded['items'][1]['price']);

        /** @And non-sensitive metadata fields pass through unchanged */
        self::assertSame('mobile_app', $decoded['metadata']['source']);

        /** @And sensitive fields at nesting level 4 are also redacted */
        self::assertStringStartsWith('de', $decoded['metadata']['nested']['deep']['deeper']['email']);
        self::assertStringContainsString('*', $decoded['metadata']['nested']['deep']['deeper']['email']);
        self::assertStringContainsString('@example.com', $decoded['metadata']['nested']['deep']['deeper']['email']);
        self::assertStringNotContainsString(
            'deep@example.com',
            $decoded['metadata']['nested']['deep']['deeper']['email']
        );

        self::assertStringContainsString('*', $decoded['metadata']['nested']['deep']['deeper']['password']);
        self::assertStringNotContainsString(
            'deep-secret',
            $decoded['metadata']['nested']['deep']['deeper']['password']
        );
    }

    public function testRedactWhenEmailLocalPartIsMultibyteThenPrefixCountsCharacters(): void
    {
        /** @Given a structured logger with email redaction */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(EmailRedaction::from(fields: ['email'], visiblePrefixLength: 2))
            ->build();

        /** @When logging with an email whose local part contains multibyte characters */
        $logger->info(message: 'user.registered', context: ['email' => 'Ümit@example.com']);

        /** @Then the prefix is taken from characters, not bytes */
        self::assertStringContainsString('"email":"Üm**@example.com"', $this->logStream->contents());
    }

    public function testRedactWhenEmailLocalPartShorterThanVisibleThenLeavesValueIntact(): void
    {
        /** @Given a structured logger with email redaction configured to show 10 characters */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'user-service')
            ->withRedactions(EmailRedaction::from(fields: ['email'], visiblePrefixLength: 10))
            ->build();

        /** @When logging with an email whose local part is shorter than the visible length */
        $logger->info(message: 'user.check', context: ['email' => 'ab@test.com']);

        /** @Then the email should remain exactly as-is with no masking asterisks */
        $output = $this->logStream->contents();

        self::assertStringContainsString('"email":"ab@test.com"', $output);
        self::assertStringNotContainsString('*', $output);
    }

    public static function passwordsOfVaryingLength(): array
    {
        return [
            'short password' => ['123'],
            'long password'  => ['mySuperLongP@ssw0rd!123']
        ];
    }

    public static function writableStreamsDataProvider(): array
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        $sockets = (array)stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($server, false);

        return [
            'no stream'                     => [null],
            'standard output'               => [STDOUT],
            'standard error'                => [STDERR],
            'standard output by name'       => [fopen('php://stdout', 'wb')],
            'standard error by name'        => [fopen('php://stderr', 'ab')],
            'standard error for reading'    => [fopen('php://stderr', 'r')],
            'the output of PHP'             => [fopen('php://output', 'w')],
            'a memory stream'               => [fopen('php://memory', 'r+')],
            'a temporary stream'            => [fopen('php://temp/maxmemory:1024', 'w+b')],
            'a filtered file'               => [fopen(sprintf('php://filter/string.rot13/resource=%s', $file), 'w')],
            'a file replaced'               => [fopen($file, 'w')],
            'a file replaced, closed later' => [fopen($file, 'we')],
            'a file replaced, as text'      => [fopen($file, 'wt')],
            'a file appended'               => [fopen($file, 'ab')],
            'a file appended and read'      => [fopen($file, 'a+')],
            'a file kept'                   => [fopen($file, 'c')],
            'a file read and written'       => [fopen($file, 'rb+')],
            'a new file'                    => [fopen(sprintf('%s.new', $file), 'x')],
            'a compressed file'             => [gzopen($file, 'wb9')],
            'a pipe'                        => [popen('cat > /dev/null', 'w')],
            'a socket'                      => [$sockets[0]],
            'a connection'                  => [stream_socket_client(sprintf('tcp://%s', $address))],
            'a persistent connection'       => [pfsockopen(sprintf('tcp://%s', $address))],
            'a stream of the application'   => [ApplicationStream::openedWith(mode: 'w')],
            'one that ignores its mode'     => [ApplicationStream::openedWith(mode: 'r')],
            'one with a mode of its own'    => [ApplicationStream::openedWith(mode: 'log')]
        ];
    }

    public static function repeatedArgumentDataProvider(): array
    {
        return [
            'named argument'   => [
                'first'  => ['redactions' => SecretRedaction::default()],
                'second' => ['redactions' => DocumentRedaction::default()]
            ],
            'key of the array' => [
                'first'  => ['privacy' => SecretRedaction::default()],
                'second' => ['privacy' => DocumentRedaction::default()]
            ]
        ];
    }

    public static function unusualTemplatesDataProvider(): array
    {
        return [
            'no column'                 => ['entry;', 'entry;'],
            'fewer columns'             => ["%.0s%s\n", "orders\n"],
            'columns by number'         => ['%4$s %5$s', 'INFO order.placed'],
            'a column twice'            => ['%2$s %2$s', 'orders orders'],
            'a padded column'           => ['%2$-8s|%4$\'*6s', 'orders  |**INFO'],
            'a percent sign'            => ['%2$s 100%%', 'orders 100%'],
            'a column read as a number' => ['%2$d', '0']
        ];
    }

    public static function unwritableStreamsDataProvider(): array
    {
        $closed = InMemoryStream::create();
        $closed->close();

        return [
            'a text'                        => ['php://stdout', 'string'],
            'a number'                      => [5, 'int'],
            'a failed opening'              => [false, 'bool'],
            'a closed stream'               => [$closed->handle(), 'resource (closed)'],
            'a stream context'              => [stream_context_create(), 'resource (stream-context)'],
            'a directory'                   => [opendir(__DIR__), 'read-only stream'],
            'a file open for reading'       => [fopen(__FILE__, 'r'), 'read-only stream'],
            'a binary file for reading'     => [fopen(__FILE__, 'rb'), 'read-only stream'],
            'a memory stream for reading'   => [fopen('php://memory', 'r'), 'read-only stream'],
            'the output of another command' => [popen('true', 'r'), 'read-only stream']
        ];
    }

    public static function malformedTemplatesDataProvider(): array
    {
        return [
            'seven columns'               => ['%s %s %s %s %s %s %s'],
            'a seventh column by number'  => ['%7$s'],
            'a column numbered zero'      => ['%0$s'],
            'an unknown directive'        => ['%s %z'],
            'a percent sign at the end'   => ['%s 100%'],
            'a width taken from a column' => ['%*d']
        ];
    }
}
