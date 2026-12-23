<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Tests\Functional;

use GuzzleHttp\Psr7\ServerRequest;
use Internezzo\HessMaster\Service\SiteProvisioner;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Repository\ContentDimensionRepository;
use Neos\ContentRepository\Domain\Repository\WorkspaceRepository;
use Neos\ContentRepository\Domain\Service\ContentDimensionPresetSourceInterface;
use Neos\ContentRepository\Domain\Service\Context;
use Neos\ContentRepository\Domain\Service\ContextFactoryInterface;
use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Neos\Fusion\Cache\ContentCacheFlusher;
use Symfony\Component\Yaml\Yaml;

/**
 * Sets up the master site and two local sites in all languages, and the personal workspace of an editor
 */
abstract class AbstractMultiSiteTestCase extends FunctionalTestCase
{
    protected const MASTER = 'internezzo-hessmaster';
    protected const NUTZFAHRZEUGE = 'internezzo-hessnutzfahrzeuge';
    protected const BUS = 'internezzo-hessbus';
    protected const EDITOR_WORKSPACE = 'user-editor';

    protected static $testablePersistenceEnabled = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useLanguagesOfThisPackage();
        $workspaceRepository = $this->objectManager->get(WorkspaceRepository::class);
        $liveWorkspace = new Workspace('live');
        $workspaceRepository->add($liveWorkspace);
        $workspaceRepository->add(new Workspace(self::EDITOR_WORKSPACE, $liveWorkspace));
        $this->persistenceManager->persistAll();

        $this->provision('Internezzo.HessMaster', 'Hess Master', 'hessmaster.test');
        $this->provision('Internezzo.HessNutzfahrzeuge', 'Hess Nutzfahrzeuge', 'hessnutzfahrzeuge.test');
        $this->provision('Internezzo.HessBus', 'Hess Bus', 'hessbus.test');
        $this->startNewRequest();
    }

    protected function tearDown(): void
    {
        $this->objectManager->get(ContextFactoryInterface::class)->reset();
        parent::tearDown();
    }

    /**
     * In the Testing context, Neos replaces the languages with its own ones that have fallbacks
     */
    private function useLanguagesOfThisPackage(): void
    {
        $settings = Yaml::parseFile(FLOW_PATH_ROOT . 'DistributionPackages/Internezzo.HessMaster/Configuration/Settings.yaml');
        $dimensions = $settings['Neos']['ContentRepository']['contentDimensions'];
        $this->objectManager->get(ContentDimensionPresetSourceInterface::class)->setConfiguration($dimensions);
        $this->objectManager->get(ContentDimensionRepository::class)->setDimensionsConfiguration($dimensions);
    }

    /**
     * @param array<int, string> $languages
     * @return array<int, string>
     */
    protected function provision(string $packageKey, string $name, string $hostname, array $languages = ['de', 'fr', 'it']): array
    {
        return $this->objectManager->get(SiteProvisioner::class)->provision($packageKey, $name, $hostname, 'http', $languages);
    }

    /**
     * Persists all changes, flushes the affected caches and forgets all objects, like it happens between two requests
     */
    protected function startNewRequest(string $hostname = 'hessmaster.test'): void
    {
        $this->persistenceManager->persistAll();
        $contentCacheFlusher = $this->objectManager->get(ContentCacheFlusher::class);
        $contentCacheFlusher->shutdownObject();
        // The flusher only expects a single request and would flush the same entries again and again
        $this->inject($contentCacheFlusher, 'tagsToFlush', []);
        $this->inject($contentCacheFlusher, 'workspacesToFlush', []);
        $this->persistenceManager->clearState();
        $this->objectManager->get(ContextFactoryInterface::class)->reset();
        self::$bootstrap->getActiveRequestHandler()->setHttpRequest(new ServerRequest('GET', 'http://' . $hostname . '/'));
    }

    protected function context(string $language = 'de', string $workspace = 'live', bool $withHidden = true): Context
    {
        return $this->objectManager->get(ContextFactoryInterface::class)->create([
            'workspaceName' => $workspace,
            'dimensions' => ['language' => [$language]],
            'targetDimensions' => ['language' => $language],
            'invisibleContentShown' => $withHidden,
        ]);
    }

    protected function siteNode(string $site, string $language = 'de', string $workspace = 'live', bool $withHidden = false): NodeInterface
    {
        return $this->context($language, $workspace, $withHidden)->getNode('/sites/' . $site);
    }

    /**
     * Creates an entity like an editor does it, i.e. unpublished in the personal workspace
     *
     * @param array<string, mixed> $properties
     * @return string node identifier
     */
    protected function createEntity(string $type, string $title, array $properties = [], string $language = 'de'): string
    {
        $folders = ['Product' => 'products', 'Service' => 'services', 'Location' => 'locations', 'Company' => 'companies'];
        $node = $this->context($language, self::EDITOR_WORKSPACE)->getNode('/sites/' . self::MASTER . '/' . $folders[$type])->createNode(
            uniqid('node-', false),
            $this->objectManager->get(NodeTypeManager::class)->getNodeType('Internezzo.HessMaster:Document.' . $type)
        );
        $node->setProperty('title', $title);
        $node->setProperty('uriPathSegment', strtolower(str_replace(' ', '-', $title)));
        $this->setProperties($node, $properties);
        return $node->getIdentifier();
    }

    /**
     * Creates a visible location that is linked to the given products and services
     *
     * @param array<int, string> $products
     * @param array<int, string> $services
     */
    protected function createVisibleLocation(string $title, array $products, array $services = []): string
    {
        return $this->createEntity('Location', $title, ['_hidden' => false, 'products' => $products, 'services' => $services]);
    }

    protected function translate(string $identifier, string $language, string $title): void
    {
        $node = $this->context($language, self::EDITOR_WORKSPACE)->adoptNode($this->draft($identifier));
        $node->setProperty('title', $title);
    }

    protected function draft(string $identifier, string $language = 'de'): NodeInterface
    {
        return $this->context($language, self::EDITOR_WORKSPACE)->getNodeByIdentifier($identifier);
    }

    /**
     * Changes the entity in the personal workspace and publishes it
     *
     * @param array<string, mixed> $properties
     */
    protected function editAndPublish(string $identifier, array $properties, string $language = 'de'): void
    {
        $this->startNewRequest();
        $this->setProperties($this->draft($identifier, $language), $properties);
        $this->publishAll();
    }

    /**
     * Publishes all changes of the editor in the given order of identifiers, or in the default order
     */
    protected function publishAll(string ...$identifiers): void
    {
        $this->startNewRequest();
        $publishingService = $this->objectManager->get(\Neos\Neos\Service\PublishingService::class);
        $nodes = $publishingService->getUnpublishedNodes($this->objectManager->get(WorkspaceRepository::class)->findByIdentifier(self::EDITOR_WORKSPACE));
        if ($identifiers !== []) {
            usort($nodes, static fn(NodeInterface $a, NodeInterface $b) => array_search($a->getIdentifier(), $identifiers, true) <=> array_search($b->getIdentifier(), $identifiers, true));
        }
        $this->securityContext->withoutAuthorizationChecks(static fn() => $publishingService->publishNodes($nodes));
        $this->startNewRequest();
    }

    /**
     * @param array<string, mixed> $properties
     */
    private function setProperties(NodeInterface $node, array $properties): void
    {
        foreach ($properties as $name => $value) {
            if ($name === '_hidden') {
                $node->setHidden($value);
            } else {
                $node->setProperty($name, $value);
            }
        }
    }

    /**
     * Titles of all entities of the given type that are released for the site
     *
     * @return array<int, string>
     */
    protected function releasedTitles(string $type, string $site, string $language = 'de'): array
    {
        $entities = $this->objectManager->get(\Internezzo\HessMaster\Eel\CentralEntitiesHelper::class)
            ->releasedFor($this->siteNode($site, $language), 'Internezzo.HessMaster:Document.' . $type);
        return array_map(static fn(NodeInterface $node) => $node->getProperty('title'), $entities);
    }

    /**
     * Titles of the location pages of the site
     *
     * @return array<int, string>
     */
    protected function locationPageTitles(string $site, string $language = 'de', bool $withHidden = false, string $workspace = 'live'): array
    {
        $pages = $this->siteNode($site, $language, $workspace, $withHidden)->getNode('locations')->getChildNodes('Internezzo.HessMaster:Document.LocationReference');
        $titles = array_map(static fn(NodeInterface $node) => $node->getProperty('title'), $pages);
        sort($titles);
        return $titles;
    }
}
