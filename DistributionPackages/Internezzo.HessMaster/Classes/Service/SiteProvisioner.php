<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Service;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Service\ContentDimensionPresetSourceInterface;
use Neos\ContentRepository\Domain\Service\ContextFactoryInterface;
use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\ContentRepository\Domain\Utility\NodePaths;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Neos\Domain\Model\Domain;
use Neos\Neos\Domain\Model\Site;
use Neos\Neos\Domain\Repository\DomainRepository;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\SiteService;

/**
 * Creates the site, domain and basic page structure for a site package.
 *
 * Existing sites, domains and pages are kept, only missing parts are added. So this can also be used to add
 * a language or automatically created pages to an existing site.
 *
 * @Flow\Scope("singleton")
 */
class SiteProvisioner
{
    private const LANGUAGE_DIMENSION = 'language';

    /**
     * @Flow\Inject
     * @var SiteRepository
     */
    protected $siteRepository;

    /**
     * @Flow\Inject
     * @var DomainRepository
     */
    protected $domainRepository;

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

    /**
     * @Flow\Inject
     * @var NodeTypeManager
     */
    protected $nodeTypeManager;

    /**
     * @Flow\Inject
     * @var PersistenceManagerInterface
     */
    protected $persistenceManager;

    /**
     * Node name of the site that belongs to the given package, e.g. "internezzo-hessbus"
     */
    public function siteNodeName(string $packageKey): string
    {
        return strtolower(str_replace('.', '-', $packageKey));
    }

    /**
     * @param array<int, string> $languages identifiers of the language presets, the first one is created first and copied to the others
     * @return array<int, string> messages about everything that was created
     * @throws \InvalidArgumentException
     */
    public function provision(string $packageKey, string $name, string $hostname, string $scheme, array $languages): array
    {
        $languageValues = $this->resolveLanguageValues($languages);
        $homepageNodeType = $packageKey . ':Document.Homepage';
        if (!$this->nodeTypeManager->hasNodeType($homepageNodeType)) {
            throw new \InvalidArgumentException(sprintf('The node type "%s" does not exist, is the package "%s" installed?', $homepageNodeType, $packageKey), 1766490011);
        }
        $siteNodeName = $this->siteNodeName($packageKey);
        $domain = $this->domainRepository->findOneByHostname($hostname);
        if ($domain !== null && $domain->getSite()->getNodeName() !== $siteNodeName) {
            throw new \InvalidArgumentException(sprintf('The domain "%s" is already assigned to the site "%s"', $hostname, $domain->getSite()->getName()), 1766490012);
        }

        $messages = [];
        $site = $this->siteRepository->findOneByNodeName($siteNodeName);
        if ($site === null) {
            $site = new Site($siteNodeName);
            $site->setSiteResourcesPackageKey($packageKey);
            $site->setState(Site::STATE_ONLINE);
            $site->setName($name);
            $this->siteRepository->add($site);
            $messages[] = sprintf('Site "%s" (%s)', $name, $siteNodeName);
        }
        if ($domain === null) {
            $domain = new Domain();
            $domain->setSite($site);
            $domain->setHostname($hostname);
            $domain->setScheme($scheme);
            $this->domainRepository->add($domain);
            $messages[] = sprintf('Domain "%s://%s"', $scheme, $hostname);
        }
        $this->persistenceManager->persistAll();

        $sourceNode = null;
        foreach ($languageValues as $language => $values) {
            $context = $this->contextFactory->create([
                'workspaceName' => 'live',
                'dimensions' => [self::LANGUAGE_DIMENSION => $values],
                'targetDimensions' => [self::LANGUAGE_DIMENSION => reset($values)],
                'invisibleContentShown' => true,
                'inaccessibleContentShown' => true,
            ]);
            $siteNode = $context->getNode(NodePaths::addNodePathSegment(SiteService::SITES_ROOT_PATH, $siteNodeName));
            if ($siteNode === null) {
                if ($sourceNode !== null) {
                    $siteNode = $context->adoptNode($sourceNode);
                } else {
                    $sitesNode = $context->getNode(SiteService::SITES_ROOT_PATH)
                        ?? $context->getRootNode()->createNode(NodePaths::getNodeNameFromPath(SiteService::SITES_ROOT_PATH), $this->nodeTypeManager->getNodeType('Neos.Neos:Sites'));
                    $siteNode = $sitesNode->createNode($siteNodeName, $this->nodeTypeManager->getNodeType($homepageNodeType));
                    $siteNode->setProperty('title', $name);
                    $siteNode->setProperty('uriPathSegment', 'home');
                }
                $messages[] = sprintf('Homepage (%s)', $language);
            }
            array_push($messages, ...$this->createMissingChildNodes($siteNode, $sourceNode, $language));
            $sourceNode ??= $siteNode;
            $this->persistenceManager->persistAll();
        }
        return $messages;
    }

    /**
     * Creates the child nodes that are configured in the node type, recursively. If the source node (= the same node in
     * another language) has that child node, a variant of it is created so that the languages are connected.
     *
     * @return array<int, string>
     */
    private function createMissingChildNodes(NodeInterface $node, ?NodeInterface $sourceNode, string $language): array
    {
        $messages = [];
        foreach ($node->getNodeType()->getAutoCreatedChildNodes() as $childNodeName => $childNodeType) {
            $sourceChildNode = $sourceNode !== null ? $sourceNode->getNode($childNodeName) : null;
            $childNode = $node->getNode($childNodeName);
            if ($childNode === null) {
                $childNode = $sourceChildNode !== null
                    ? $node->getContext()->adoptNode($sourceChildNode)
                    : $node->createNode($childNodeName, $childNodeType, $this->childNodeIdentifier($node, $childNodeName));
                if ($childNodeType->isOfType('Neos.Neos:Document')) {
                    $messages[] = sprintf('Page "%s" (%s)', $childNode->getProperty('title'), $language);
                }
            }
            array_push($messages, ...$this->createMissingChildNodes($childNode, $sourceChildNode, $language));
        }
        return $messages;
    }

    /**
     * Same identifier that Neos generates for automatically created child nodes
     */
    private function childNodeIdentifier(NodeInterface $node, string $childNodeName): string
    {
        return \Neos\ContentRepository\Utility::buildAutoCreatedChildNodeIdentifier($childNodeName, $node->getIdentifier());
    }

    /**
     * @param array<int, string> $languages
     * @return array<string, array<int, string>>
     */
    private function resolveLanguageValues(array $languages): array
    {
        $presets = $this->contentDimensionPresetSource->getAllPresets()[self::LANGUAGE_DIMENSION]['presets'];
        $result = [];
        foreach ($languages as $language) {
            if (!isset($presets[$language])) {
                throw new \InvalidArgumentException(sprintf('The language "%s" is not configured, available languages: %s', $language, implode(', ', array_keys($presets))), 1766490013);
            }
            $result[$language] = $presets[$language]['values'];
        }
        if ($result === []) {
            throw new \InvalidArgumentException('At least one language has to be specified', 1766490014);
        }
        return $result;
    }
}
