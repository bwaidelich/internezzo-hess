<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Domain\Service;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;

/**
 * Release of central entities per site (see Internezzo.HessMaster:Mixin.SiteRelease)
 *
 * @Flow\Scope("singleton")
 */
class SiteReleaseService
{
    /**
     * @Flow\Inject
     * @var MasterSite
     */
    protected $masterSite;

    public function isReleasedFor(NodeInterface $entity, string $siteNodeName): bool
    {
        $sites = $entity->getProperty('sites');
        return is_array($sites) && in_array($siteNodeName, $sites, true);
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
}
