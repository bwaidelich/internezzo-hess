<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Tests\Functional;

/**
 * Locations appear on all sites that at least one of their products or services is released for
 */
class LocationTest extends AbstractMultiSiteTestCase
{
    /**
     * @test
     */
    public function locationCanNotBeReleasedForASiteDirectly(): void
    {
        $location = $this->createEntity('Location', 'Bellach');

        self::assertArrayNotHasKey('sites', $this->draft($location)->getNodeType()->getProperties());
    }

    /**
     * @test
     */
    public function pagesOfNewLocationsAreHidden(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $location = $this->createEntity('Location', 'Bellach', ['products' => [$product]]);
        $this->publishAll();
        self::assertSame([], $this->locationPageTitles(self::BUS));
        self::assertSame(['Bellach'], $this->locationPageTitles(self::BUS, 'de', true));

        $this->editAndPublish($location, ['_hidden' => false]);
        self::assertSame(['Bellach'], $this->locationPageTitles(self::BUS));

        $this->editAndPublish($location, ['_hidden' => true]);
        self::assertSame([], $this->locationPageTitles(self::BUS));
    }

    /**
     * @test
     */
    public function locationAppearsOnTheSitesOfItsProductsAndServices(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $service = $this->createEntity('Service', 'Reparatur', ['sites' => [self::NUTZFAHRZEUGE]]);
        $unreleased = $this->createEntity('Product', 'Zisternen');
        $this->createVisibleLocation('Beide', [$product, $unreleased], [$service]);
        $this->createVisibleLocation('Nur Produkt', [$product]);
        $this->createVisibleLocation('Nur Dienstleistung', [], [$service]);
        $this->createVisibleLocation('Nicht freigegeben', [$unreleased]);
        $this->createVisibleLocation('Ohne', []);
        $this->publishAll();

        self::assertSame(['Beide', 'Nur Produkt'], $this->locationPageTitles(self::BUS));
        self::assertSame(['Beide', 'Nur Dienstleistung'], $this->locationPageTitles(self::NUTZFAHRZEUGE));
        self::assertSame(['Beide', 'Nur Produkt'], $this->releasedTitles('Location', self::BUS));
    }

    /**
     * @test
     */
    public function releasingAProductUpdatesTheLocationsOfAllSites(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $location = $this->createVisibleLocation('Bellach', [$product]);
        $this->translate($location, 'fr', 'Bellach FR');
        $this->publishAll();

        $this->editAndPublish($product, ['sites' => [self::NUTZFAHRZEUGE]]);

        self::assertSame([], $this->locationPageTitles(self::BUS));
        self::assertSame([], $this->locationPageTitles(self::BUS, 'fr'));
        self::assertSame(['Bellach'], $this->locationPageTitles(self::NUTZFAHRZEUGE));
        self::assertSame(['Bellach FR'], $this->locationPageTitles(self::NUTZFAHRZEUGE, 'fr'));

        $this->editAndPublish($product, ['sites' => [self::BUS]]);

        self::assertSame(['Bellach'], $this->locationPageTitles(self::BUS));
        self::assertSame([], $this->locationPageTitles(self::NUTZFAHRZEUGE));
    }

    /**
     * @test
     */
    public function hidingOrRemovingTheOnlyProductRemovesTheLocationFromTheSite(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $this->createVisibleLocation('Bellach', [$product]);
        $this->publishAll();

        $this->editAndPublish($product, ['_hidden' => true]);
        self::assertSame([], $this->locationPageTitles(self::BUS));

        $this->editAndPublish($product, ['_hidden' => false]);
        self::assertSame(['Bellach'], $this->locationPageTitles(self::BUS));

        $this->draft($product)->remove();
        $this->publishAll();
        self::assertSame([], $this->locationPageTitles(self::BUS));
    }

    /**
     * @test
     */
    public function changedLinksApplyToAllLanguages(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $location = $this->createVisibleLocation('Bellach', [$product]);
        $this->translate($location, 'fr', 'Bellach FR');
        $this->publishAll();
        // The product is not translated, nevertheless the location is available in both languages
        self::assertSame(['Bellach FR'], $this->locationPageTitles(self::BUS, 'fr'));

        $this->editAndPublish($location, ['products' => []]);

        self::assertSame([], $this->locationPageTitles(self::BUS));
        self::assertSame([], $this->locationPageTitles(self::BUS, 'fr'));
    }

    /**
     * @test
     */
    public function locationDoesNotAppearInLanguagesItIsNotTranslatedTo(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $this->translate($product, 'fr', 'Vehicules frigorifiques');
        $this->createVisibleLocation('Bellach', [$product]);
        $this->publishAll();

        self::assertSame([], $this->locationPageTitles(self::BUS, 'fr'));
    }

    /**
     * @test
     */
    public function orderOfPublishingDoesNotMatter(): void
    {
        $firstProduct = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $firstLocation = $this->createVisibleLocation('Produkt zuerst', [$firstProduct]);
        $secondProduct = $this->createEntity('Product', 'Zisternen', ['sites' => [self::BUS]]);
        $secondLocation = $this->createVisibleLocation('Standort zuerst', [$secondProduct]);

        $this->publishAll($firstProduct, $firstLocation, $secondLocation, $secondProduct);

        self::assertSame(['Produkt zuerst', 'Standort zuerst'], $this->locationPageTitles(self::BUS));
    }

    /**
     * @test
     */
    public function unpublishedChangesDontAffectTheSites(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $location = $this->createVisibleLocation('Bellach', [$product]);
        $this->publishAll();

        $this->draft($location)->setProperty('title', 'Neuer Titel');
        $this->draft($product)->setProperty('sites', []);
        $this->startNewRequest();

        self::assertSame(['Bellach'], $this->locationPageTitles(self::BUS));
        self::assertSame(['Bellach'], $this->locationPageTitles(self::BUS, 'de', false, self::EDITOR_WORKSPACE));
    }

    /**
     * @test
     */
    public function changedTitleAndRemovalAreAppliedToTheSites(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
        $location = $this->createVisibleLocation('Bellach', [$product]);
        $this->publishAll();

        $this->editAndPublish($location, ['title' => 'Bellach Nord']);
        self::assertSame(['Bellach Nord'], $this->locationPageTitles(self::BUS));

        $this->draft($location)->remove();
        $this->publishAll();
        self::assertSame([], $this->locationPageTitles(self::BUS));
    }
}
