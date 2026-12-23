<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Tests\Unit\Service;

use Internezzo\HessMaster\Service\SitePackageCloner;
use Neos\Flow\Tests\UnitTestCase;
use org\bovigo\vfs\vfsStream;

class SitePackageClonerTest extends UnitTestCase
{
    private SitePackageCloner $cloner;

    protected function setUp(): void
    {
        vfsStream::setup('packages', null, [
            'Internezzo.HessNutzfahrzeuge' => [
                'composer.json' => '{"name": "internezzo/hessnutzfahrzeuge", "package-key": "Internezzo.HessNutzfahrzeuge"}',
                'NodeTypes' => ['Page.yaml' => "'Internezzo.HessNutzfahrzeuge:Document.Page':"],
                'Resources' => [
                    'Private' => ['Content' => ['Sites.xml' => '<root/>']],
                    'Public' => ['logo.png' => "\x89PNG\0HessNutzfahrzeuge"],
                ],
            ],
        ]);
        $this->cloner = new SitePackageCloner();
        $this->inject($this->cloner, 'templatePackageKey', 'Internezzo.HessNutzfahrzeuge');
        $this->inject($this->cloner, 'packagesPath', 'vfs://packages');
    }

    /**
     * @test
     */
    public function clonedPackageUsesItsOwnPackageKeyEverywhere(): void
    {
        $path = $this->cloner->clone('Internezzo.HessBeispiel');

        self::assertSame('vfs://packages/Internezzo.HessBeispiel', $path);
        self::assertSame('{"name": "internezzo/hessbeispiel", "package-key": "Internezzo.HessBeispiel"}', file_get_contents($path . '/composer.json'));
        self::assertSame("'Internezzo.HessBeispiel:Document.Page':", file_get_contents($path . '/NodeTypes/Page.yaml'));
    }

    /**
     * @test
     */
    public function binaryFilesAreCopiedUnchanged(): void
    {
        $path = $this->cloner->clone('Internezzo.HessBeispiel');

        self::assertSame("\x89PNG\0HessNutzfahrzeuge", file_get_contents($path . '/Resources/Public/logo.png'));
    }

    /**
     * @test
     */
    public function contentOfTheTemplateIsNotCopied(): void
    {
        $path = $this->cloner->clone('Internezzo.HessBeispiel');

        self::assertFileDoesNotExist($path . '/Resources/Private/Content/Sites.xml');
    }

    /**
     * @return array<string, array{string}>
     */
    public function rejectedPackageKeys(): array
    {
        return [
            'other vendor' => ['Acme.HessBeispiel'],
            'lower case' => ['Internezzo.beispiel'],
            'path traversal' => ['Internezzo.Hess/../../Beispiel'],
            'existing package' => ['Internezzo.HessNutzfahrzeuge'],
        ];
    }

    /**
     * @test
     * @dataProvider rejectedPackageKeys
     */
    public function invalidOrExistingPackageKeysAreRejected(string $packageKey): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->cloner->clone($packageKey);
    }
}
