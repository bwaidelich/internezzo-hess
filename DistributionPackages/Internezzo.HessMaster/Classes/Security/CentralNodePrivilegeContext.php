<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Security;

use Internezzo\HessMaster\Domain\Service\MasterSite;
use Neos\ContentRepository\Security\Authorization\Privilege\Node\CreateNodePrivilegeContext;
use Neos\Flow\Annotations as Flow;

/**
 * Eel context for the privileges that make the central nodes read-only outside of the master site
 */
class CentralNodePrivilegeContext extends CreateNodePrivilegeContext
{
    /**
     * @Flow\Inject
     * @var MasterSite
     */
    protected $masterSite;

    /**
     * Matches nodes of the master site if the current request addresses a different site
     */
    public function isCentralNodeInOtherSite(): bool
    {
        if ($this->node === null) {
            return true;
        }
        return $this->masterSite->contains($this->node) && $this->masterSite->isRequestToOtherSite();
    }
}
