<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Domain\Service;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Service\ContentDimensionPresetSourceInterface;
use Neos\ContentRepository\Domain\Service\ContextFactoryInterface;
use Neos\Flow\Annotations as Flow;

/**
 * Knows on which sites a central entity appears
 *
 * - Products and services are released explicitly by editors (see Internezzo.HessMaster:Mixin.SiteRelease)
 * - Locations can't be released directly. They appear on all sites that at least one of their products or services is
 *   released for
 *
 * @Flow\Scope("singleton")
 */
class SiteReleaseService
{
    /**
     * Properties of a location that contain the entities that determine its sites
     */
    public const LOCATION_LINK_PROPERTIES = ['products', 'services'];

    private const LANGUAGE_DIMENSION = 'language';
    private const LOCATION_NODE_TYPE = 'Internezzo.HessMaster:Document.Location';

    /**
     * @Flow\Inject
     * @var MasterSite
     */
    protected $masterSite;

    /**
     * @Flow\Inject
     * @var ContextFactoryInterface
     */
    protected $contextFactory;

    /**
     * @Flow\Inject
     * @var ContentDimensionPresetSourceInterface
     */
    protected $contentDimensionPresetSource;

    public function isReleasedFor(NodeInterface $entity, string $siteNodeName): bool
    {
        return in_array($siteNodeName, $this->releasedSites($entity), true);
    }

    /**
     * Returns the node names of all sites the given entity appears on
     *
     * @param Workspace|null $workspace workspace of the linked products and services, defaults to the workspace of the entity
     * @return array<int, string>
     */
    public function releasedSites(NodeInterface $entity, ?Workspace $workspace = null): array
    {
        if (!$entity->getNodeType()->isOfType(self::LOCATION_NODE_TYPE)) {
            return $this->ownSites($entity);
        }
        $sites = [];
        foreach ($this->linkedEntityIdentifiers($entity) as $identifier) {
            array_push($sites, ...$this->sitesOfLinkedEntity($identifier, $workspace ?? $entity->getContext()->getWorkspace()));
        }
        return array_values(array_unique($sites));
    }

    /**
     * Returns the identifiers of the products and services the given location is linked to
     *
     * @return array<int, string>
     */
    public function linkedEntityIdentifiers(NodeInterface $location): array
    {
        $identifiers = [];
        foreach (self::LOCATION_LINK_PROPERTIES as $propertyName) {
            // The raw identifiers are used because entities that are not translated can't be resolved in the language of the location
            $value = $location->getProperty($propertyName, true);
            if (is_array($value)) {
                array_push($identifiers, ...array_values($value));
            }
        }
        return $identifiers;
    }

    /**
     * Returns all central entities of the given type that are released for the given site, in the order of the master site.
     *
     * The entities are fetched in the workspace and language of the site node. As there are no language fallbacks,
     * entities that are not translated to that language are not part of the result.
     *
     * @return array<int, NodeInterface>
     */
    public function findReleasedEntities(string $nodeTypeName, NodeInterface $siteNode): array
    {
        $masterSiteNode = $siteNode->getContext()->getNode($this->masterSite->getNodePath());
        if ($masterSiteNode === null) {
            return [];
        }
        $entities = [];
        foreach ($masterSiteNode->getChildNodes('Internezzo.HessMaster:Mixin.EntityFolder') as $folderNode) {
            foreach ($folderNode->getChildNodes($nodeTypeName) as $entity) {
                if ($this->isReleasedFor($entity, $siteNode->getName())) {
                    $entities[] = $entity;
                }
            }
        }
        return $entities;
    }

    /**
     * The release of products and services applies to all languages. So a location is also displayed if the linked entity
     * is not translated to the language of the location. Hidden entities don't count.
     *
     * @return array<int, string>
     */
    private function sitesOfLinkedEntity(string $identifier, Workspace $workspace): array
    {
        $languagePresets = $this->contentDimensionPresetSource->getAllPresets()[self::LANGUAGE_DIMENSION]['presets'] ?? [];
        foreach ($languagePresets as $languagePreset) {
            $entity = $this->contextFactory->create([
                'workspaceName' => $workspace->getName(),
                'dimensions' => [self::LANGUAGE_DIMENSION => $languagePreset['values']],
            ])->getNodeByIdentifier($identifier);
            if ($entity !== null) {
                return $this->ownSites($entity);
            }
        }
        return [];
    }

    /**
     * @return array<int, string>
     */
    private function ownSites(NodeInterface $entity): array
    {
        $sites = $entity->getProperty('sites');
        return is_array($sites) ? array_values($sites) : [];
    }
}
