<?php
declare(strict_types=1);

namespace Loki\AdminSales\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use InvalidArgumentException;
use Loki\AdminSales\Test\Fixture\FixtureSafety;
use PHPUnit\Framework\TestCase;

class FixtureSafetyTest extends TestCase
{
    use TestTrait;

    public function testSharedRootsAreRejectedEvenWithOptIn(): void
    {
        $this->forAll(Generators::elements(
            '/data/html/m2-loki-hyva',
            '/data/html/m2-loki-hyva/src',
            '/tmp/magento/../magento',
            '/tmp/magento-copy',
            '',
            '/'
        ))->then(function (string $root): void {
            try {
                FixtureSafety::assertDisposable($root, '1');
                $this->fail('A non-disposable root was accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        });
    }

    public function testMissingOrAmbiguousOptInAlwaysFails(): void
    {
        $this->forAll(Generators::elements('', '0', 'true', 'yes', '01', '1 ', ' 1'))->then(
            function (string $optIn): void {
                try {
                    FixtureSafety::assertDisposable('/tmp/magento', $optIn);
                    $this->fail('An ambiguous opt-in was accepted.');
                } catch (InvalidArgumentException $exception) {
                    $this->assertNotSame('', $exception->getMessage());
                }
            }
        );
    }

    public function testIdentifiersCannotOverlapBetweenRuns(): void
    {
        $this->forAll(Generators::choose(0, 999999), Generators::choose(0, 7))->then(
            function (int $number, int $index): void {
                $first = FixtureSafety::identity('a' . $number, $index);
                $second = FixtureSafety::identity('b' . $number, $index);
                $this->assertNotSame($first['increment_id'], $second['increment_id']);
                $this->assertNotSame($first['email'], $second['email']);
                $this->assertLessThanOrEqual(32, strlen($first['increment_id']));
            }
        );
    }

    public function testUnsafeTokenCharactersAreRejected(): void
    {
        $this->forAll(
            Generators::choose(0, 999999),
            Generators::elements('/', '.', ' ', "\n", "'", '%', '_', '-', 'A', "\0")
        )->then(function (int $number, string $character): void {
            try {
                FixtureSafety::identity('run' . $character . $number, 0);
                $this->fail('Unsafe token was accepted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        });
    }

    public function testExplicitDisposableRootIsAccepted(): void
    {
        FixtureSafety::assertDisposable('/tmp/magento', '1');
        $this->assertSame('LAS-preview-0', FixtureSafety::identity('preview', 0)['increment_id']);
    }

    public function testDifferentDatabaseIdentitiesAlwaysFail(): void
    {
        $this->forAll(Generators::choose(0, 999999), Generators::elements('host', 'database'))->then(
            function (int $number, string $mismatch): void {
                $hostname = 'mysql-' . $number;
                $database = 'fixture-' . $number;
                try {
                    FixtureSafety::assertDatabaseIdentity(
                        $hostname,
                        $database,
                        $mismatch === 'host' ? 'other-' . $hostname : $hostname,
                        $mismatch === 'database' ? 'other-' . $database : $database
                    );
                    $this->fail('A different database identity was accepted.');
                } catch (InvalidArgumentException $exception) {
                    $this->assertStringContainsString('database identity', $exception->getMessage());
                }
            }
        );
    }

    public function testMissingDatabaseAttestationAlwaysFails(): void
    {
        $this->forAll(Generators::elements(['', 'magento2'], ['mysql', ''], ['', '']))->then(
            function (array $expected): void {
                try {
                    FixtureSafety::assertDatabaseIdentity('mysql', 'magento2', $expected[0], $expected[1]);
                    $this->fail('Missing database attestation was accepted.');
                } catch (InvalidArgumentException $exception) {
                    $this->assertStringContainsString('database identity', $exception->getMessage());
                }
            }
        );
    }

    public function testMatchingDatabaseAttestationIsAccepted(): void
    {
        $this->forAll(Generators::choose(0, 999999))->then(function (int $number): void {
            $hostname = 'mysql-' . $number;
            $database = 'fixture-' . $number;
            FixtureSafety::assertDatabaseIdentity($hostname, $database, $hostname, $database);
            $this->addToAssertionCount(1);
        });
    }
}
