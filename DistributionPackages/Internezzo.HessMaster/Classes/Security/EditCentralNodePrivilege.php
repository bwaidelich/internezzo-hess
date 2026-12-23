<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Security;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Security\Authorization\Privilege\Node\EditNodePrivilege;

/**
 * EditNodePrivilege that supports the matcher isCentralNodeInOtherSite()
 */
class EditCentralNodePrivilege extends EditNodePrivilege
{
    protected $nodeContextClassName = CentralNodePrivilegeContext::class;

    /**
     * In contrast to the original, setNodeData*() is not intercepted. It is called when publishing nodes, and changes
     * that were made in the master site can be published from every site ("publish all").
     *
     * @return string
     */
    protected function buildMethodPrivilegeMatcher()
    {
        return 'within(' . NodeInterface::class . ') && method(public .*->(?!setIndex|setNodeData)(set|unset|remove)[A-Z].*())';
    }
}
