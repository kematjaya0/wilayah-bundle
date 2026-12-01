<?php

namespace Kematjaya\WilayahBundle\Tests;

use Kematjaya\WilayahBundle\Entity\Desa;
use Kematjaya\WilayahBundle\Entity\Kabupaten;
use Kematjaya\WilayahBundle\Entity\Kecamatan;
use Kematjaya\WilayahBundle\Entity\Kelurahan;
use Kematjaya\WilayahBundle\Entity\Provinsi;
use PHPUnit\Framework\TestCase;

class EntityTest extends TestCase
{
    public function testEntitiesExposeValuesAndRelations(): void
    {
        $province = (new Provinsi())->setCode('01')->setName('Aceh');
        $region = (new Kabupaten())->setCode('01.01')->setName('Banda Aceh');
        $district = (new Kecamatan())->setCode('01.01.01')->setName('Kuta')->setKabupaten($region);
        $ward = (new Kelurahan())->setCode('01.01.01.01')->setName('Ward')->setKecamatan($district);
        $village = (new Desa())->setCode('01.01.01.02')->setName('Village')->setKecamatan($district)->setKelurahan($ward);

        $province->addKabupaten($region);
        $region->addKecamatan($district);

        self::assertSame('Aceh', (string) $province);
        self::assertSame('Banda Aceh', (string) $region);
        self::assertSame('Kuta', (string) $district);
        self::assertSame('Ward', (string) $ward);
        self::assertSame('Village', (string) $village);
        self::assertSame($province, $region->getProvinsi());
        self::assertSame($region, $district->getKabupaten());
        self::assertSame($district, $ward->getKecamatan());
        self::assertSame($ward, $village->getKelurahan());
        self::assertCount(1, $province->getKabupatens());
        self::assertCount(1, $region->getKecamatans());

        $province->removeKabupaten($region);
        $region->removeKecamatan($district);
        self::assertNull($region->getProvinsi());
        self::assertNull($district->getKabupaten());
        self::assertNull($village->getId());
    }
}
