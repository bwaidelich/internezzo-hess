<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Service\DataSource;

use Internezzo\HessMaster\Domain\Service\MasterSite;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Domain\Model\Site;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Service\DataSource\AbstractDataSource;

/**
 * Provides all online sites except the master site as select box options.
 * Used to release central entities for the local sites (see Internezzo.HessMaster:Mixin.SiteRelease).
 */
class LocalSitesDataSource extends AbstractDataSource
{
    /**
     * @var string
     */
    protected static $identifier = 'internezzo-hessmaster-local-sites';

    /**
     * @Flow\Inject
     * @var SiteRepository
     */
    protected $siteRepository;

    /**
     * @Flow\Inject
     * @var MasterSite
     */
    protected $masterSite;

    /**
     * @param NodeInterface|null $node
     * @param array<string, mixed> $arguments
     * @return array<int, array{value: string, label: string}>
     */
    public function getData(?NodeInterface $node = null, array $arguments = []): array
    {
        $options = [];
        /** @var Site $site */
        foreach ($this->siteRepository->findOnline() as $site) {
            if ($site->getNodeName() === $this->masterSite->getNodeName()) {
                continue;
            }
            $options[] = [
                'value' => $site->getNodeName(),
                'label' => $site->getName(),
            ];
        }
        return $options;
    }
}
