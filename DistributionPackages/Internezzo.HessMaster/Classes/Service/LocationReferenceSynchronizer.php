<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Service;

use Internezzo\HessMaster\Domain\Service\MasterSite;
use Internezzo\HessMaster\Domain\Service\SiteReleaseService;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Service\ContentDimensionPresetSourceInterface;
use Neos\ContentRepository\Domain\Service\ContextFactoryInterface;
use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\ContentRepository\Domain\Utility\NodePaths;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\Security\Context as SecurityContext;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\SiteService;

/**
 * Creates, updates and removes "Internezzo.HessMaster:Document.LocationReference" documents in the local sites
 * for all sites the master location documents appear on. That depends on the products and services they are linked to
 * (see SiteReleaseService), so changes of products and services are considered, too.
 *
 * Only active if the setting Internezzo.HessMaster.locations.strategy is set to "reference".
 *
 * The reference documents are created underneath the locations overview document (see
 * Internezzo.HessMaster:Mixin.LocationsOverview) of each assigned site in the same dimension as the master
 * location. In personal workspaces nothing happens, the reference documents are synchronized in the target workspace
 * as soon as the master location is published. Thus, editors don't have to publish changes in the local sites.
 *
 * The reference documents are read-only for editors (see Policy.yaml), so they are written without authorization
 * checks. They get a deterministic node name and identifier, so that variants of a location
 * (e.g. other languages) end up as variants of the same reference document.
 *
 * @Flow\Scope("singleton")
 */
class LocationReferenceSynchronizer
{
    public const STRATEGY_VIRTUAL = 'virtual';
    public const STRATEGY_REFERENCE = 'reference';

    private const LOCATION_NODE_TYPE = 'Internezzo.HessMaster:Document.Location';
    private const RELEASABLE_NODE_TYPE = 'Internezzo.HessMaster:Mixin.SiteRelease';
    private const REFERENCE_NODE_TYPE = 'Internezzo.HessMaster:Document.LocationReference';
    private const OVERVIEW_NODE_TYPE = 'Internezzo.HessMaster:Mixin.LocationsOverview';

    /**
     * Properties of the master location that are copied to its reference documents
     */
    private const SYNCHRONIZED_PROPERTIES = ['title', 'uriPathSegment'];

    /**
     * @Flow\InjectConfiguration(package="Internezzo.HessMaster", path="locations.strategy")
     * @var string
     */
    protected $strategy;

    /**
     * @Flow\Inject
     * @var MasterSite
     */
    protected $masterSite;

    /**
     * @Flow\Inject
     * @var SiteReleaseService
     */
    protected $siteReleaseService;

    /**
     * @Flow\Inject
     * @var SecurityContext
     */
    protected $securityContext;

    /**
     * @Flow\Inject
     * @var ContextFactoryInterface
     */
    protected $contextFactory;

    /**
     * @Flow\Inject
     * @var NodeTypeManager
     */
    protected $nodeTypeManager;

    /**
     * @Flow\Inject
     * @var ContentDimensionPresetSourceInterface
     */
    protected $contentDimensionPresetSource;

    /**
     * @Flow\Inject
     * @var SiteRepository
     */
    protected $siteRepository;

    /**
     * @Flow\Inject
     * @var PersistenceManagerInterface
     */
    protected $persistenceManager;

    /**
     * Absolute path of the master document that contains the location documents
     *
     * @Flow\InjectConfiguration(package="Internezzo.HessMaster", path="routing.masterLocationsNodePath")
     * @var string
     */
    protected $masterLocationsNodePath;

    public function isActive(): bool
    {
        return $this->strategy === self::STRATEGY_REFERENCE;
    }

    /**
     * Slot for the Node::nodeAdded signal (also emitted for new dimension variants)
     */
    public function onNodeAdded(NodeInterface $node): void
    {
        if ($this->isActive() && $this->isLocation($node) && !$this->isInPersonalWorkspace($node)) {
            $this->synchronize($node);
        }
    }

    /**
     * Slot for the Node::nodePropertyChanged signal
     *
     * @param mixed $oldValue
     * @param mixed $newValue
     */
    public function onNodePropertyChanged(NodeInterface $node, string $propertyName, $oldValue, $newValue): void
    {
        if (!$this->isActive() || $this->isInPersonalWorkspace($node)) {
            return;
        }
        if ($this->isReleasable($node) && in_array($propertyName, ['sites', '_hidden'], true)) {
            $this->synchronizeLinkedLocations($node, $node->getContext()->getWorkspace());
            return;
        }
        $relevantProperties = array_merge(['_hidden'], self::SYNCHRONIZED_PROPERTIES, SiteReleaseService::LOCATION_LINK_PROPERTIES);
        if ($this->isLocation($node) && in_array($propertyName, $relevantProperties, true)) {
            $this->synchronize($node);
        }
    }

    /**
     * Slot for the Node::nodeRemoved signal
     */
    public function onNodeRemoved(NodeInterface $node): void
    {
        if (!$this->isActive() || $this->isInPersonalWorkspace($node)) {
            return;
        }
        if ($this->isLocation($node)) {
            $this->removeReferences($node);
        } elseif ($this->isReleasable($node)) {
            $this->synchronizeLinkedLocations($node, $node->getContext()->getWorkspace());
        }
    }

    /**
     * Slot for the Workspace::afterNodePublishing signal
     */
    public function onNodePublished(NodeInterface $node, Workspace $targetWorkspace): void
    {
        if (!$this->isActive()) {
            return;
        }
        if ($this->isReleasable($node)) {
            $this->synchronizeLinkedLocations($node, $targetWorkspace);
            return;
        }
        if (!$this->isLocation($node)) {
            return;
        }
        if ($node->isRemoved()) {
            $this->removeReferences($node, $targetWorkspace);
        } else {
            $this->synchronize($node, $targetWorkspace);
        }
    }

    /**
     * Synchronizes the reference documents of all locations that are linked to the given product or service, in all languages
     */
    private function synchronizeLinkedLocations(NodeInterface $entity, Workspace $workspace): void
    {
        // Nodes that were just published are only found in the target workspace after they have been persisted
        $this->persistenceManager->persistAll();
        $this->securityContext->withoutAuthorizationChecks(function () use ($entity, $workspace) {
            foreach ($this->contentDimensionPresetSource->getAllPresets()['language']['presets'] ?? [] as $languagePreset) {
                $locationsNode = $this->contextFactory->create([
                    'workspaceName' => $workspace->getName(),
                    'dimensions' => ['language' => $languagePreset['values']],
                    'invisibleContentShown' => true,
                    'inaccessibleContentShown' => true,
                ])->getNode($this->masterLocationsNodePath);
                if ($locationsNode === null) {
                    continue;
                }
                foreach ($locationsNode->getChildNodes(self::LOCATION_NODE_TYPE) as $locationNode) {
                    if (in_array($entity->getIdentifier(), $this->siteReleaseService->linkedEntityIdentifiers($locationNode), true)) {
                        $this->synchronizeInternal($locationNode, $workspace);
                    }
                }
            }
        });
    }

    /**
     * Creates missing, updates existing and removes obsolete reference documents of the given master location
     * in the dimension of the location node.
     *
     * @param Workspace|null $workspace workspace of the reference documents, defaults to the workspace of the location node
     * @return array<string, string> site node name => action ('created', 'updated', 'removed', 'skipped')
     */
    public function synchronize(NodeInterface $locationNode, ?Workspace $workspace = null): array
    {
        $result = [];
        $this->securityContext->withoutAuthorizationChecks(function () use ($locationNode, $workspace, &$result) {
            $result = $this->synchronizeInternal($locationNode, $workspace);
        });
        return $result;
    }

    /**
     * @return array<string, string>
     */
    private function synchronizeInternal(NodeInterface $locationNode, ?Workspace $workspace): array
    {
        $result = [];
        if (!$this->isLocation($locationNode)) {
            return $result;
        }
        $releasedSites = $this->siteReleaseService->releasedSites($locationNode, $workspace);
        foreach ($this->findLocalOverviewNodes($locationNode, $workspace) as $siteNodeName => $overviewNode) {
            $referenceNode = $overviewNode->getNode($this->referenceNodeName($locationNode));
            if (!in_array($siteNodeName, $releasedSites, true)) {
                if ($referenceNode !== null && !$referenceNode->isRemoved()) {
                    $referenceNode->remove();
                    $result[$siteNodeName] = 'removed';
                } else {
                    $result[$siteNodeName] = 'skipped';
                }
                continue;
            }
            if ($referenceNode === null) {
                $referenceNode = $overviewNode->createNode(
                    $this->referenceNodeName($locationNode),
                    $this->nodeTypeManager->getNodeType(self::REFERENCE_NODE_TYPE),
                    $this->referenceNodeIdentifier($siteNodeName, $locationNode)
                );
                $result[$siteNodeName] = 'created';
            } elseif ($referenceNode->isRemoved()) {
                // The reference was removed in this workspace before (e.g. by unassigning the site), restore it
                $referenceNode->setRemoved(false);
                $result[$siteNodeName] = 'created';
            } else {
                $result[$siteNodeName] = 'updated';
            }
            $referenceNode->setProperty('location', $locationNode->getIdentifier());
            foreach (self::SYNCHRONIZED_PROPERTIES as $propertyName) {
                $referenceNode->setProperty($propertyName, $locationNode->getProperty($propertyName));
            }
            if ($referenceNode->isHidden() !== $locationNode->isHidden()) {
                $referenceNode->setHidden($locationNode->isHidden());
            }
        }
        return $result;
    }

    /**
     * Removes all reference documents of the given master location in its dimension
     *
     * @param Workspace|null $workspace workspace of the reference documents, defaults to the workspace of the location node
     * @return array<string, string> site node name => action ('removed', 'skipped')
     */
    public function removeReferences(NodeInterface $locationNode, ?Workspace $workspace = null): array
    {
        $result = [];
        $this->securityContext->withoutAuthorizationChecks(function () use ($locationNode, $workspace, &$result) {
            foreach ($this->findLocalOverviewNodes($locationNode, $workspace) as $siteNodeName => $overviewNode) {
                $referenceNode = $overviewNode->getNode($this->referenceNodeName($locationNode));
                if ($referenceNode !== null && !$referenceNode->isRemoved()) {
                    $referenceNode->remove();
                    $result[$siteNodeName] = 'removed';
                } else {
                    $result[$siteNodeName] = 'skipped';
                }
            }
        });
        return $result;
    }

    private function isInPersonalWorkspace(NodeInterface $node): bool
    {
        return $node->getContext()->getWorkspace()->isPersonalWorkspace();
    }

    private function isLocation(NodeInterface $node): bool
    {
        return $node->getNodeType()->isOfType(self::LOCATION_NODE_TYPE);
    }

    /**
     * Whether the node is a product or service
     */
    private function isReleasable(NodeInterface $node): bool
    {
        return $node->getNodeType()->isOfType(self::RELEASABLE_NODE_TYPE);
    }

    /**
     * Returns the locations overview node of every local (= non-master) site that exists in the given workspace
     * and the dimension of the given node, indexed by the site node name.
     *
     * The nodes are fetched from a context that also contains hidden and removed nodes, so that references can
     * be removed/restored regardless of their state.
     *
     * @return array<string, NodeInterface>
     */
    private function findLocalOverviewNodes(NodeInterface $locationNode, ?Workspace $workspace): array
    {
        $contextProperties = $locationNode->getContext()->getProperties();
        if ($workspace !== null) {
            $contextProperties['workspaceName'] = $workspace->getName();
        }
        $contextProperties['invisibleContentShown'] = true;
        $contextProperties['removedContentShown'] = true;
        $contextProperties['inaccessibleContentShown'] = true;
        $context = $this->contextFactory->create($contextProperties);

        $overviewNodes = [];
        // The site nodes are not fetched via their parent node, because that only exists in the default language
        foreach ($this->siteRepository->findAll() as $site) {
            $siteNode = $context->getNode(NodePaths::addNodePathSegment(SiteService::SITES_ROOT_PATH, $site->getNodeName()));
            if ($siteNode === null || $this->masterSite->contains($siteNode)) {
                continue;
            }
            foreach ($siteNode->getChildNodes(self::OVERVIEW_NODE_TYPE) as $overviewNode) {
                $overviewNodes[$siteNode->getName()] = $overviewNode;
                break;
            }
        }
        return $overviewNodes;
    }

    private function referenceNodeName(NodeInterface $locationNode): string
    {
        return 'location-' . preg_replace('/[^a-z0-9\-]/', '-', strtolower($locationNode->getIdentifier()));
    }

    /**
     * Deterministic (UUID formatted) identifier of the reference document of the given location in the given site
     */
    private function referenceNodeIdentifier(string $siteNodeName, NodeInterface $locationNode): string
    {
        $hash = md5('Internezzo.HessMaster:Document.LocationReference|' . $siteNodeName . '|' . $locationNode->getIdentifier());
        return sprintf('%s-%s-%s-%s-%s', substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20, 12));
    }
}
