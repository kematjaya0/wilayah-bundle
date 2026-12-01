<?php

namespace Kematjaya\WilayahBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ObjectManager;
use Kematjaya\WilayahBundle\Fixtures\DesaFixtures;
use Kematjaya\WilayahBundle\Fixtures\KelurahanFixtures;
use Kematjaya\WilayahBundle\Fixtures\WilayahFixtures;
use Kematjaya\WilayahBundle\Repository\KecamatanRepository;
use Kematjaya\WilayahBundle\SourceReader\DistrictSourceReaderInterface;
use Kematjaya\WilayahBundle\SourceReader\KelurahanSourceReaderInterface;
use Kematjaya\WilayahBundle\SourceReader\ProvinceSourceReaderInterface;
use Kematjaya\WilayahBundle\SourceReader\RegionSourceReaderInterface;
use Kematjaya\WilayahBundle\SourceReader\VillageSourceReaderInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

class FixturesTest extends TestCase
{
    public function testWilayahFixtureLoadsProvinceRegionAndDistrict(): void
    {
        $connection = new RecordingConnection();
        $fixture = new WilayahFixtures($this->bag(), $this->manager($connection), $this->reader(DistrictSourceReaderInterface::class, 'filterByRegionId', [['id' => 'd', 'nama' => 'district']]), $this->reader(RegionSourceReaderInterface::class, 'filterByProvinceId', [['id' => 'r', 'nama' => 'region']]), $this->reader(ProvinceSourceReaderInterface::class, 'findAll', [['id' => 'p', 'nama' => 'province']]));

        $fixture->load($this->createStub(ObjectManager::class));

        self::assertSame(['wilayah'], $fixture::getGroups());
        self::assertSame(['provinsi', 'kabupaten', 'kecamatan'], array_column($connection->inserts, 0));
    }

    public function testKelurahanFixtureHonorsSettingAndLoadsMatches(): void
    {
        $connection = new RecordingConnection();
        $repository = $this->repository([['id' => 'd', 'code' => '12']]);
        $fixture = new KelurahanFixtures($this->bag(true), $this->manager($connection), $repository, $this->reader(KelurahanSourceReaderInterface::class, 'read', [['kode' => '1201', 'nama' => 'ward']]));

        $fixture->load($this->createStub(ObjectManager::class));

        self::assertSame(['wilayah'], $fixture::getGroups());
        self::assertSame([WilayahFixtures::class], $fixture->getDependencies());
        self::assertSame('kelurahan', $connection->inserts[0][0]);
        self::assertSame('WARD', $connection->inserts[0][1]['name']);

        $disabled = new KelurahanFixtures($this->bag(false), $this->manager(new RecordingConnection()), $repository, $this->reader(KelurahanSourceReaderInterface::class, 'read', []));
        $disabled->load($this->createStub(ObjectManager::class));
    }

    public function testDesaFixtureLoadsAndSkipsUnreadableDistrict(): void
    {
        $connection = new RecordingConnection();
        $reader = $this->createStub(VillageSourceReaderInterface::class);
        $reader->method('filterByDistrictId')->willReturnCallback(function (string $id): array {
            if ($id === 'bad') {
                throw new \RuntimeException('missing');
            }

            return [['id' => 'v', 'nama' => 'village']];
        });
        $fixture = new DesaFixtures($this->bag(), $this->manager($connection), $this->repository([['id' => 'd', 'code' => 'good'], ['id' => 'bad', 'code' => 'bad']]), $reader);

        $fixture->load($this->createStub(ObjectManager::class));

        self::assertSame(['wilayah'], $fixture::getGroups());
        self::assertSame([WilayahFixtures::class], $fixture->getDependencies());
        self::assertSame('desa', $connection->inserts[0][0]);
    }

    private function bag(bool $includeKelurahan = true): ParameterBagInterface
    {
        $bag = $this->createStub(ParameterBagInterface::class);
        $bag->method('get')->willReturn(['include_kelurahan' => $includeKelurahan, 'filter' => ['provinsi' => [], 'kabupaten' => [], 'kecamatan' => [], 'desa' => []]]);

        return $bag;
    }

    private function manager(RecordingConnection $connection): EntityManagerInterface
    {
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);

        return $manager;
    }

    private function reader(string $type, string $method, array $result): object
    {
        $reader = $this->createStub($type);
        $reader->method($method)->willReturn($result);

        return $reader;
    }

    private function repository(array $result): KecamatanRepository
    {
        $query = $this->createStub(Query::class);
        $query->method('getResult')->willReturn($result);
        $builder = $this->createStub(QueryBuilder::class);
        $builder->method('select')->willReturnSelf();
        $builder->method('getQuery')->willReturn($query);
        $repository = $this->createStub(KecamatanRepository::class);
        $repository->method('createQueryBuilder')->willReturn($builder);

        return $repository;
    }
}
