<?php

/** Exercise release preparation in memory. */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__.'/../../../../scripts/prepare-release.php';

/**
 * Check descriptor edits and preserve the external Cloud dependency.
 *
 * @since 0.4.0
 */
final class ReleasePreparationTest extends TestCase
{
    /**
     * @return array{string, string, string, string, SimpleXMLElement}
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    private function Inputs(): array
    {
        $sRoot = dirname(__DIR__, 4);
        $sVersion = ProjectVersion($sRoot);
        $sManifest = file_get_contents($sRoot.'/extension.xml');
        if ($sManifest === false || ($oXml = simplexml_load_string($sManifest)) === false) {
            throw new RuntimeException('Cannot load extension descriptor.');
        }
        $sId = IONOS_MODULE;
        $sRegistration = file_get_contents("$sRoot/$sId/module.$sId.php");
        if ($sRegistration === false) {
            throw new RuntimeException("Cannot load $sId.");
        }
        [$sMajor, $sMinor, $sPatch] = explode('.', $sVersion);
        $sNext = "$sMajor.$sMinor.".((int) $sPatch + 1);
        return [$sManifest, $sRegistration, $sNext, $sVersion, $oXml];
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function ReleaseMetadataAndPins(): void
    {
        [$sManifest, $sRegistration, $sNext, $sVersion] = $this->Inputs();
        [$sNew, $sNewRegistration] = PrepareReleaseContents($sManifest, $sRegistration, $sNext, '2028-02-29');
        $oNew = simplexml_load_string($sNew);
        self::assertNotFalse($oNew);
        self::assertSame($sNext, ReleaseMetadataVersion($oNew, $sNewRegistration));
        self::assertSame('2028-02-29', (string) $oNew->release_date);
        $id = IONOS_MODULE;
        $restored = str_replace("$id/$sNext", "$id/$sVersion", $sNewRegistration, $count);
        self::assertSame($sRegistration, $restored);
        self::assertSame(1, $count);
        self::assertSame($sVersion, ReleaseBranchVersion("release/$sVersion"));
    }

    /** @return iterable<array{string}> */
    public static function InvalidBranches(): iterable
    {
        foreach (['', 'main', 'release/01.2.3', 'release/v1.2.3', 'release/1.2.3-rc1'] as $branch) {
            yield [$branch];
        }
    }

    /**
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    #[DataProvider('InvalidBranches')]
    public function RejectInvalidBranch(string $sBranch): void
    {
        $this->expectException(RuntimeException::class);
        ReleaseBranchVersion($sBranch);
    }

    /**
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function RejectInvalidDate(): void
    {
        [, $sRegistration, , , $oXml] = $this->Inputs();
        $oXml->release_date = '2027-02-29';
        $this->expectException(RuntimeException::class);
        ReleaseMetadataVersion($oXml, $sRegistration);
    }

    /**
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function RejectDuplicateId(): void
    {
        [, $sRegistration, , , $oXml] = $this->Inputs();
        $oXml->modules->module[0]->addChild('id', IONOS_MODULE);
        $this->expectException(RuntimeException::class);
        ReleaseMetadataVersion($oXml, $sRegistration);
    }

    /** @return iterable<array{bool}> */
    public static function InvalidRegistrations(): iterable
    {
        yield 'missing' => [true];
        yield 'stale' => [false];
    }

    /**
     * @throws \PHPUnit\Framework\AssertionFailedError If a required contract is violated.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[DataProvider('InvalidRegistrations')]
    #[Test]
    public function RejectInvalidRegistrations(bool $bMissing): void
    {
        [$sManifest, $sRegistration, $sNext] = $this->Inputs();
        [$sNew] = PrepareReleaseContents($sManifest, $sRegistration, $sNext, '2028-02-29');
        $this->expectException(RuntimeException::class);
        $oManifest = simplexml_load_string($sNew);
        if ($oManifest === false) {
            self::fail('Invalid fixture XML.');
        }
        ReleaseMetadataVersion($oManifest, $bMissing ? '' : $sRegistration);
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function PreserveUnrelatedXml(): void
    {
        [$sManifest, $sRegistration, $sNext] = $this->Inputs();
        [$sNew] = PrepareReleaseContents($sManifest, $sRegistration, $sNext, '2028-02-29');
        $sExample = '<description><![CDATA[<version>4.5.6</version><release_date>2024-01-01</release_date>'
            .'<module><id>demo</id><version>1.0.0</version></module>]]></description>'
            .'<!-- <version>1.0.0</version> --><extra><version>7.8.9</version></extra>';
        $sFixture = str_replace('</extension>', $sExample.'</extension>', $sManifest);
        [$sEdited] = PrepareReleaseContents($sFixture, $sRegistration, $sNext, '2028-02-29');
        self::assertNotSame($sManifest, $sFixture);
        self::assertSame(str_replace('</extension>', $sExample.'</extension>', $sNew), $sEdited);
    }

    /**
     * @throws \PHPUnit\Framework\ExpectationFailedException If the observed result differs from the fixture.
     * @throws \RuntimeException If a required project input is missing or invalid.
     */
    #[Test]
    public function PreserveCdata(): void
    {
        [$sManifest, $sRegistration, $sNext] = $this->Inputs();
        [$sNew, $sNewRegistration] = PrepareReleaseContents($sManifest, $sRegistration, $sNext, '2028-02-29');
        $fnWrap = static function (string $sXml): string {
            return preg_replace(
                '~<(version|release_date)>([0-9.-]+)</\1>~',
                '<$1><![CDATA[$2]]></$1>',
                $sXml
            ) ?? throw new RuntimeException('Invalid fixture.');
        };
        $fixture = $fnWrap($sManifest);
        [$sWrapped, $sWrappedRegistration] = PrepareReleaseContents($fixture, $sRegistration, $sNext, '2028-02-29');
        self::assertSame($fnWrap($sNew), $sWrapped);
        self::assertSame($sNewRegistration, $sWrappedRegistration);
        self::assertStringContainsString("<![CDATA[$sNext]]>", $sWrapped);
    }
}
