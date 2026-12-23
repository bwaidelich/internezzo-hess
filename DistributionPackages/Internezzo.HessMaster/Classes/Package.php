<?php
declare(strict_types=1);

namespace Internezzo\HessMaster;

use Internezzo\HessMaster\Service\LanguageIndependentPropertySynchronizer;
use Internezzo\HessMaster\Service\LocationReferenceSynchronizer;
use Neos\ContentRepository\Domain\Model\Node;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\Flow\Core\Bootstrap;
use Neos\Flow\Package\Package as BasePackage;

class Package extends BasePackage
{
    public function boot(Bootstrap $bootstrap): void
    {
        $dispatcher = $bootstrap->getSignalSlotDispatcher();

        // Keep language independent properties of the central entities identical in all language variants
        $dispatcher->connect(Node::class, 'nodePropertyChanged', LanguageIndependentPropertySynchronizer::class, 'onNodePropertyChanged');
        $dispatcher->connect(Workspace::class, 'afterNodePublishing', LanguageIndependentPropertySynchronizer::class, 'onNodePublished');

        // Keep location reference documents in sync with the master locations and the products and services they are linked to
        // (only active if Internezzo.HessMaster.locations.strategy is 'reference')
        $dispatcher->connect(Node::class, 'nodeAdded', LocationReferenceSynchronizer::class, 'onNodeAdded');
        $dispatcher->connect(Node::class, 'nodePropertyChanged', LocationReferenceSynchronizer::class, 'onNodePropertyChanged');
        $dispatcher->connect(Node::class, 'nodeRemoved', LocationReferenceSynchronizer::class, 'onNodeRemoved');
        $dispatcher->connect(Workspace::class, 'afterNodePublishing', LocationReferenceSynchronizer::class, 'onNodePublished');
    }
}
