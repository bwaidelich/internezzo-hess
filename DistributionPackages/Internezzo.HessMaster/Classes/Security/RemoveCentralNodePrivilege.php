<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Security;

use Neos\ContentRepository\Security\Authorization\Privilege\Node\RemoveNodePrivilege;

/**
 * RemoveNodePrivilege that supports the matcher isCentralNodeInOtherSite()
 */
class RemoveCentralNodePrivilege extends RemoveNodePrivilege
{
    protected $nodeContextClassName = CentralNodePrivilegeContext::class;
}
