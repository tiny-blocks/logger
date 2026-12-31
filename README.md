# Logger

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/logger/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [StreamLogger](#streamlogger)
    + [StreamLoggerBuilder](#streamloggerbuilder-1)
    + [Logger](#logger-1)
    + [Correlation](#correlation)
    + [LogLevel](#loglevel)
    + [TelemetryLogger](#telemetrylogger)
    + [TelemetryLoggerBuilder](#telemetryloggerbuilder-1)
    + [Metric](#metric)
    + [MetricUnit](#metricunit)
    + [MetricName](#metricname)
    + [MetricNamespace](#metricnamespace)
    + [MetricField](#metricfield)
    + [MetricDimension](#metricdimension)
    + [MetricFormat](#metricformat)
    + [EmbeddedMetricFormat](#embeddedmetricformat)
    + [Redaction](#redaction)
    + [SecretRedaction](#secretredaction)
    + [NameRedaction](#nameredaction)
    + [EmailRedaction](#emailredaction)
    + [PhoneRedaction](#phoneredaction)
    + [DocumentRedaction](#documentredaction)
    + [BirthDateRedaction](#birthdateredaction)
    + [PostalCodeRedaction](#postalcoderedaction)
    + [QueryStringRedaction](#querystringredaction)
    + [QueryParametersRedaction](#queryparametersredaction)
    + [FilterExpressionRedaction](#filterexpressionredaction)
    + [GenericRedaction](#genericredaction)
    + [Mask](#mask)
    + [Visibility](#visibility)
    + [InMemoryLogger](#inmemorylogger)
    + [LogEntries](#logentries)
    + [LogEntry](#logentry)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

[Logger](https://tiny-blocks.github.io/logger/) is a [PSR-3](https://www.php-fig.org/psr/psr-3/) logger that writes one
structured line per entry, with the time, the component, the correlation id, the level, a key, and the data as JSON. It
masks passwords, documents, emails, and other sensitive data before the line is written, and publishes metrics on the
same stream.

It writes to a stream, `STDERR` by default, and leaves storage, rotation, and delivery to the platform that collects the
output.

## Installation

```bash
composer require tiny-blocks/logger
```

## How to use

Build a logger once, where the application is assembled, and pass it to the classes that log.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\LogLevel;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'order-service')
    ->withRedactions(SecretRedaction::default())
    ->withCorrelation(correlation: Correlation::from(correlationId: 'req-1'))
    ->withMinimumLevel(minimumLevel: LogLevel::INFO)
    ->build();

$logger->info(message: 'order.placed', context: ['orderId' => 42, 'accessToken' => 'eyJhbGciOi']);
# 2026-02-21T16:00:00+00:00 component=order-service correlation_id=req-1 level=INFO key=order.placed
# data={"orderId":42,"accessToken":"********"}
```

The entry is a single line. It is broken here, and in the examples below, only to fit the page, and some examples show
only the part that matters.

The short examples use this `$logger`. The loggers are in `TinyBlocks\Logger`, the redactions in
`TinyBlocks\Logger\Redactions`, and the classes of a metric in `TinyBlocks\Logger\Metrics`.

The exceptions are in `TinyBlocks\Logger\Exceptions`.

### StreamLogger

Writes each entry as one line on a stream. It implements [Logger](#logger-1), which explains the levels, the message,
and the context.

An exception, under any key of the context, is written with its class, message, code, file, and line, followed by the
exceptions that caused it, up to ten in all. The stack trace and the arguments of the calls are not written.

```php
$cause = new LogicException('No space left.');
$logger->error(message: 'order.failed', context: ['exception' => new RuntimeException('Disk full.', 5, $cause)]);
# data={"exception":{"class":"RuntimeException","message":"Disk full.","code":5,"file":"/app/order.php:20",
# "previous":{"class":"LogicException","message":"No space left.","code":0,"file":"/app/order.php:19"}}}
```

Any other object is written as `json_encode` writes it. A value that JSON cannot represent is replaced by a marker, and
the rest of the entry is written.

| Value                                     | Written as                           |
|-------------------------------------------|--------------------------------------|
| A byte that is not valid UTF-8            | The Unicode replacement character.   |
| `NAN`, `INF`, `-INF`                      | `[NAN]`, `[INF]`, `[-INF]`           |
| A resource                                | `[resource (stream)]`                |
| An enum case with no value                | `[Acme\Channel::EMAIL]`              |
| An object whose `jsonSerialize()` raises  | `[Acme\Order raised LogicException]` |
| A value that contains itself              | `[recursion]`                        |
| A level nested deeper than 64             | `[too deep]`                         |
| Objects repeated over 10,000 times in all | `[repeated too many times]`          |

#### StreamLogger::builder

Returns a [StreamLoggerBuilder](#streamloggerbuilder-1), which configures the logger.

```php
StreamLogger::builder()->build()->info(message: 'user.created');
# component= correlation_id= level=INFO key=user.created data=[]
```

#### StreamLogger::from

Creates a logger from a [StreamLoggerBuilder](#streamloggerbuilder-1). It is what
[StreamLoggerBuilder::build](#streamloggerbuilderbuild) calls, and it raises the same exceptions.

```php
StreamLogger::from(builder: StreamLogger::builder())->info(message: 'user.created');
# component= correlation_id= level=INFO key=user.created data=[]
```

### StreamLoggerBuilder

Configures a [StreamLogger](#streamlogger). Every method that starts with `with` returns a copy, and leaves the original
builder as it is.

#### StreamLoggerBuilder::default

Creates a builder with the default options. [StreamLogger::builder](#streamloggerbuilder) is the short way to call it.

```php
StreamLoggerBuilder::default()->withComponent(component: 'billing')->build()->info(message: 'invoice.sent');
# component=billing correlation_id= level=INFO key=invoice.sent data=[]
```

#### StreamLoggerBuilder::withComponent

Names the system that logs. It is empty when omitted.

```php
StreamLogger::builder()->withComponent(component: 'user-service')->build()->info(message: 'user.created');
# component=user-service correlation_id= level=INFO key=user.created data=[]
```

#### StreamLoggerBuilder::withStream

Sets the open stream that receives the lines. It is `STDERR` when omitted.

```php
$printer = StreamLogger::builder()->withStream(stream: fopen('php://stdout', 'wb'))->build();
```

The stream is checked by [StreamLoggerBuilder::build](#streamloggerbuilderbuild). **A line that cannot be written later,
on a full disk for example, is lost with a PHP notice and no exception.**

#### StreamLoggerBuilder::withMinimumLevel

Discards the entries below a [LogLevel](#loglevel). It is `LogLevel::DEBUG` when omitted, which writes everything.

```php
$quiet = StreamLogger::builder()->withMinimumLevel(minimumLevel: LogLevel::WARNING)->build();
$quiet->info(message: 'order.placed');
$quiet->warning(message: 'stock.low');
# level=WARNING key=stock.low data=[]
```

#### StreamLoggerBuilder::withTemplate

Sets the format of the line. It is a `sprintf` template with six texts, in this order: time, component, correlation id,
level, key, and data. End it with a line break, since none is added, and write a percent sign as `%%`.

```php
$custom = StreamLogger::builder()->withTemplate(template: "[%s] %s | %s | %s | %s | %s\n")->build();
$custom->info(message: 'custom.event', context: ['value' => 42]);
# [2026-02-21T16:00:00+00:00]  |  | INFO | custom.event | {"value":42}
```

An empty text is the default format. A template can use fewer texts, or name them by position, such as `%4$s`. The
template is checked by [StreamLoggerBuilder::build](#streamloggerbuilderbuild).

The key keeps its spaces, so it can be a sentence. Control and invisible characters are escaped, and so is every space
in the component and in the correlation id. In the key, only the space before a word with an equals sign is escaped, as
in `\u0020data=`, so a key cannot imitate a column written as `name=`. Other separators, such as the `|` above, are not
escaped, so name the columns when a key can carry text from outside.

#### StreamLoggerBuilder::withJsonLines

Writes each entry as one JSON object, for the platforms that find the fields of a line by themselves. The last of
[withTemplate](#streamloggerbuilderwithtemplate) and `withJsonLines` wins.

```php
StreamLogger::builder()->withJsonLines()->build()->info(message: 'order.placed', context: ['orderId' => 42]);
# {"time":"2026-02-21T16:00:00.123+00:00","component":"","correlation_id":"","level":"INFO","key":"order.placed",
# "data":{"orderId":42}}
```

#### StreamLoggerBuilder::withRedactions

Adds redactions to the ones already set. They are applied in the order given. **Nothing is redacted when it is
omitted.** [Redaction](#redaction) explains how the fields are found.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Redactions\DocumentRedaction;
use TinyBlocks\Logger\Redactions\EmailRedaction;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withRedactions(
        EmailRedaction::default(),
        SecretRedaction::default(),
        DocumentRedaction::from(fields: ['cpf', 'cnpj'], visibleSuffixLength: 3)
    )
    ->build();

$logger->info(message: 'user.registered', context: [
    'cpf'      => '12345678900',
    'email'    => 'john@example.com',
    'password' => 's3cr3t'
]);
# data={"cpf":"********900","email":"jo**@example.com","password":"********"}
```

#### StreamLoggerBuilder::withCorrelation

Binds the logger to a [Correlation](#correlation) from the start. [Logger::withCorrelation](#loggerwithcorrelation)
binds one that is already built.

```php
$builder = StreamLogger::builder()->withCorrelation(correlation: Correlation::from(correlationId: 'req-1'));
$builder->build()->info(message: 'payment.started');
# correlation_id=req-1 level=INFO key=payment.started data=[]
```

#### StreamLoggerBuilder::build

Creates the [StreamLogger](#streamlogger).

```php
$builder = StreamLogger::builder()->withComponent(component: 'billing')->withJsonLines();
$builder->build()->notice(message: 'invoice.overdue', context: ['days' => 12]);
# {"time":"2026-02-21T16:00:00.123+00:00","component":"billing","correlation_id":"","level":"NOTICE",
# "key":"invoice.overdue","data":{"days":12}}
```

Raises `UnwritableStream` when the stream is not an open one, such as the `false` of an `fopen` that failed or the path
of a file, and when it was opened only for reading. Raises `MalformedTemplate` when the template asks for more than six
texts, or has a directive that `sprintf` does not know.

### Logger

The interface of the loggers, which is the PSR-3 `LoggerInterface` plus [withCorrelation](#loggerwithcorrelation).
[StreamLogger](#streamlogger), [TelemetryLogger](#telemetrylogger), and [InMemoryLogger](#inmemorylogger) implement it.
Depend on one of the two interfaces, so that a test can replace the logger.

There is one method for each PSR-3 level: `debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, and
`emergency`. `log` takes the level as a [LogLevel](#loglevel), or as text in any letter case.

```php
$logger->warning(message: 'stock.low');
# level=WARNING key=stock.low data=[]
$logger->log(LogLevel::NOTICE, 'stock.counted');
# level=NOTICE key=stock.counted data=[]
$logger->log('critical', 'stock.empty', ['sku' => 'A']);
# level=CRITICAL key=stock.empty data={"sku":"A"}
```

`log` raises `UnknownLogLevel`, a `Psr\Log\InvalidArgumentException`, when it receives any other value.

The message is the key of the event. Use a short and fixed one, such as `order.placed`, and put what varies in the
context, so the entries of one event can be found together. Placeholders such as `{id}` are not replaced.

An entry has no size limit, and some log drivers split a line above 16 KB, so log identifiers and counts instead of
whole lists.

**Redactions apply to the context only.** The message is written as it is, so never put sensitive data in it.

#### Logger::withCorrelation

Returns a new logger bound to a [Correlation](#correlation), and leaves the original one as it is.

```php
$correlated = $logger->withCorrelation(correlation: Correlation::from(correlationId: 'req-2'));
$correlated->info(message: 'payment.started');
# correlation_id=req-2 level=INFO key=payment.started data=[]
```

### Correlation

The id that connects the entries of one request. It is read in the property `correlationId`.

Without a bound correlation, a text under the `correlation_id` key of the context fills the column, and stays in the
data. A redaction of that field reaches both.
[tiny-blocks/http-correlation-id](https://github.com/tiny-blocks/http-correlation-id) logs with that key, so its entries
need no configuration.

```php
StreamLogger::builder()->build()->info(message: 'payment.started', context: ['correlation_id' => 'req-3']);
# correlation_id=req-3 level=INFO key=payment.started data={"correlation_id":"req-3"}
```

#### Correlation::from

Creates a correlation from its id.

```php
Correlation::from(correlationId: 'req-1')->correlationId; # req-1
```

### LogLevel

The PSR-3 levels, from the least to the most severe. The value of each case is its name.

| Case        | Severity |
|-------------|----------|
| `DEBUG`     | 0        |
| `INFO`      | 1        |
| `NOTICE`    | 2        |
| `WARNING`   | 3        |
| `ERROR`     | 4        |
| `CRITICAL`  | 5        |
| `ALERT`     | 6        |
| `EMERGENCY` | 7        |

#### LogLevel::fromPsrLevel

Reads a level as `log` of [Logger](#logger-1) does, from a `LogLevel` or from text in any letter case.

```php
LogLevel::fromPsrLevel(level: 'warning'); # LogLevel::WARNING
```

Raises `UnknownLogLevel` for any other value.

#### LogLevel::severity

Returns the position of the level in the table above.

```php
LogLevel::DEBUG->severity(); # 0
```

#### LogLevel::isAtLeast

Tells whether the level is as severe as another one, or more.

```php
LogLevel::CRITICAL->isAtLeast(threshold: LogLevel::WARNING); # true
```

### TelemetryLogger

Writes entries as [StreamLogger](#streamlogger) does, and publishes metrics on the same stream. It implements
[Logger](#logger-1) too.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Metrics\CloudWatch\EmbeddedMetricFormat;
use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Metrics\MetricUnit;
use TinyBlocks\Logger\TelemetryLogger;

$logger = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())
    ->withComponent(component: 'schedule')
    ->build();

$metric = Metric::of(name: 'OfferResponseTime', namespace: 'Acme/Waitlist')
    ->withUnit(unit: MetricUnit::SECONDS)
    ->withValue(value: 12.5)
    ->withField(name: 'tenant_id', value: 'abc-123')
    ->withDimension(name: 'plan', value: 'saas');

$logger->info(message: 'offer.answered');
$logger->metric(metric: $metric);
# {"tenant_id":"abc-123","component":"schedule","correlation_id":"","plan":"saas","OfferResponseTime":12.5,
# "_aws":{"Timestamp":1771891200000,"CloudWatchMetrics":[{"Namespace":"Acme/Waitlist","Dimensions":[["plan"]],
# "Metrics":[{"Name":"OfferResponseTime","Unit":"Seconds"}]}]}}
```

#### TelemetryLogger::builder

Returns a [TelemetryLoggerBuilder](#telemetryloggerbuilder-1) for a [MetricFormat](#metricformat), the format in which
the metrics are written.

```php
$builder = TelemetryLogger::builder(format: EmbeddedMetricFormat::default());
$builder->build()->warning(message: 'offer.expired', context: ['offerId' => 7]);
# component= correlation_id= level=WARNING key=offer.expired data={"offerId":7}
```

#### TelemetryLogger::from

Creates a logger from a [TelemetryLoggerBuilder](#telemetryloggerbuilder-1). It is what
[TelemetryLoggerBuilder::build](#telemetryloggerbuilderbuild) calls, and it raises the same exceptions.

```php
$builder = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())->withComponent(component: 'schedule');
TelemetryLogger::from(builder: $builder)->info(message: 'offer.answered');
# component=schedule correlation_id= level=INFO key=offer.answered data=[]
```

#### TelemetryLogger::metric

Writes a [Metric](#metric) in the format of the metric backend, on the same stream as the entries.

```php
$telemetry = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())->build();
$telemetry->metric(metric: Metric::of(name: 'OfferAccepted', namespace: 'Acme/Waitlist'));
# {"component":"","correlation_id":"","OfferAccepted":1,
# "_aws":{"Timestamp":1771891200000,"CloudWatchMetrics":[{"Namespace":"Acme/Waitlist","Dimensions":[[]],
# "Metrics":[{"Name":"OfferAccepted","Unit":"Count"}]}]}}
```

Each metric is a line of its own, with the component and the correlation id of the logger. Bind the id with
[withCorrelation](#loggerwithcorrelation), because one given only in the context of an entry does not reach the metrics.
The minimum level does not affect them either.

The logger fills the fields `component` and `correlation_id`, and keeps the ones of the metric only when it has none.

It refuses some metrics:

| Exception                   | Raised when                                                                                                   |
|-----------------------------|---------------------------------------------------------------------------------------------------------------|
| `UnboundedDimension`        | The format refuses the name of a dimension, because its values never stop growing.                            |
| `RedactedDimension`         | A redaction of the logger hides the value or a part of it. Otherwise it would reach the index of the backend. |
| `DuplicateMetricIdentifier` | The metric or a dimension is named `component` or `correlation_id`.                                           |

For the first two, write the value with [Metric::withField](#metricwithfield) instead.

### TelemetryLoggerBuilder

Configures a [TelemetryLogger](#telemetrylogger). It has the options of [StreamLoggerBuilder](#streamloggerbuilder-1),
with the same defaults and rules, and every one returns a copy.

#### TelemetryLoggerBuilder::from

Creates a builder for a [MetricFormat](#metricformat). [TelemetryLogger::builder](#telemetryloggerbuilder) is the short
way to call it.

```php
$builder = TelemetryLoggerBuilder::from(format: EmbeddedMetricFormat::default());
$builder->build()->error(message: 'offer.failed');
# component= correlation_id= level=ERROR key=offer.failed data=[]
```

#### TelemetryLoggerBuilder::withComponent

Names the system that logs, on the entries and on the metrics. See
[StreamLoggerBuilder::withComponent](#streamloggerbuilderwithcomponent).

```php
$builder = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())->withComponent(component: 'schedule');
$builder->build()->metric(metric: Metric::of(name: 'OfferAccepted', namespace: 'Acme/Waitlist'));
# {"component":"schedule","correlation_id":"","OfferAccepted":1,
# "_aws":{"Timestamp":1771891200000,"CloudWatchMetrics":[{"Namespace":"Acme/Waitlist","Dimensions":[[]],
# "Metrics":[{"Name":"OfferAccepted","Unit":"Count"}]}]}}
```

#### TelemetryLoggerBuilder::withStream

Sets the open stream that receives the entries and the metrics. See
[StreamLoggerBuilder::withStream](#streamloggerbuilderwithstream).

```php
$builder = TelemetryLogger::builder(format: EmbeddedMetricFormat::default());
$printer = $builder->withStream(stream: fopen('php://stdout', 'wb'))->build();
```

#### TelemetryLoggerBuilder::withMinimumLevel

Discards the entries below a level. See [StreamLoggerBuilder::withMinimumLevel](#streamloggerbuilderwithminimumlevel).

```php
$builder = TelemetryLogger::builder(format: EmbeddedMetricFormat::default());
$quiet = $builder->withMinimumLevel(minimumLevel: LogLevel::ERROR)->build();
$quiet->warning(message: 'offer.expired');
# No entry. A metric is still written.
```

#### TelemetryLoggerBuilder::withTemplate

Sets the format of the line of an entry. See [StreamLoggerBuilder::withTemplate](#streamloggerbuilderwithtemplate).

```php
$builder = TelemetryLogger::builder(format: EmbeddedMetricFormat::default());
$builder->withTemplate(template: "%s %s %s %s %s\n")->build()->info(message: 'offer.answered');
# 2026-02-21T16:00:00+00:00   INFO offer.answered
```

#### TelemetryLoggerBuilder::withJsonLines

Writes each entry as one JSON object. A metric keeps the shape of its format. See
[StreamLoggerBuilder::withJsonLines](#streamloggerbuilderwithjsonlines).

```php
$builder = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())->withJsonLines();
$builder->build()->info(message: 'offer.answered', context: ['offerId' => 7]);
# {"time":"2026-02-21T16:00:00.123+00:00","component":"","correlation_id":"","level":"INFO","key":"offer.answered",
# "data":{"offerId":7}}
```

#### TelemetryLoggerBuilder::withRedactions

Adds redactions to the ones already set. They mask the context of the entries and the fields of the metrics. See
[StreamLoggerBuilder::withRedactions](#streamloggerbuilderwithredactions).

```php
$builder = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())->withRedactions(EmailRedaction::default());
$metric = Metric::of(name: 'OfferAccepted', namespace: 'Acme')->withField(name: 'email', value: 'john@example.com');
$builder->build()->metric(metric: $metric);
# {"email":"jo**@example.com","component":"","correlation_id":"","OfferAccepted":1,
# "_aws":{"Timestamp":1771891200000,"CloudWatchMetrics":[{"Namespace":"Acme","Dimensions":[[]],
# "Metrics":[{"Name":"OfferAccepted","Unit":"Count"}]}]}}
```

#### TelemetryLoggerBuilder::withCorrelation

Binds the entries and the metrics to a [Correlation](#correlation) from the start. See
[StreamLoggerBuilder::withCorrelation](#streamloggerbuilderwithcorrelation).

```php
$builder = TelemetryLogger::builder(format: EmbeddedMetricFormat::default());
$correlated = $builder->withCorrelation(correlation: Correlation::from(correlationId: 'req-1'))->build();
$correlated->metric(metric: Metric::of(name: 'OfferAccepted', namespace: 'Acme/Waitlist'));
# {"component":"","correlation_id":"req-1","OfferAccepted":1,
# "_aws":{"Timestamp":1771891200000,"CloudWatchMetrics":[{"Namespace":"Acme/Waitlist","Dimensions":[[]],
# "Metrics":[{"Name":"OfferAccepted","Unit":"Count"}]}]}}
```

#### TelemetryLoggerBuilder::build

Creates the [TelemetryLogger](#telemetrylogger). Raises `UnwritableStream` and `MalformedTemplate` in the same cases as
[StreamLoggerBuilder::build](#streamloggerbuilderbuild).

```php
$telemetry = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())->build();
$telemetry->critical(message: 'waitlist.full', context: ['size' => 500]);
# component= correlation_id= level=CRITICAL key=waitlist.full data={"size":500}
```

### Metric

A measurement, with no relation to a backend. Every method that starts with `with` returns a copy. Its properties are
`name`, `unit`, `value`, `namespace`, `fields`, and `dimensions`.

A field and a dimension both add a named value to the metric. They differ in cost:

|          | Field                               | Dimension                                                       |
|----------|-------------------------------------|-----------------------------------------------------------------|
| Used for | Querying the record.                | Splitting the metric into series.                               |
| Cost     | None beyond the line.               | Each distinct set of values is a series that the backend bills. |
| Suits    | Any value, such as an identifier.   | A few known values, such as a plan.                             |
| Value    | Text or number. Redactions mask it. | Text. Redactions refuse it.                                     |

#### Metric::of

Creates a metric from its name and its namespace, which counts one occurrence.

```php
$metric = Metric::of(name: 'OfferAccepted', namespace: 'Acme/Waitlist');
$metric->value; # 1
$metric->unit;  # MetricUnit::COUNT
```

Raises `BlankMetricIdentifier` when the name or the namespace is blank.

#### Metric::withValue

Changes the measured value.

```php
Metric::of(name: 'UploadSize', namespace: 'Acme/Files')->withValue(value: 2048)->value; # 2048
```

#### Metric::withUnit

Changes the [unit](#metricunit) of the value.

```php
$metric = Metric::of(name: 'UploadSize', namespace: 'Acme/Files')->withUnit(unit: MetricUnit::BYTES);
$metric->unit; # MetricUnit::BYTES
```

#### Metric::withField

Adds a field, or replaces the one with the same name.

```php
$metric = Metric::of(name: 'OfferAccepted', namespace: 'Acme/Waitlist');
$metric->withField(name: 'tenant_id', value: 'abc-123')->fields['tenant_id']->value; # abc-123
```

Raises `BlankMetricIdentifier` when the name is blank, and `DuplicateMetricIdentifier` when the metric or a dimension
has the same name.

#### Metric::withDimension

Adds a dimension, or replaces the one with the same name.

```php
$metric = Metric::of(name: 'OfferAccepted', namespace: 'Acme/Waitlist');
$metric->withDimension(name: 'plan', value: 'saas')->dimensions['plan']->value; # saas
```

Raises `BlankMetricIdentifier` when the name is blank, and `DuplicateMetricIdentifier` when the metric or a field has
the same name.

#### Metric::withoutFields

Returns the metric without its fields.

```php
$metric = Metric::of(name: 'OfferAccepted', namespace: 'Acme/Waitlist')->withField(name: 'tenant_id', value: 'abc');
$metric->withoutFields()->fields; # []
```

### MetricUnit

The unit of a metric. The value of each case is its [UCUM](https://ucum.org/) symbol. There are no multiples, so half a
second is `0.5` in `SECONDS`.

| Case      | Value     |
|-----------|-----------|
| `COUNT`   | `{count}` |
| `SECONDS` | `s`       |
| `BYTES`   | `By`      |
| `BITS`    | `bit`     |
| `PERCENT` | `%`       |
| `NONE`    | `1`       |

### MetricName

The name of a metric, read in the property `value`. [Metric::of](#metricof) creates it.

#### MetricName::from

Creates a name from a text. Raises `BlankMetricIdentifier` when it is blank.

```php
MetricName::from(value: 'OfferAccepted')->value; # OfferAccepted
```

### MetricNamespace

The namespace of a metric, read in the property `value`. [Metric::of](#metricof) creates it.

#### MetricNamespace::from

Creates a namespace from a text. Raises `BlankMetricIdentifier` when it is blank.

```php
MetricNamespace::from(value: 'Acme/Waitlist')->value; # Acme/Waitlist
```

### MetricField

A field of a metric, with the properties `name` and `value`. [Metric::withField](#metricwithfield) creates it.

#### MetricField::of

Creates a field from its name and its value, a text or a number. Raises `BlankMetricIdentifier` when the name is blank.

```php
$field = MetricField::of(name: 'attempts', value: 3);
$field->value; # 3
```

### MetricDimension

A dimension of a metric, with the properties `name` and `value`. [Metric::withDimension](#metricwithdimension) creates
it.

#### MetricDimension::of

Creates a dimension from its name and its value, a text. Raises `BlankMetricIdentifier` when the name is blank.

```php
$dimension = MetricDimension::of(name: 'plan', value: 'saas');
$dimension->name; # plan
```

### MetricFormat

The interface of a format for a metric backend. [EmbeddedMetricFormat](#embeddedmetricformat) implements it. Implement
it to write for another backend.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Metrics\MetricFormat;
use TinyBlocks\Logger\TelemetryLogger;

final readonly class PlainMetricFormat implements MetricFormat
{
    public function format(Metric $metric): array
    {
        return [
            'name'      => $metric->name->value,
            'unit'      => $metric->unit->value,
            'value'     => $metric->value,
            'namespace' => $metric->namespace->value,
            'component' => $metric->fields['component']->value
        ];
    }
}

$logger = TelemetryLogger::builder(format: new PlainMetricFormat())->withComponent(component: 'schedule')->build();

$logger->metric(metric: Metric::of(name: 'AppointmentCreated', namespace: 'Acme/Schedule'));
# {"name":"AppointmentCreated","unit":"{count}","value":1,"namespace":"Acme/Schedule","component":"schedule"}
```

#### MetricFormat::format

Returns the array that is written as JSON. The `fields` and `dimensions` of the metric are keyed by name, and each item
has a `name` and a `value`. The component and the correlation id arrive as the fields `component` and `correlation_id`.

```php
$metric = Metric::of(name: 'OfferAccepted', namespace: 'Acme/Waitlist')->withDimension(name: 'plan', value: 'saas');
array_keys(EmbeddedMetricFormat::default()->format(metric: $metric)); # ['plan', 'OfferAccepted', '_aws']
```

It may raise `UnboundedDimension` to refuse a dimension.

### EmbeddedMetricFormat

The Amazon CloudWatch Embedded Metric Format, in `TinyBlocks\Logger\Metrics\CloudWatch`. CloudWatch reads it from the
log stream, with no call to its API. It implements [MetricFormat](#metricformat), and
[TelemetryLogger](#telemetrylogger) shows an example.

**CloudWatch does not publish a metric that breaks one of its limits, and nothing is raised.** Watch the metric
`EMFValidationErrors` in the namespace `AWS/Logs`, which counts these errors.

| Part of the metric   | Limit in CloudWatch                                             |
|----------------------|-----------------------------------------------------------------|
| Name and namespace   | 1 to 255 printable ASCII characters.                            |
| Value                | From -2^360 to 2^360, without `NAN` and `INF`.                  |
| Dimensions           | Up to 30.                                                       |
| Name of a dimension  | 1 to 250 printable ASCII characters, the first one not a colon. |
| Value of a dimension | 1 to 1,024 printable ASCII characters, not only spaces.         |

The format fills the key `_aws`, so give this name to no metric, field, or dimension.

#### EmbeddedMetricFormat::default

Creates the format. It refuses no dimension.

```php
$metric = Metric::of(name: 'UploadSize', namespace: 'Acme/Files')->withUnit(unit: MetricUnit::BYTES);
$record = EmbeddedMetricFormat::default()->format(metric: $metric);
$record['_aws']['CloudWatchMetrics'][0]['Metrics']; # [['Name' => 'UploadSize', 'Unit' => 'Bytes']]
```

#### EmbeddedMetricFormat::withUnboundedDimensions

Refuses the dimensions with these names, besides the ones already refused, because their values never stop growing. The
logger then raises `UnboundedDimension`.

```php
$format = EmbeddedMetricFormat::default()->withUnboundedDimensions('tenant_id', 'user_id');
$metric = Metric::of(name: 'SignIn', namespace: 'Acme')->withDimension(name: 'tenant_id', value: 'abc-123');
TelemetryLogger::builder(format: $format)->build()->metric(metric: $metric); # Raises UnboundedDimension.
```

### Redaction

The interface of the redactions. Give the logger one redaction for each kind of data to hide, with
[withRedactions](#streamloggerbuilderwithredactions).

Every redaction that takes `fields` finds them by these rules:

| Rule                                   | Example                                                                    |
|----------------------------------------|----------------------------------------------------------------------------|
| Any depth, in arrays and in objects.   | `email` is found in `['user' => ['email' => '...']]`.                      |
| The spelling does not count.           | `postal_code` covers `postalCode` and `POSTAL-CODE`, but not `postalcode`. |
| `*` stands for any text.               | `*_name` covers `client_name` and `holderName`, but not `name`.            |
| A number is masked as text.            | `document` hides `12345678900` as it hides `'12345678900'`.                |
| Every value of a list is masked.       | `phone` hides both values of `['phone' => ['1199887766', '1188776655']]`.  |
| An object with fields is hidden whole. | `credentials` hides `['credentials' => $signIn]`.                          |

A redaction reads the public properties of an object, or what its `jsonSerialize()` returns. A pattern covers fields
that are added later and nobody remembers to declare.

**When a covered field holds an array with text keys, only [SecretRedaction](#secretredaction) hides all its values.**
The other redactions mask only the keys inside it that match, and so does the default `SecretRedaction` under
`credentials`. To hide all of them, combine [under](#genericredactionunder) and [keeping](#genericredactionkeeping):

```php
$credentials = GenericRedaction::under(parent: 'credentials', redaction: GenericRedaction::keeping(fields: []));
$credentials->redact(payload: ['credentials' => ['user' => 'bob']]); # ['credentials' => ['user' => '********']]
```

**A value that is not longer than its visible part is written whole.** For short values, show fewer characters.

Implement the interface for a rule of your own:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Redactions\Redaction;
use TinyBlocks\Logger\StreamLogger;

final readonly class CoordinatesRedaction implements Redaction
{
    public function redact(array $payload): array
    {
        return isset($payload['latitude']) ? ['latitude' => round($payload['latitude'], 1)] + $payload : $payload;
    }
}

$logger = StreamLogger::builder()->withRedactions(new CoordinatesRedaction())->build();

$logger->info(message: 'driver.moved', context: ['latitude' => 51.5237]);
# data={"latitude":51.5}
```

Pass it to the logger next to the redactions of the library, instead of calling them from inside it. Only the logger
applies them to the fields of objects.

#### Redaction::redact

Receives the whole context, with the objects as they were logged, and returns the array to write. The examples of the
redactions below call it directly to show their results.

```php
EmailRedaction::default()->redact(payload: ['email' => 'john@example.com']); # ['email' => 'jo**@example.com']
```

### SecretRedaction

Hides credentials whole, with a mask of eight characters that does not reveal the length. It implements
[Redaction](#redaction).

#### SecretRedaction::default

Covers the names that credentials usually have:

- Any field whose name contains `token`, `secret`, `cookie`, `passwd`, `password`, `passphrase`, `api_key`, `apikey`,
  `private_key`, `privatekey`, `access_key`, `signing_key`, `encryption_key`, `credentials`, or `authorization`.
- Any field whose name ends with `_pwd` or `credential`.
- The fields `pwd`, `passcode`, `jwt`, `bearer`, `otp`, `cvv`, `cvc`, and `phpsessid`.

```php
SecretRedaction::default()->redact(payload: ['X-Api-Key' => 'ak-1']); # ['X-Api-Key' => '********']
```

#### SecretRedaction::from

Covers the fields you name, with a mask of the length you choose. It has eight characters when omitted.

```php
$pins = SecretRedaction::from(fields: ['pin'], fixedMaskLength: 4);
$pins->redact(payload: ['pin' => '123456']); # ['pin' => '****']
```

Raises `NegativeMaskLength` when the length is negative.

### NameRedaction

Masks the name of a person and leaves its start visible. It implements [Redaction](#redaction).

#### NameRedaction::default

Covers the field `name`, and shows the first 2 characters.

```php
NameRedaction::default()->redact(payload: ['name' => 'Gustavo']); # ['name' => 'Gu*****']
```

#### NameRedaction::from

Covers the fields you name. `visiblePrefixLength` is the number of characters to show, 2 when omitted.

```php
$names = NameRedaction::from(fields: ['name', '*_name'], visiblePrefixLength: 3);
$names->redact(payload: ['firstName' => 'Gustavo']); # ['firstName' => 'Gus****']
```

Raises `NegativeVisibleLength` when the length is negative.

### EmailRedaction

Masks an email and leaves its start and its domain visible. A value without an `@` is hidden whole. It implements
[Redaction](#redaction).

#### EmailRedaction::default

Covers the field `email`, and shows the first 2 characters.

```php
EmailRedaction::default()->redact(payload: ['email' => 'john@example.com']); # ['email' => 'jo**@example.com']
```

#### EmailRedaction::from

Covers the fields you name. `visiblePrefixLength` is the number of characters to show before the domain, 2 when omitted.

```php
$emails = EmailRedaction::from(fields: ['contact'], visiblePrefixLength: 1);
$emails->redact(payload: ['contact' => 'john@example.com']); # ['contact' => 'j***@example.com']
```

Raises `NegativeVisibleLength` when the length is negative.

### PhoneRedaction

Masks a phone number and leaves its end visible. It implements [Redaction](#redaction).

#### PhoneRedaction::default

Covers the field `phone`, and shows the last 4 characters.

```php
PhoneRedaction::default()->redact(payload: ['phone' => '+5511999887766']); # ['phone' => '**********7766']
```

#### PhoneRedaction::from

Covers the fields you name. `visibleSuffixLength` is the number of characters to show, 4 when omitted.

```php
$phones = PhoneRedaction::from(fields: ['mobile'], visibleSuffixLength: 2);
$phones->redact(payload: ['mobile' => '+5511999887766']); # ['mobile' => '************66']
```

Raises `NegativeVisibleLength` when the length is negative.

### DocumentRedaction

Masks the number of a document and leaves its end visible. It implements [Redaction](#redaction).

#### DocumentRedaction::default

Covers the field `document`, and shows the last 2 characters.

```php
DocumentRedaction::default()->redact(payload: ['document' => '12345678900']); # ['document' => '*********00']
```

#### DocumentRedaction::from

Covers the fields you name. `visibleSuffixLength` is the number of characters to show, 2 when omitted.

```php
$documents = DocumentRedaction::from(fields: ['cpf', 'cnpj'], visibleSuffixLength: 3);
$documents->redact(payload: ['cpf' => '12345678900']); # ['cpf' => '********900']
```

Raises `NegativeVisibleLength` when the length is negative.

### BirthDateRedaction

Masks a date of birth and leaves the year and the separators visible. It implements [Redaction](#redaction).

#### BirthDateRedaction::default

Covers the fields `birth*date` and `date_of_birth`, and shows the first 4 characters, which are the year in
`1990-07-21`.

```php
BirthDateRedaction::default()->redact(payload: ['birthDate' => '1990-07-21']); # ['birthDate' => '1990-**-**']
```

#### BirthDateRedaction::from

Covers the fields you name. `visiblePrefixLength` is the number of characters to show, 4 when omitted. For dates that do
not start with the year, pass zero.

```php
$dates = BirthDateRedaction::from(fields: ['born'], visiblePrefixLength: 0);
$dates->redact(payload: ['born' => '21/07/1990']); # ['born' => '**/**/****']
```

Raises `NegativeVisibleLength` when the length is negative.

### PostalCodeRedaction

Masks a postal code and leaves its start and the separators visible. It implements [Redaction](#redaction).

#### PostalCodeRedaction::default

Covers the fields `post*code` and `zip*code`, and shows the first 3 characters. A field named only `zip` is not covered.

```php
PostalCodeRedaction::default()->redact(payload: ['zip_code' => '01310-100']); # ['zip_code' => '013**-***']
```

#### PostalCodeRedaction::from

Covers the fields you name. `visiblePrefixLength` is the number of characters to show, 3 when omitted.

```php
$codes = PostalCodeRedaction::from(fields: ['zip'], visiblePrefixLength: 2);
$codes->redact(payload: ['zip' => '01310-100']); # ['zip' => '01***-***']
```

Raises `NegativeVisibleLength` when the length is negative.

### QueryStringRedaction

Removes what follows a `?`, and the user and password of a URL, from every text. The host and the path stay. It
implements [Redaction](#redaction).

#### QueryStringRedaction::default

Creates the redaction, which has no options.

```php
$urls = QueryStringRedaction::default();
$urls->redact(payload: ['uri' => '/clients?document=123']);   # ['uri' => '/clients?']
$urls->redact(payload: ['queue' => 'amqp://bob:pw@mq/jobs']); # ['queue' => 'amqp://mq/jobs']
```

### QueryParametersRedaction

Masks the values inside the `query_parameters` field, where
[tiny-blocks/http-logging](https://github.com/tiny-blocks/http-logging) puts the query of a request. It implements
[Redaction](#redaction).

For parameters under another field, combine [under](#genericredactionunder) and [keeping](#genericredactionkeeping).

#### QueryParametersRedaction::default

Masks all the parameters.

```php
$query = QueryParametersRedaction::default()->redact(payload: ['query_parameters' => ['sort' => 'name']]);
$query['query_parameters']; # ['sort' => '********']
```

#### QueryParametersRedaction::keeping

Masks all the parameters except the ones you name.

```php
$parameters = QueryParametersRedaction::keeping(fields: ['sort', 'page*']);
$query = $parameters->redact(payload: ['query_parameters' => ['sort' => 'name', 'document' => '123']]);
$query['query_parameters']; # ['sort' => 'name', 'document' => '********']
```

### FilterExpressionRedaction

Masks the value of each comparison of an RSQL or FIQL filter, in every text, with its lists and quoted values. The field
and the operator stay. It implements [Redaction](#redaction).

The operators `<`, `<=`, `>`, and `>=` are covered only when the text starts with a comparison, because they also appear
in markup and in stack traces.

#### FilterExpressionRedaction::default

Creates the redaction, which has no options.

```php
$filter = FilterExpressionRedaction::default()->redact(payload: ['q' => 'status==active;document=in=(123,456)']);
$filter['q']; # status==********;document=in=********
```

### GenericRedaction

Protects data that no other redaction knows. It implements [Redaction](#redaction).

#### GenericRedaction::masking

Hides the fields you name. [Mask](#mask) decides what the hidden part looks like, and [Visibility](#visibility) which
part stays visible. Without a `visibility`, the whole value is hidden.

```php
$visibility = Visibility::edges(prefixLength: 4, suffixLength: 2);
$cards = GenericRedaction::masking(mask: Mask::proportional(), fields: ['card'], visibility: $visibility);
$cards->redact(payload: ['card' => '4111111111111111']); # ['card' => '4111**********11']
```

#### GenericRedaction::keeping

Masks every field except the ones you name, so a field added later is hidden until it is allowed. A list under an
allowed field stays readable too. The mask is `Mask::fixed()` when omitted.

```php
$address = GenericRedaction::keeping(fields: ['city'], mask: Mask::fixed(length: 3));
$address->redact(payload: ['city' => 'London', 'street' => 'Baker Street']); # ['city' => 'London', 'street' => '***']
```

#### GenericRedaction::removing

Takes the fields out of the entry. Use it when the masked value would tell nothing, such as a stack trace.

```php
GenericRedaction::removing(fields: ['trace'])->redact(payload: ['id' => 7, 'trace' => '#0 /a.php(4)']); # ['id' => 7]
```

#### GenericRedaction::replacing

Replaces every match of a regular expression in any text, whatever the field. Use it for sensitive data in the middle of
a text, such as the message of an exception. Numbers are not reached.

```php
$documents = GenericRedaction::replacing(pattern: '/\d{11}/', replacement: '[REDACTED]');
$error = $documents->redact(payload: ['reason' => 'Document 12345678901 is invalid.']);
$error['reason']; # Document [REDACTED] is invalid.
```

The replacement can use the groups of the pattern, such as `$1`.

Raises `MalformedRedactionPattern` when the pattern is not a valid regular expression.

#### GenericRedaction::under

Applies another redaction only inside a parent field, at any depth. Use it when the same name is sensitive in one place
and useful in another.

```php
$values = GenericRedaction::under(parent: 'document', redaction: DocumentRedaction::from(fields: ['value']));
$values->redact(payload: ['document' => ['value' => '12345678901']]); # ['document' => ['value' => '*********01']]
$values->redact(payload: ['metadata' => ['value' => 'retry']]);       # ['metadata' => ['value' => 'retry']]
```

### Mask

What the hidden part of a value looks like, for [GenericRedaction](#genericredaction).

#### Mask::fixed

Writes the same number of `*` for any value, so the length is not revealed. The number is 8 when omitted.

```php
Mask::fixed()->applyTo(hidden: 'Ada Lovelace'); # ********
```

Raises `NegativeMaskLength` when the length is negative.

#### Mask::proportional

Writes one `*` for each character.

```php
Mask::proportional()->applyTo(hidden: 'Ada Lovelace'); # ************
```

#### Mask::preservingSeparators

Writes one `*` for each letter and digit. Spaces and punctuation stay.

```php
Mask::preservingSeparators()->applyTo(hidden: 'Ada Lovelace'); # *** ********
```

#### Mask::applyTo

Returns the mask of a text.

```php
Mask::fixed(length: 3)->applyTo(hidden: '4111111111111111');        # ***
Mask::preservingSeparators()->applyTo(hidden: '+55 11 99988-7766'); # +** ** *****-****
```

### Visibility

Which part of a value stays visible, for [GenericRedaction::masking](#genericredactionmasking).

#### Visibility::none

Shows nothing.

```php
Visibility::none()->applyTo(mask: Mask::proportional(), value: 'Ada Lovelace'); # ************
```

#### Visibility::edges

Shows the start, the end, or both. Each length is zero when omitted.

```php
$edges = Visibility::edges(prefixLength: 2, suffixLength: 4);
$edges->applyTo(mask: Mask::proportional(), value: 'Ada Lovelace'); # Ad******lace
```

Raises `NegativeVisibleLength` when a length is negative.

#### Visibility::words

Shows the start, the end, or both, on each word. Each length is zero when omitted.

```php
$words = Visibility::words(prefixLength: 2);
$words->applyTo(mask: Mask::proportional(), value: 'Ada Lovelace'); # Ad* Lo******
```

Raises `NegativeVisibleLength` when a length is negative.

#### Visibility::localPart

Shows the start of an email, and its domain. A value without an `@` is hidden whole.

```php
$localPart = Visibility::localPart(prefixLength: 2);
$localPart->applyTo(mask: Mask::proportional(), value: 'ada@example.com'); # ad*@example.com
```

Raises `NegativeVisibleLength` when the length is negative.

#### Visibility::applyTo

Returns a value with its hidden part replaced by a [Mask](#mask).

```php
Visibility::edges(suffixLength: 4)->applyTo(mask: Mask::fixed(), value: '4111111111111111'); # ********1111
```

### InMemoryLogger

Keeps the entries in memory instead of writing them, for tests. The context stays as it was logged, without redaction,
so a test checks the original values. It implements [Logger](#logger-1), and the loggers created with
[withCorrelation](#loggerwithcorrelation) share the same entries.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\InMemoryLogger;

$logger = InMemoryLogger::create();
$logger->info(message: 'user.created', context: ['document' => '12345678900']);

$entry = $logger->entries()->first();

$entry->key;         # user.created
$entry->level;       # LogLevel::INFO
$entry->payload;     # ['document' => '12345678900']
$entry->correlation; # null
```

#### InMemoryLogger::create

Creates a logger without entries and without a correlation.

```php
$logger = InMemoryLogger::create();
$logger->error(message: 'payment.refused', context: ['orderId' => 42]);
$logger->entries()->first()->payload; # ['orderId' => 42]
```

#### InMemoryLogger::entries

Returns the [LogEntries](#logentries) written so far, in the order they were logged.

```php
InMemoryLogger::create()->entries()->count(); # 0
```

### LogEntries

A [collection](https://github.com/tiny-blocks/collection) of [LogEntry](#logentry), with all the methods of
`Collection`.

### LogEntry

One entry of an [InMemoryLogger](#inmemorylogger). Its properties are `key`, the message, `level`, a
[LogLevel](#loglevel), `payload`, the context, and `correlation`, the [Correlation](#correlation) of the logger or
`null`.

#### LogEntry::of

Creates an entry, to compare with one that was logged.

```php
$entry = LogEntry::of(key: 'stock.low', level: LogLevel::WARNING, payload: [], correlation: null);
$entry->level; # LogLevel::WARNING
```

## FAQ

### 01. Why did a sensitive value reach the log with a redaction configured?

The usual reasons are: the value was in the message, the name of the field is not covered, the covered field holds an
array with text keys, the value was inside a longer text, the value was not longer than its visible part, or it was a
key and not a value. See the rules of [Redaction](#redaction), and use
[GenericRedaction::replacing](#genericredactionreplacing) for text. No redaction reaches a key, so log a list of entries
and not an array by document or by email.

### 02. Should a field be masked, removed, or allowed?

| Choose                                | When                                                                                       |
|---------------------------------------|--------------------------------------------------------------------------------------------|
| A mask                                | Its presence or its visible part helps the reader, such as the last digits of a document.  |
| [removing](#genericredactionremoving) | The masked value would only take space, such as a stack trace.                             |
| [keeping](#genericredactionkeeping)   | You do not control which fields arrive, such as the body of a request. Name the safe ones. |

### 03. Does a masked value reveal its length?

Yes, except in [SecretRedaction](#secretredaction) and in the redactions with [Mask::fixed](#maskfixed). When the length
is sensitive, use [GenericRedaction::masking](#genericredactionmasking) with `Mask::fixed()`.

### 04. Why is a metric not written inside an entry?

CloudWatch reads a metric only from a JSON line in the shape of its format, and an entry has a shape of its own. The
component and the correlation id on both lines tell which entries surround a metric.

## License

**Logger** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
