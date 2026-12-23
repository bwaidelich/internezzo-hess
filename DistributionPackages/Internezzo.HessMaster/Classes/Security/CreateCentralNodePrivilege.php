<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Security;

use Neos\ContentRepository\Security\Authorization\Privilege\Node\CreateNodePrivilege;

/**
 * CreateNodePrivilege that supports the matcher isCentralNodeInOtherSite()
 */
class CreateCentralNodePrivilege extends CreateNodePrivilege
{
    protected $nodeContextClassName = CentralNodePrivilegeContext::class;
}
