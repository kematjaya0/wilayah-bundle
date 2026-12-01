<?php

namespace Kematjaya\WilayahBundle\Tests;

use Kematjaya\WilayahBundle\SourceReader\DistrictSourceReader;
use Kematjaya\WilayahBundle\SourceReader\KelurahanSourceReader;
use Kematjaya\WilayahBundle\SourceReader\ProvinceSourceReader;
use Kematjaya\WilayahBundle\SourceReader\RegionSourceReader;
use Kematjaya\WilayahBundle\SourceReader\VillageSourceReader;
use PHPUnit\Framework\TestCase;

class SourceReaderTest extends TestCase
{
    public function testProvinceReaderReadsAndFiltersData(): void
    {
        $reader = new ProvinceSourceReader();
        $all = $reader->read();

        self::assertNotEmpty($all);
        self::assertSame($all, $reader->findAll());
        self::assertCount(1, $reader->findAll([$all[0]['id']]));
    }

    public function testRegionReadersReadAndFilterData(): void
    {
        $province = (new ProvinceSourceReader())->read()[0]['id'];
        $regions = (new RegionSourceReader())->filterByProvinceId($province);
        self::assertNotEmpty($regions);
        self::assertCount(1, (new RegionSourceReader())->filterByProvinceId($province, [$regions[0]['id']]));

        $districts = (new DistrictSourceReader())->filterByRegionId($regions[0]['id']);
        self::assertNotEmpty($districts);
        self::assertCount(1, (new DistrictSourceReader())->filterByRegionId($regions[0]['id'], [$districts[0]['id']]));

        $villages = (new VillageSourceReader())->filterByDistrictId($districts[0]['id']);
        self::assertNotEmpty($villages);
        self::assertCount(1, (new VillageSourceReader())->filterByDistrictId($districts[0]['id'], [$villages[0]['id']]));
    }

    public function testKelurahanReaderReadsData(): void
    {
        self::assertNotEmpty((new KelurahanSourceReader())->read());
    }
}
