<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

use ArrayIterator;
use ArrayObject;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use stdClass;
use Test\TinyBlocks\Logger\Models\Account;
use Test\TinyBlocks\Logger\Models\Credentials;
use Test\TinyBlocks\Logger\Models\CredentialsRedaction;
use Test\TinyBlocks\Logger\Models\FieldAddition;
use Test\TinyBlocks\Logger\Models\Plan;
use Test\TinyBlocks\Logger\Models\SelfSerialized;
use Test\TinyBlocks\Logger\Models\Serialized;
use Test\TinyBlocks\Logger\Models\Unserializable;
use TinyBlocks\Logger\Redactions\DocumentRedaction;
use TinyBlocks\Logger\Redactions\GenericRedaction;
use TinyBlocks\Logger\Redactions\Mask;
use TinyBlocks\Logger\Redactions\NameRedaction;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;

final class ObjectRedactionTest extends TestCase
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

    public function testRedactWhenFieldIsNumericThenOnlyThatKeyIsMasked(): void
    {
        /** @Given a structured logger masking a field named after a number */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::masking(mask: Mask::fixed(), fields: ['200']))
            ->build();

        /** @When logging a map and a list */
        $logger->info(message: 'entry.written', context: [
            'responses' => ['200' => 'body', '404' => 'missing'],
            'list'      => ['a', 'b']
        ]);

        /** @Then only the named key is masked */
        self::assertStringContainsString(
            'data={"responses":{"200":"********","404":"missing"},"list":["a","b"]}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenScopeIsNumericThenReachesThatPosition(): void
    {
        /** @Given a structured logger masking the value under the second position */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(
                    parent: '1',
                    redaction: GenericRedaction::masking(mask: Mask::fixed(), fields: ['value'])
                )
            )
            ->build();

        /** @When logging a list of maps */
        $logger->info(message: 'entry.written', context: ['items' => [['value' => 'a'], ['value' => 'b']]]);

        /** @Then only the element in that position is masked */
        self::assertStringContainsString(
            'data={"items":[{"value":"a"},{"value":"********"}]}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenScopeRepeatsInsideItselfThenMasksOnce(): void
    {
        /** @Given a structured logger rewriting digits inside a document */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(
                    parent: 'document',
                    redaction: GenericRedaction::replacing(pattern: '/\d/', replacement: '#1')
                )
            )
            ->build();

        /** @When logging a document nested in a document */
        $logger->info(message: 'entry.written', context: [
            'document' => ['document' => ['value' => '7'], 'value' => '8'],
            'value'    => '9'
        ]);

        /** @Then the rewriting runs a single time on each value */
        self::assertStringContainsString(
            'data={"document":{"document":{"value":"#1"},"value":"#1"},"value":"9"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenAFieldIsMaskedAndRemovedThenItIsAbsent(): void
    {
        /** @Given a structured logger masking and removing the same field */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::removing(fields: ['document']),
                DocumentRedaction::default()
            )
            ->build();

        /** @When logging that field */
        $logger->info(message: 'entry.written', context: ['document' => '12345678900', 'plan' => 'saas']);

        /** @Then the removal wins, whatever comes after it */
        self::assertStringContainsString('data={"plan":"saas"}', $this->logStream->contents());
    }

    public function testRedactWhenAllowListMeetsAnObjectThenMasksTheRest(): void
    {
        /** @Given a structured logger allowing only two fields */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::keeping(fields: ['id', 'user']))
            ->build();

        /** @When logging an object and a value object outside the list */
        $logger->info(message: 'entry.written', context: [
            'id'    => 7,
            'login' => new Credentials(user: 'maria', password: 'hunter2'),
            'email' => new Serialized(content: 'maria@example.com')
        ]);

        /** @Then only the allowed fields survive, also inside the object */
        self::assertStringContainsString(
            'data={"id":7,"login":{"user":"maria","password":"********"},"email":"********"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenFieldIsRemovedThenItIsAbsentFromObjects(): void
    {
        /** @Given a structured logger removing traces */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::removing(fields: ['trace']))
            ->build();

        /** @When logging an object that carries a trace */
        $logger->info(message: 'entry.written', context: [
            'failure' => (object)['trace' => '#0 main', 'reason' => 'boom']
        ]);

        /** @Then the property is absent from the entry */
        self::assertStringContainsString('data={"failure":{"reason":"boom"}}', $this->logStream->contents());
    }

    public function testRedactWhenObjectHasNoSecretThenWritesItAsJsonDoes(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging objects with nothing to hide */
        $logger->info(message: 'entry.written', context: [
            'at'      => new DateTimeImmutable('2026-01-02 03:04:05', new DateTimeZone('UTC')),
            'sku'     => new SelfSerialized(sku: 'a-1'),
            'plan'    => Plan::SAAS,
            'tags'    => new Serialized(content: ['a', 'b']),
            'empty'   => new stdClass(),
            'items'   => new ArrayObject(['a', 'b']),
            'handler' => static fn(): int => 1
        ]);

        /** @Then each one has the form a JSON encoder gives it */
        self::assertStringContainsString(
            'data={"at":{"date":"2026-01-02 03:04:05.000000","timezone_type":3,"timezone":"UTC"},'
            . '"sku":{"sku":"a-1"},"plan":"saas","tags":["a","b"],"empty":{},'
            . '"items":{"0":"a","1":"b"},"handler":{}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenObjectStandsForAValueThenMasksThatValue(): void
    {
        /** @Given a structured logger masking documents */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(DocumentRedaction::default())
            ->build();

        /** @When logging a document as an object that serializes to text */
        $logger->info(message: 'entry.written', context: ['document' => new Serialized(content: '12345678900')]);

        /** @Then the value behind the object is masked like any other */
        self::assertStringContainsString('data={"document":"*********00"}', $this->logStream->contents());
    }

    public function testRedactWhenPropertyIsComputedThenItIsMatchedByName(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @And an object whose properties are computed when they are read */
        $session = new class {
            public string $plan {
                get => 'saas';
            }

            public string $token {
                get => 'hunter2';
            }
        };

        /** @When logging that object */
        $logger->info(message: 'entry.written', context: ['session' => $session]);

        /** @Then both are written, as a JSON encoder does, with the secret masked */
        self::assertStringContainsString(
            'data={"session":{"plan":"saas","token":"********"}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenResourceIsUnderACoveredFieldThenMasksIt(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging a resource under a covered field */
        $logger->info(message: 'entry.written', context: ['token' => $this->logStream->handle()]);

        /** @Then the resource is masked */
        self::assertStringContainsString('data={"token":"********"}', $this->logStream->contents());
    }

    public function testRedactWhenListUnderACoveredFieldHasGapsThenMasksIt(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging a list of tokens that lost some of its elements */
        $logger->info(message: 'entry.written', context: [
            'tokens'      => array_filter(['', 'abc', 'def']),
            'credentials' => ['user' => 'ana', 4 => ['pin-1', 'pin-2']]
        ]);

        /** @Then every element is masked, and the named keys keep their meaning */
        self::assertStringContainsString(
            'data={"tokens":{"1":"********","2":"********"},"credentials":{"user":"ana","4":["********","********"]}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenPatternAdmitsAnyNumberThenPositionsMatch(): void
    {
        /** @Given a structured logger masking every field with a three digit name */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::masking(mask: Mask::fixed(), fields: ['[1-5]??']))
            ->build();

        /** @When logging a map keyed by status code */
        $logger->info(message: 'entry.written', context: [
            'responses' => ['200' => 'body', '404' => 'missing', '7' => 'other']
        ]);

        /** @Then every status code is masked and the other key is not */
        self::assertStringContainsString(
            'data={"responses":{"200":"********","404":"********","7":"other"}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenSecretIsNestedInObjectsThenMasksEveryOne(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging decoded JSON objects, serialized objects, and lists of both */
        $logger->info(message: 'entry.written', context: [
            'decoded' => (object)['users' => [(object)['api_key' => 'k-1', 'id' => 7]]],
            'wrapped' => new Serialized(content: ['client' => new Credentials(user: 'ana', password: 'hunter2')])
        ]);

        /** @Then each secret is masked and the rest is written as it was */
        self::assertStringContainsString(
            'data={"decoded":{"users":[{"api_key":"********","id":7}]},"wrapped":{"client":{"user":"ana",'
            . '"password":"********"}}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenAReferenceIsLoggedThenTheVariableIsIntact(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @And a password the application still needs */
        $password = 'hunter2';

        /** @When logging a context that holds the variable by reference */
        $logger->info(message: 'entry.written', context: [
            'password' => &$password,
            'nested'   => ['token' => &$password]
        ]);

        /** @Then the entry is masked */
        self::assertStringContainsString(
            'data={"password":"********","nested":{"token":"********"}}',
            $this->logStream->contents()
        );

        /** @And the variable of the application keeps its value */
        self::assertSame('hunter2', $password);
    }

    public function testRedactWhenScopeHoldsAnObjectThenMasksInsideTheScope(): void
    {
        /** @Given a structured logger masking the value of a document */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(
                    parent: 'document',
                    redaction: DocumentRedaction::from(fields: ['value'])
                )
            )
            ->build();

        /** @When logging the scope as an object, at the root and nested in another */
        $logger->info(message: 'entry.written', context: [
            'document' => (object)['type' => 'cpf', 'value' => '12345678901'],
            'metadata' => (object)['value' => 'marker', 'document' => (object)['value' => '98765432100']]
        ]);

        /** @Then the value is masked inside the scope only */
        self::assertStringContainsString(
            'data={"document":{"type":"cpf","value":"*********01"},"metadata":{"value":"marker",'
            . '"document":{"value":"*********00"}}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenAllowListNamesEverythingThenKeepsPositions(): void
    {
        /** @Given a structured logger allowing every field */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::keeping(fields: ['*']))
            ->build();

        /** @When logging a list */
        $logger->info(message: 'entry.written', context: ['tags' => ['a', 'b']]);

        /** @Then nothing is masked */
        self::assertStringContainsString('data={"tags":["a","b"]}', $this->logStream->contents());
    }

    public function testRedactWhenCalledDirectlyThenLeavesObjectsToTheLogger(): void
    {
        /** @Given an object outside every covered field */
        $credentials = new Credentials(user: 'maria', password: 'hunter2');

        /** @When a strategy is applied outside a logger */
        $payload = SecretRedaction::default()->redact(payload: ['login' => $credentials, 'token' => $credentials]);

        /** @Then the covered field is hidden and the other object is untouched */
        self::assertSame(['login' => $credentials, 'token' => '********'], $payload);
    }

    public function testRedactWhenFieldRemovedIsNumericThenDropsThatPosition(): void
    {
        /** @Given a structured logger removing the first position */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::removing(fields: ['0']))
            ->build();

        /** @When logging a list under a covered name */
        $logger->info(message: 'entry.written', context: ['items' => ['a', 'b']]);

        /** @Then the first element is absent */
        self::assertStringContainsString('data={"items":{"1":"b"}}', $this->logStream->contents());
    }

    public function testRedactWhenObjectCarriesASecretThenMasksItByFieldName(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging an object that exposes a password */
        $logger->info(message: 'entry.written', context: [
            'login' => new Credentials(user: 'maria', password: 'hunter2')
        ]);

        /** @Then the password is masked and the sibling property survives */
        self::assertStringContainsString(
            'data={"login":{"user":"maria","password":"********"}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenObjectIsUnderACoveredFieldThenMasksItWhole(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @When logging objects of several kinds under covered fields */
        $logger->info(message: 'entry.written', context: [
            'token'       => new Credentials(user: 'maria', password: 'hunter2'),
            'cookie'      => (object)['value' => 'hunter2'],
            'passwd'      => new Unserializable(),
            'secret'      => Plan::SAAS,
            'password'    => new Serialized(content: 'hunter2'),
            'credentials' => new Serialized(content: ['pin' => 'hunter2'])
        ]);

        /** @Then every one of them is hidden whole, whatever it carries */
        self::assertStringContainsString(
            'data={"token":"********","cookie":"********","passwd":"********","secret":"********",'
            . '"password":"********","credentials":"********"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenObjectsFollowACustomStrategyThenScopesHold(): void
    {
        /** @Given a structured logger with a scope and a custom strategy */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(
                    parent: 'address',
                    redaction: GenericRedaction::keeping(fields: ['city'])
                ),
                new CredentialsRedaction()
            )
            ->build();

        /** @When logging an object below the scope and the same object elsewhere */
        $logger->info(message: 'entry.written', context: [
            'address' => ['geo' => (object)['city' => 'Lisbon', 'street' => 'Rua A']],
            'billing' => ['geo' => (object)['city' => 'Lisbon', 'street' => 'Rua A']]
        ]);

        /** @Then the scope is known where the object is opened */
        self::assertStringContainsString(
            'data={"address":{"geo":{"city":"Lisbon","street":"********"}},"billing":{"geo":{"city":"Lisbon",'
            . '"street":"Rua A"}}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenCustomStrategyFollowsThenBadValuesAreMarked(): void
    {
        /** @Given a structured logger with a custom strategy */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(new FieldAddition(name: 'ratio', value: NAN))
            ->build();

        /** @And an empty map */
        $loop = [];

        /** @And a reference of the map to itself */
        $loop['again'] = &$loop;

        /** @When logging a context that repeats itself, with a nested object */
        $logger->info(message: 'entry.written', context: [
            'order' => 42,
            'loop'  => &$loop,
            'rate'  => [INF, 1.5],
            'login' => new Credentials(user: 'ana', password: 'p')
        ]);

        /** @Then only the bad values are replaced */
        self::assertStringContainsString(
            'data={"order":42,"loop":{"again":"[recursion]"},"rate":["[INF]",1.5],"login":{"user":"ana",'
            . '"password":"p"},"ratio":"[NAN]"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenObjectUnderACoveredFieldIsOpaqueThenHidesIt(): void
    {
        /** @Given a structured logger masking documents */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(DocumentRedaction::default())
            ->build();

        /** @When logging a document as an object with fields of its own */
        $logger->info(message: 'entry.written', context: [
            'document' => new Credentials(user: 'maria', password: 'hunter2')
        ]);

        /** @Then a mask that depends on nothing takes its place */
        self::assertStringContainsString('data={"document":"********"}', $this->logStream->contents());
    }

    public function testRedactWhenCustomStrategyIsScopedThenItReachesTheBranch(): void
    {
        /** @Given a structured logger applying a custom strategy to one branch */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(
                    parent: 'audit',
                    redaction: new FieldAddition(name: 'reviewed', value: true)
                )
            )
            ->build();

        /** @When logging that branch as a map, as an object, and nested, next to other values */
        $logger->info(message: 'entry.written', context: [
            'plan'   => Plan::SAAS,
            'audit'  => (object)['id' => 1],
            'nested' => ['audit' => ['id' => 2]],
            'scalar' => ['audit' => 'none']
        ]);

        /** @Then the strategy reaches every form of the branch and nothing else */
        self::assertStringContainsString(
            'data={"plan":"saas","audit":{"id":1,"reviewed":true},"nested":{"audit":{"id":2,"reviewed":true}},'
            . '"scalar":{"audit":"none"}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenEveryStrategyMeetsOneFieldThenAppliesInOrder(): void
    {
        /** @Given a structured logger masking a document and then rewriting the mask */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                DocumentRedaction::default(),
                GenericRedaction::replacing(pattern: '/\*+/', replacement: '#')
            )
            ->build();

        /** @When logging the document as text, number, and list */
        $logger->info(message: 'entry.written', context: [
            'document' => '12345678900',
            'nested'   => ['document' => [12345678900, null]]
        ]);

        /** @Then the second strategy sees what the first one wrote */
        self::assertStringContainsString(
            'data={"document":"#00","nested":{"document":["#00",null]}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenCustomStrategyFollowsThenItStillSeesTheObject(): void
    {
        /** @Given a structured logger with a custom strategy declared after a named one */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                SecretRedaction::default(),
                new CredentialsRedaction()
            )
            ->build();

        /** @When logging an object the custom strategy replaces, and one it does not know */
        $logger->info(message: 'entry.written', context: [
            'login'  => new Credentials(user: 'maria', password: 'hunter2'),
            'nested' => ['client' => new Credentials(user: 'ana', password: 'hunter2')]
        ]);

        /** @Then the custom strategy replaced the first, and the other one is still masked by field */
        self::assertStringContainsString(
            'data={"login":"[credentials]","nested":{"client":{"user":"ana","password":"********"}}}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenCustomStrategyAddsAFieldThenOnlyLaterOnesSeeIt(): void
    {
        /** @Given a structured logger with a custom strategy between two named ones */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                DocumentRedaction::default(),
                new FieldAddition(name: 'document', value: 'doc-7'),
                new FieldAddition(name: 'token', value: 't-1'),
                SecretRedaction::default(),
                NameRedaction::default()
            )
            ->build();

        /** @When logging any context */
        $logger->info(message: 'entry.written', context: ['name' => 'Maria']);

        /** @Then the strategy declared before leaves the new field alone, and the ones declared after apply */
        self::assertStringContainsString(
            'data={"name":"Ma***","document":"doc-7","token":"********"}',
            $this->logStream->contents()
        );
    }

    public function testRedactWhenArrayObjectHasPropertiesThenWritesOnlyItsElements(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @And objects that stand for their elements and have a property of their own */
        $tags = new class (['a']) extends ArrayObject {
            public string $source = 'import';
        };
        $pages = new class (['b']) extends ArrayIterator {
            public string $source = 'import';
        };

        /** @When logging them */
        $logger->info(message: 'entry.written', context: ['tags' => $tags, 'pages' => $pages]);

        /** @Then only the elements are written, as a JSON encoder does */
        self::assertStringContainsString('data={"tags":{"0":"a"},"pages":{"0":"b"}}', $this->logStream->contents());
    }

    public function testRedactWhenCustomStrategyMeetsAnObjectThenPrivateStateStaysOut(): void
    {
        /** @Given a structured logger with a custom strategy narrowed to one branch */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(parent: 'account', redaction: new FieldAddition(name: 'plan', value: 'saas'))
            )
            ->build();

        /** @When logging an object with private state under that branch */
        $logger->info(message: 'entry.written', context: ['account' => new Account(pin: '1234', user: 'ana')]);

        /** @Then the strategy receives only what is public */
        self::assertStringContainsString(
            'data={"account":{"user":"ana","plan":"saas"}}',
            $this->logStream->contents()
        );
    }
}
