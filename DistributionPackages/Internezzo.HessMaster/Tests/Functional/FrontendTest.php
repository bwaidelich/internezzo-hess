<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Tests\Functional;

/**
 * Requests to the public websites, including routing and content cache
 */
class FrontendTest extends AbstractMultiSiteTestCase
{
    /**
     * @test
     */
    public function masterSiteIsNotPublic(): void
    {
        foreach (['', 'de', 'de/produkte.html', 'fr/produkte.html'] as $path) {
            self::assertSame(404, $this->browser->request('http://hessmaster.test/' . $path)->getStatusCode(), $path);
        }
    }

    /**
     * @test
     */
    public function changedProductsAreUpdatedInTheListsOfAllSites(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS, self::NUTZFAHRZEUGE]]);
        $this->publishAll();
        self::assertStringContainsString('<li>Kuehlfahrzeuge</li>', $this->get('http://hessbus.test/de/produkte.html'));
        self::assertStringContainsString('<li>Kuehlfahrzeuge</li>', $this->get('http://hessnutzfahrzeuge.test/de/produkte.html'));

        $this->editAndPublish($product, ['title' => 'Kuehlkoffer']);
        self::assertStringContainsString('<li>Kuehlkoffer</li>', $this->get('http://hessbus.test/de/produkte.html'));
        self::assertStringContainsString('<li>Kuehlkoffer</li>', $this->get('http://hessnutzfahrzeuge.test/de/produkte.html'));

        $this->editAndPublish($product, ['sites' => [self::BUS]]);
        self::assertStringContainsString('<li>Kuehlkoffer</li>', $this->get('http://hessbus.test/de/produkte.html'));
        self::assertStringNotContainsString('Kuehlkoffer', $this->get('http://hessnutzfahrzeuge.test/de/produkte.html'));
    }

    /**
     * @test
     */
    public function locationsAreUpdatedIfTheirProductIsReleased(): void
    {
        $product = $this->createEntity('Product', 'Kuehlfahrzeuge');
        $this->createVisibleLocation('Bellach', [$product]);
        $this->publishAll();
        self::assertStringNotContainsString('Bellach', $this->get('http://hessbus.test/de/standorte.html'));

        $this->editAndPublish($product, ['sites' => [self::BUS]]);

        self::assertStringContainsString('Bellach', $this->get('http://hessbus.test/de/standorte.html'));
        self::assertStringContainsString('<h1>Bellach</h1>', $this->get('http://hessbus.test/de/standorte/bellach.html'));
        self::assertStringNotContainsString('Bellach', $this->get('http://hessnutzfahrzeuge.test/de/standorte.html'));
    }

    private function get(string $uri): string
    {
        $response = $this->browser->request($uri);
        self::assertSame(200, $response->getStatusCode(), $uri);
        $response->getBody()->rewind();
        return $response->getBody()->getContents();
    }
}
