<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Eel;

use Internezzo\HessMaster\Domain\Service\SiteReleaseService;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Eel\ProtectedContextAwareInterface;
use Neos\Flow\Annotations as Flow;

/**
 * Read access to the central entities of the master site, available as "Internezzo.HessMaster.CentralEntities" in Fusion
 */
class CentralEntitiesHelper implements ProtectedContextAwareInterface
{
    /**
     * @Flow\Inject
     * @var SiteReleaseService
     */
    protected $siteReleaseService;

    /**
     * Returns all entities of the given type that are released for the given site
     *
     * Example: Internezzo.HessMaster.CentralEntities.releasedFor(site, 'Internezzo.HessMaster:Document.Product')
     *
     * Cache entries that contain the result have to be tagged with the type of the entities:
     * Neos.Caching.nodeTypeTag('Internezzo.HessMaster:Document.Product', site)
     *
     * @return array<int, NodeInterface>
     */
    public function releasedFor(NodeInterface $siteNode, string $nodeTypeName): array
    {
        return $this->siteReleaseService->findReleasedEntities($nodeTypeName, $siteNode);
    }

    /**
     * @param string $methodName
     */
    public function allowsCallOfMethod($methodName): bool
    {
        return true;
    }
}
