<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Tests\Functional;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Neos\Domain\Repository\DomainRepository;

class SiteProvisionerTest extends AbstractMultiSiteTestCase
{
    /**
     * @test
     */
    public function masterSiteContainsAFolderForEveryEntityTypeInEveryLanguage(): void
    {
        foreach (['de', 'fr', 'it'] as $language) {
            self::assertSame(['products', 'services', 'locations', 'companies', 'persons'], $this->pageNames(self::MASTER, $language));
        }
    }

    /**
     * @test
     */
    public function everySiteHasOverviewPagesInEveryLanguage(): void
    {
        foreach ([self::NUTZFAHRZEUGE, self::BUS] as $site) {
            foreach (['de', 'fr', 'it'] as $language) {
                self::assertSame(['products', 'services', 'locations', 'persons'], $this->pageNames($site, $language));
            }
        }
    }

    /**
     * @test
     */
    public function siteIsConnectedToItsDomain(): void
    {
        self::assertSame(self::BUS, $this->objectManager->get(DomainRepository::class)->findOneByHostname('hessbus.test')->getSite()->getNodeName());
    }

    /**
     * @test
     */
    public function languagesOfAPageAreVariantsOfTheSameNode(): void
    {
        self::assertSame(
            $this->siteNode(self::BUS)->getNode('products')->getIdentifier(),
            $this->siteNode(self::BUS, 'fr')->getNode('products')->getIdentifier()
        );
    }

    /**
     * @test
     */
    public function provisioningACompleteSiteAgainChangesNothing(): void
    {
        self::assertSame([], $this->provision('Internezzo.HessBus', 'Hess Bus', 'hessbus.test'));
    }

    /**
     * @test
     */
    public function missingPagesAreAddedToAnExistingSite(): void
    {
        $this->siteNode(self::BUS, 'it')->getNode('products')->remove();
        $this->startNewRequest();

        self::assertSame(['Page "Produkte" (it)'], $this->provision('Internezzo.HessBus', 'Hess Bus', 'hessbus.test'));
    }

    /**
     * @return array<string, array{string, string, array<int, string>}>
     */
    public function invalidArguments(): array
    {
        return [
            'domain of another site' => ['Internezzo.HessBus', 'hessmaster.test', ['de']],
            'unknown language' => ['Internezzo.HessBus', 'hessbus.test', ['xx']],
            'no language' => ['Internezzo.HessBus', 'hessbus.test', []],
            'unknown package' => ['Internezzo.DoesNotExist', 'other.test', ['de']],
        ];
    }

    /**
     * @test
     * @dataProvider invalidArguments
     * @param array<int, string> $languages
     */
    public function invalidArgumentsAreRejected(string $packageKey, string $hostname, array $languages): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->provision($packageKey, 'Name', $hostname, $languages);
    }

    /**
     * @return array<int, string>
     */
    private function pageNames(string $site, string $language): array
    {
        return array_map(static fn(NodeInterface $node) => $node->getName(), $this->siteNode($site, $language)->getChildNodes('Neos.Neos:Document'));
    }
}
