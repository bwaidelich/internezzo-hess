<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Tests\Functional;

/**
 * Release of products and services per site
 */
class SiteReleaseTest extends AbstractMultiSiteTestCase
{
    /**
     * @test
     */
    public function entitiesAppearOnlyOnTheSitesTheyAreReleasedForInTheOrderOfTheMasterSite(): void
    {
        $this->createEntity('Product', 'Zisternen', ['sites' => [self::BUS, self::NUTZFAHRZEUGE]]);
        $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $this->createEntity('Product', 'Entwurf');
        $this->createEntity('Service', 'Reparatur', ['sites' => [self::BUS]]);
        $this->publishAll();

        self::assertSame(['Zisternen', 'Kuehlfahrzeuge'], $this->releasedTitles('Product', self::BUS));
        self::assertSame(['Zisternen'], $this->releasedTitles('Product', self::NUTZFAHRZEUGE));
        self::assertSame(['Reparatur'], $this->releasedTitles('Service', self::BUS));
        self::assertSame([], $this->releasedTitles('Service', self::NUTZFAHRZEUGE));
    }

    /**
     * @test
     */
    public function unpublishedEntitiesDontAppear(): void
    {
        $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $this->startNewRequest();

        self::assertSame([], $this->releasedTitles('Product', self::BUS));
    }

    /**
     * @test
     */
    public function hiddenEntitiesDontAppear(): void
    {
        $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS], '_hidden' => true]);
        $this->publishAll();

        self::assertSame([], $this->releasedTitles('Product', self::BUS));
    }

    /**
     * @test
     */
    public function thereIsNoLanguageFallback(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $this->translate($product, 'fr', 'Vehicules frigorifiques');
        $this->publishAll();

        self::assertSame(['Vehicules frigorifiques'], $this->releasedTitles('Product', self::BUS, 'fr'));
        self::assertSame([], $this->releasedTitles('Product', self::BUS, 'it'));
    }

    /**
     * @test
     */
    public function releaseAppliesToAllLanguages(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $this->translate($product, 'fr', 'Vehicules frigorifiques');
        $this->publishAll();

        $this->editAndPublish($product, ['sites' => [self::NUTZFAHRZEUGE]], 'fr');

        self::assertSame([], $this->releasedTitles('Product', self::BUS));
        self::assertSame(['Kuehlfahrzeuge'], $this->releasedTitles('Product', self::NUTZFAHRZEUGE));
    }

    /**
     * @test
     */
    public function publishingAnOlderDraftOfAnotherLanguageDoesNotRevertTheRelease(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $this->translate($product, 'fr', 'Vehicules frigorifiques');
        $this->publishAll();
        $this->draft($product, 'fr')->setProperty('title', 'Frigos');
        $this->startNewRequest();
        $this->draft($product)->setProperty('sites', [self::NUTZFAHRZEUGE]);
        $this->startNewRequest();
        $this->objectManager->get(\Neos\Neos\Service\PublishingService::class)->publishNode($this->draft($product));

        $this->publishAll();

        self::assertSame([], $this->releasedTitles('Product', self::BUS, 'fr'));
        self::assertSame(['Frigos'], $this->releasedTitles('Product', self::NUTZFAHRZEUGE, 'fr'));
    }
}
