<?php
declare(strict_types=1);

namespace Internezzo\HessMaster\Service;

use Internezzo\HessMaster\Domain\Service\MasterSite;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Service\ContentDimensionPresetSourceInterface;
use Neos\ContentRepository\Domain\Service\ContextFactoryInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security\Context as SecurityContext;

/**
 * Keeps properties of central entities that apply to all languages identical in all language variants.
 *
 * Properties are marked as language independent in the node type configuration:
 *
 *   properties:
 *     sites:
 *       options:
 *         languageIndependent: true
 *
 * When a variant is published, the values are copied to all other variants in the target workspace. Unpublished
 * drafts of other variants in the workspace of the editor are updated, too. Otherwise, publishing them later would
 * restore the old values. Variants without unpublished changes are not touched before publishing, so that editing one
 * language does not lead to pending changes in all others.
 *
 * @Flow\Scope("singleton")
 */
class LanguageIndependentPropertySynchronizer
{
    private const LANGUAGE_DIMENSION = 'language';

    /**
     * @Flow\Inject
     * @var MasterSite
     */
    protected $masterSite;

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
     * @var SecurityContext
     */
    protected $securityContext;

    /**
     * Slot for the Node::nodePropertyChanged signal
     */
    public function onNodePropertyChanged(NodeInterface $node, string $propertyName): void
    {
        if (in_array($propertyName, $this->languageIndependentPropertyNames($node), true)) {
            $this->synchronize($node, $node->getContext()->getWorkspace());
        }
    }

    /**
     * Slot for the Workspace::afterNodePublishing signal
     */
    public function onNodePublished(NodeInterface $node, Workspace $targetWorkspace): void
    {
        if ($node->isRemoved()) {
            return;
        }
        $this->synchronize($node, $targetWorkspace);
        // The context of the node still belongs to the workspace it was published from
        $sourceWorkspace = $node->getContext()->getWorkspace();
        if ($sourceWorkspace->getName() !== $targetWorkspace->getName()) {
            $this->synchronize($node, $sourceWorkspace);
        }
    }

    /**
     * Copies the language independent properties of the given node to its other variants in the given workspace
     *
     * @return int number of updated variants
     */
    public function synchronize(NodeInterface $node, Workspace $workspace): int
    {
        $propertyNames = $this->languageIndependentPropertyNames($node);
        if ($propertyNames === []) {
            return 0;
        }
        $numberOfUpdatedVariants = 0;
        $this->securityContext->withoutAuthorizationChecks(function () use ($node, $workspace, $propertyNames, &$numberOfUpdatedVariants) {
            foreach ($this->findOtherVariants($node, $workspace) as $variant) {
                if ($workspace->isPersonalWorkspace() && $variant->getWorkspace()->getName() !== $workspace->getName()) {
                    continue;
                }
                $isUpdated = false;
                foreach ($propertyNames as $propertyName) {
                    // References are compared and copied as identifiers, the nodes might not exist in the other language
                    $value = $node->getProperty($propertyName, true);
                    if ($variant->getProperty($propertyName, true) !== $value) {
                        $variant->setProperty($propertyName, $value);
                        $isUpdated = true;
                    }
                }
                $numberOfUpdatedVariants += (int)$isUpdated;
            }
        });
        return $numberOfUpdatedVariants;
    }

    /**
     * Returns the variants of the node in all other languages.
     *
     * Context::getNodeVariantsByIdentifier() is not used on purpose: if a variant exists in the workspace and its base
     * workspace, it can return the node of the base workspace.
     *
     * @return array<int, NodeInterface>
     */
    private function findOtherVariants(NodeInterface $node, Workspace $workspace): array
    {
        $variants = [];
        $languagePresets = $this->contentDimensionPresetSource->getAllPresets()[self::LANGUAGE_DIMENSION]['presets'] ?? [];
        foreach ($languagePresets as $languagePreset) {
            $dimensions = [self::LANGUAGE_DIMENSION => $languagePreset['values']];
            if ($dimensions === $node->getContext()->getDimensions()) {
                continue;
            }
            $context = $this->contextFactory->create([
                'workspaceName' => $workspace->getName(),
                'dimensions' => $dimensions,
                'invisibleContentShown' => true,
                'inaccessibleContentShown' => true,
            ]);
            $variant = $context->getNodeByIdentifier($node->getIdentifier());
            if ($variant !== null) {
                $variants[] = $variant;
            }
        }
        return $variants;
    }

    /**
     * @return array<int, string>
     */
    private function languageIndependentPropertyNames(NodeInterface $node): array
    {
        if (!$node->getNodeType()->isOfType('Internezzo.HessMaster:Mixin.CentralEntity') || !$this->masterSite->contains($node)) {
            return [];
        }
        return array_keys(array_filter(
            $node->getNodeType()->getProperties(),
            static fn($configuration) => ($configuration['options']['languageIndependent'] ?? false) === true
        ));
    }
}
