<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Domain\Service;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Utility\NodePaths;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Core\Bootstrap;
use Neos\Flow\Http\HttpRequestHandlerInterface;
use Neos\Neos\Domain\Repository\DomainRepository;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\SiteService;

/**
 * Knows which site is the master site, i.e. the site that contains the central entities and has no public frontend
 * (see setting Internezzo.HessMaster.masterSiteNodeName)
 *
 * @Flow\Scope("singleton")
 */
class MasterSite
{
    /**
     * @Flow\InjectConfiguration(package="Internezzo.HessMaster", path="masterSiteNodeName")
     * @var string
     */
    protected $nodeName;

    /**
     * @Flow\Inject
     * @var Bootstrap
     */
    protected $bootstrap;

    /**
     * @Flow\Inject
     * @var DomainRepository
     */
    protected $domainRepository;

    /**
     * @Flow\Inject
     * @var SiteRepository
     */
    protected $siteRepository;

    public function getNodeName(): string
    {
        return $this->nodeName;
    }

    public function getNodePath(): string
    {
        return NodePaths::addNodePathSegment(SiteService::SITES_ROOT_PATH, $this->nodeName);
    }

    public function contains(NodeInterface $node): bool
    {
        return NodePaths::isSubPathOf($this->getNodePath(), $node->getPath());
    }

    /**
     * Whether the active HTTP request addresses a site other than the master site. The site is determined like Neos
     * does it: by the domain with a fallback to the default site. Always FALSE without HTTP request (e.g. in the CLI)
     */
    public function isRequestToOtherSite(): bool
    {
        if (!$this->bootstrap->getActiveRequestHandler() instanceof HttpRequestHandlerInterface) {
            return false;
        }
        $domain = $this->domainRepository->findOneByActiveRequest();
        $site = $domain !== null ? $domain->getSite() : $this->siteRepository->findDefault();
        return $site !== null && $site->getNodeName() !== $this->nodeName;
    }
}
