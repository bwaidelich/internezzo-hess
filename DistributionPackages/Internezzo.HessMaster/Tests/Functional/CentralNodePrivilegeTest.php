<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Tests\Functional;

use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Security\Exception\AccessDeniedException;

/**
 * Sites read the central entities, but can't change them
 */
class CentralNodePrivilegeTest extends AbstractMultiSiteTestCase
{
    protected $testableSecurityEnabled = true;

    private string $product;

    private string $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->securityContext->withoutAuthorizationChecks(function () {
            $this->product = $this->createEntity('Product', 'Kuehlfahrzeuge', ['sites' => [self::BUS]]);
            $this->location = $this->createVisibleLocation('Bellach', [$this->product]);
            $this->publishAll();
        });
    }

    /**
     * The routes of Neos can't be used here because they require a site, which does not exist yet when the security is set up
     */
    protected function route(\Psr\Http\Message\ServerRequestInterface $httpRequest): ActionRequest
    {
        return ActionRequest::fromHttpRequest($httpRequest);
    }

    /**
     * @return array<string, array{string}>
     */
    public function roles(): array
    {
        return ['editor' => ['Neos.Neos:Editor'], 'administrator' => ['Neos.Neos:Administrator']];
    }

    /**
     * @test
     * @dataProvider roles
     */
    public function centralEntitiesCanBeMaintainedInTheMasterSite(string $role): void
    {
        $this->authenticateRoles([$role]);

        $newProduct = $this->createEntity('Product', 'Zisternen', ['sites' => [self::BUS]]);
        $this->draft($this->product)->setProperty('title', 'Neuer Titel');
        $this->draft($this->location)->remove();

        self::assertSame('Zisternen', $this->draft($newProduct)->getProperty('title'));
        self::assertSame('Neuer Titel', $this->draft($this->product)->getProperty('title'));
        self::assertNull($this->context('de', self::EDITOR_WORKSPACE)->getNodeByIdentifier($this->location));
    }

    /**
     * @test
     * @dataProvider roles
     */
    public function centralEntitiesCanBeReadInOtherSites(string $role): void
    {
        $this->startNewRequest('hessbus.test');
        $this->authenticateRoles([$role]);

        self::assertSame('Kuehlfahrzeuge', $this->draft($this->product)->getProperty('title'));
    }

    /**
     * @test
     * @dataProvider roles
     */
    public function centralEntitiesCanNotBeEditedInOtherSites(string $role): void
    {
        $this->startNewRequest('hessbus.test');
        $this->authenticateRoles([$role]);

        $this->expectException(AccessDeniedException::class);
        $this->draft($this->product)->setProperty('title', 'Neuer Titel');
    }

    /**
     * @test
     * @dataProvider roles
     */
    public function centralEntitiesCanNotBeRemovedInOtherSites(string $role): void
    {
        $this->startNewRequest('hessbus.test');
        $this->authenticateRoles([$role]);

        $this->expectException(AccessDeniedException::class);
        $this->draft($this->product)->remove();
    }

    /**
     * @test
     * @dataProvider roles
     */
    public function centralEntitiesCanNotBeCreatedInOtherSites(string $role): void
    {
        $this->startNewRequest('hessbus.test');
        $this->authenticateRoles([$role]);

        $this->expectException(AccessDeniedException::class);
        $this->createEntity('Product', 'Zisternen');
    }

    /**
     * @test
     * @dataProvider roles
     */
    public function locationPagesCanNotBeCreatedOrRemovedManually(string $role): void
    {
        $this->startNewRequest('hessbus.test');
        $this->authenticateRoles([$role]);
        $overview = $this->siteNode(self::BUS, 'de', self::EDITOR_WORKSPACE)->getNode('locations');

        try {
            $overview->createNode('manual', $this->objectManager->get(NodeTypeManager::class)->getNodeType('Internezzo.HessMaster:Document.LocationReference'));
            self::fail('The page could be created');
        } catch (AccessDeniedException $exception) {
        }
        $this->expectException(AccessDeniedException::class);
        $overview->getChildNodes('Internezzo.HessMaster:Document.LocationReference')[0]->remove();
    }

    /**
     * @test
     * @dataProvider roles
     */
    public function ownPagesOfASiteCanBeEdited(string $role): void
    {
        $this->startNewRequest('hessbus.test');
        $this->authenticateRoles([$role]);

        $this->siteNode(self::BUS, 'de', self::EDITOR_WORKSPACE)->getNode('products')->setProperty('title', 'Unsere Produkte');

        self::assertSame('Unsere Produkte', $this->siteNode(self::BUS, 'de', self::EDITOR_WORKSPACE)->getNode('products')->getProperty('title'));
    }
}
