<?php

namespace Kematjaya\WilayahBundle\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Kematjaya\WilayahBundle\Console\DataConsole;
use Kematjaya\WilayahBundle\Console\WilayahConsole;
use Kematjaya\WilayahBundle\SourceReader\DistrictSourceReaderInterface;
use Kematjaya\WilayahBundle\SourceReader\ProvinceSourceReaderInterface;
use Kematjaya\WilayahBundle\SourceReader\RegionSourceReaderInterface;
use Kematjaya\WilayahBundle\SourceReader\VillageSourceReaderInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class ConsoleTest extends TestCase
{
    public function testDataConsoleInsertsAllLevels(): void
    {
        [$command, $connection] = $this->dataCommand(true);
        $tester = new CommandTester($command);

        self::assertSame(Command::SUCCESS, $tester->execute(['--data' => ['provinsi', 'kabupaten', 'kecamatan', 'desa']]));
        self::assertCount(4, $connection->inserts);
        self::assertStringContainsString('success', $tester->getDisplay());
    }

    public function testDataConsoleUpdatesAllLevels(): void
    {
        [$command, $connection] = $this->dataCommand(false);
        $tester = new CommandTester($command);

        self::assertSame(Command::SUCCESS, $tester->execute(['--data' => ['provinsi', 'kabupaten', 'kecamatan', 'desa']]));
        self::assertCount(4, $connection->updates);
    }

    public function testDataConsoleRejectsUnknownData(): void
    {
        [$command] = $this->dataCommand(true);
        $tester = new CommandTester($command);

        self::assertSame(Command::FAILURE, $tester->execute(['--data' => ['unknown']]));
        self::assertStringContainsString("data 'unknown' not available", $tester->getDisplay());
    }

    public function testDownloadConsoleReportsHttpFailure(): void
    {
        $client = $this->createStub(HttpClientInterface::class);
        $response = $this->createStub(ResponseInterface::class);
        $response->method('toArray')->willThrowException(new \RuntimeException('offline'));
        $client->method('request')->willReturn($response);

        $tester = new CommandTester(new WilayahConsole($client));
        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('offline', $tester->getDisplay());
    }

    public function testDownloadConsoleWritesHierarchicalResponses(): void
    {
        $responses = [
            ['provinsi' => [['id' => '1']]],
            ['kota_kabupaten' => [['id' => '2']]],
            ['kecamatan' => [['id' => '3']]],
            ['kelurahan' => [['id' => '4']]],
        ];
        $client = $this->createStub(HttpClientInterface::class);
        $client->method('request')->willReturnCallback(function () use (&$responses): ResponseInterface {
            $response = $this->createStub(ResponseInterface::class);
            $response->method('toArray')->willReturn(array_shift($responses));

            return $response;
        });
        $base = dirname(__DIR__) . '/resources/wilayah';
        $this->remove($base);

        $tester = new CommandTester(new WilayahConsole($client));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame([['id' => '1']], json_decode(file_get_contents($base . '/provinsi.json'), true));
        self::assertSame([['id' => '4']], json_decode(file_get_contents($base . '/kelurahan/3.json'), true));
        $this->remove($base);
    }

    private function dataCommand(bool $insert): array
    {
        $connection = new RecordingConnection();
        $query = $this->createStub(Query::class);
        if ($insert) {
            $query->method('getSingleResult')->willThrowException(new NoResultException());
        } else {
            $query->method('getSingleResult')->willReturn(['id' => 'existing']);
        }
        $queryBuilder = $this->createStub(QueryBuilder::class);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('andWhere')->willReturnSelf();
        $queryBuilder->method('leftJoin')->willReturnSelf();
        $queryBuilder->method('setParameter')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('createQueryBuilder')->willReturn($queryBuilder);
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $manager->method('getRepository')->willReturn($repository);
        $bag = $this->createStub(ParameterBagInterface::class);
        $bag->method('get')->willReturn(['auto-flush' => true, 'filter' => ['provinsi' => [], 'kabupaten' => [], 'kecamatan' => [], 'desa' => []]]);
        $province = $this->createStub(ProvinceSourceReaderInterface::class);
        $province->method('findAll')->willReturn([['id' => 'p', 'nama' => 'province']]);
        $region = $this->createStub(RegionSourceReaderInterface::class);
        $region->method('filterByProvinceId')->willReturn([['id' => 'r', 'nama' => 'region']]);
        $district = $this->createStub(DistrictSourceReaderInterface::class);
        $district->method('filterByRegionId')->willReturn([['id' => 'd', 'nama' => 'district']]);
        $village = $this->createStub(VillageSourceReaderInterface::class);
        $village->method('filterByDistrictId')->willReturn([['id' => 'v', 'nama' => 'village']]);

        return [new DataConsole($bag, $manager, $village, $district, $region, $province), $connection];
    }

    private function remove(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($path);
    }
}

final class RecordingConnection extends Connection
{
    public array $inserts = [];
    public array $updates = [];

    public function __construct() {}
    public function insert(string $table, array $data, array $types = []): string|int { $this->inserts[] = [$table, $data]; return 1; }
    public function update(string $table, array $data, array $criteria = [], array $types = []): string|int { $this->updates[] = [$table, $data, $criteria]; return 1; }
}
